<?php
// =====================================================================
// lib/domain.php — 예약 도메인 공유 헬퍼 (원본 app.py 이식)
//   여러 api 그룹이 함께 쓴다(search/pay/reservations ...).
//   전부 PDO 파라미터 바인딩.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/trains.php';

/**
 * 결제창의 5분 선점은 삭제하고, 확정된 결제대기 예약은 기한 경과 시 취소한다.
 * (원본 expire_holds. PostgreSQL UPDATE..FROM → MySQL 다중테이블 UPDATE)
 */
function expire_holds(): void {
    execute_query("DELETE FROM hb_reservations WHERE checkout_pending=1 AND deadline_at < now()");
    execute_query(
        "UPDATE hb_reservations SET status='취소', cancel_reason='결제기한 경과' "
        . "WHERE checkout_pending=0 AND status='결제대기' AND deadline_at < now()");
    execute_query(
        "UPDATE hb_reservation_seats s "
        . "JOIN hb_reservation_legs l ON s.leg_id = l.leg_id "
        . "JOIN hb_reservations r ON r.reservation_id = l.reservation_id "
        . "SET s.released = 1 "
        . "WHERE r.status IN ('취소','반환완료') AND s.released = 0");
}

/**
 * DB 상 '반환되지 않은'(= 결제대기/발권완료 등 released=0) 좌석 집합.
 * 반환형: ["train_id|car_no|seat_no" => true]  (hb_is_taken 의 $bk 형식)
 */
function booked_set(): array {
    $rows = execute_query(
        "SELECT train_id, car_no, seat_no FROM hb_reservation_seats WHERE released = 0",
        [], true);
    $bk = [];
    foreach ($rows as $r) {
        $bk[$r['train_id'] . '|' . $r['car_no'] . '|' . $r['seat_no']] = true;
    }
    return $bk;
}

// 쿠폰 사용 처리(used=0 인 행만 → 0행이면 이미 쓴 쿠폰). 중복 사용 방지.
const SQL_USE_COUPON =
    "UPDATE hb_member_coupons SET used=1, used_at=now() "
    . "WHERE member_id=? AND coupon_id=? AND used=0";

// 예약의 좌석을 반환 처리(= 다시 예매 가능).
const SQL_RELEASE_SEATS =
    "UPDATE hb_reservation_seats SET released=1 WHERE released=0 AND leg_id IN "
    . "(SELECT leg_id FROM (SELECT leg_id FROM hb_reservation_legs WHERE reservation_id=?) t)";

/** 트랜잭션 안에서 조건 불충족(0행 갱신 등)을 알리고 전체 롤백시키는 예외(app.py TxAbort). */
class HbTxAbort extends Exception {
    public string $abortCode;
    public function __construct(string $code) {
        parent::__construct($code);
        $this->abortCode = $code;
    }
}

/**
 * $fn(PDO) 을 하나의 트랜잭션으로 실행. 예외가 나면 전체 롤백 후 다시 던진다.
 * (rowcount 확인처럼 문장 사이에 판단이 필요할 때 쓴다 — app.py run_tx.)
 */
function hb_run_tx(callable $fn): mixed {
    $pdo = hb_db();
    try {
        $pdo->beginTransaction();
        $rv = $fn($pdo);
        $pdo->commit();
        return $rv;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** 장바구니/신청 소유자 판별 절. 회원이면 member_id, 아니면 세션키(없으면 생성). */
function cart_owner_clause(): array {
    $mid = current_member();
    if ($mid) {
        return ['member_id=?', [$mid]];
    }
    $sid = $_SESSION['sid'] ?? null;
    if (!$sid) {
        $sid = 's' . sprintf('%012d', random_int(0, 999999999999));
        $_SESSION['sid'] = $sid;
    }
    return ['session_key=?', [$sid]];
}

/**
 * 서버 권위 검증(app.py validate_legs): 열차 재생성→존재·등급 확인, 운임 재계산, 좌석 검증.
 * 반환: [['norm'=>..., 'base'=>...], null] 또는 [null, "오류메시지"].
 * 클라이언트가 보낸 금액은 절대 쓰지 않고 fare()/leg_fare() 로 다시 계산한다.
 */
function validate_legs(array $legs, array $pax): array {
    $paxN = $pax['ad'] + $pax['ch'] + $pax['se'];
    $norm = [];
    $base = 0;
    foreach ($legs as $l) {
        if (!is_array($l)) {
            return [null, '존재하지 않는 열차예요.'];
        }
        $tr = hb_find_train((string) ($l['train'] ?? ''));
        if ($tr === null) {
            return [null, '존재하지 않는 열차예요.'];
        }
        $cls = $l['cls'] ?? null;
        if (!in_array($cls, ['일반', '특실'], true) || empty(hb_cars_of($tr, $cls))) {
            return [null, '좌석 등급을 확인해 주세요.'];
        }
        $seatsIn = $l['seats'] ?? [];
        if (!is_array($seatsIn) || count($seatsIn) !== $paxN) {
            return [null, '승객 수와 좌석 수가 맞지 않아요.'];
        }
        $L = hb_layout($cls);
        $validCars = hb_cars_of($tr, $cls);
        $seats = [];
        $seen = [];
        foreach ($seatsIn as $z) {
            if (!is_array($z)) {
                return [null, '좌석 번호를 확인해 주세요.'];
            }
            $seat = (string) ($z['seat'] ?? '');
            if (!isset($z['car']) || !is_numeric($z['car'])) {
                return [null, '호차를 확인해 주세요.'];
            }
            $car = (int) $z['car'];
            if (!in_array($car, $validCars, true)) {
                return [null, '호차를 확인해 주세요.'];
            }
            $rowNo = (int) substr($seat, 0, -1);
            if (!preg_match(RE_SEAT, $seat)
                || !in_array(substr($seat, -1), $L['cols'], true)
                || !($rowNo >= 1 && $rowNo <= $L['rows'])) {
                return [null, '좌석 번호를 확인해 주세요.'];
            }
            $key = $car . '|' . $seat;
            if (isset($seen[$key])) {
                return [null, '같은 좌석을 두 번 선택했어요.'];
            }
            $seen[$key] = true;
            $seats[] = ['car' => $car, 'seat' => $seat];
        }
        $unit = hb_fare($tr, $cls);
        $base += hb_leg_fare($unit, $pax);
        $norm[] = ['tr' => $tr, 'cls' => $cls, 'seats' => $seats, 'unit' => $unit];
    }
    return [['norm' => $norm, 'base' => $base], null];
}

/** DATETIME 문자열(KST)을 ISO8601(+09:00)로. DATE('Y-m-d')는 호출부에서 그대로 사용. */
function hb_iso(?string $v): ?string {
    if ($v === null || $v === '') {
        return null;
    }
    try {
        return (new DateTimeImmutable($v, new DateTimeZone('Asia/Seoul')))->format('c');
    } catch (Throwable $e) {
        return $v;
    }
}

/** 예약 1건을 화면용 구조(hb2_res)로 직렬화 (app.py res_to_dict). 비밀번호 제외. */
function res_to_dict(array $r, array $legs, array $seats): array {
    $byLeg = [];
    foreach ($seats as $s) {
        $byLeg[(int) $s['leg_no']][] = ['car' => (int) $s['car_no'], 'seat' => $s['seat_no']];
    }
    usort($legs, static fn($a, $b) => (int) $a['leg_no'] <=> (int) $b['leg_no']);
    $legList = [];
    foreach ($legs as $l) {
        $ln = (int) $l['leg_no'];
        $legList[] = [
            'tr' => [
                'id' => $l['train_id'], 'k' => trim((string) $l['train_type']), 'no' => $l['train_no'],
                'dep' => $l['dep_station'], 'arr' => $l['arr_station'], 'date' => $l['run_date'],
                't' => (int) $l['dep_minute'], 'dm' => (int) $l['duration_min'],
            ],
            'cls' => $l['seat_class'], 'seats' => $byLeg[$ln] ?? [], 'fare' => (int) $l['unit_fare'],
        ];
    }
    return [
        'id' => $r['reservation_id'], 'status' => $r['status'],
        'owner' => $r['member_id'],
        'guest' => $r['guest_name'] ? ['name' => $r['guest_name']] : null,
        'trip' => $r['trip_type'],
        'pax' => ['ad' => (int) $r['pax_adult'], 'ch' => (int) $r['pax_child'], 'se' => (int) $r['pax_senior']],
        'total' => (int) $r['total_amount'], 'coupon' => $r['coupon_id'], 'couponOff' => (int) $r['coupon_off'],
        'method' => $r['pay_method'], 'created' => hb_iso($r['created_at']), 'paidAt' => hb_iso($r['paid_at']),
        'deadline' => hb_iso($r['deadline_at']), 'cancelReason' => $r['cancel_reason'],
        'refund' => $r['refund_amount'] !== null ? (int) $r['refund_amount'] : null,
        'refundAt' => hb_iso($r['refunded_at']), 'legs' => $legList,
    ];
}

/** 조회 권한을 확인한 예약 행에 구간·좌석을 붙인다. 원래 목록의 순서를 유지한다. */
function hydrate_reservations(array $rows): array {
    $out = [];
    // 긴 이용 내역도 바인딩 개수와 중간 결과 크기를 제한한다. 빈 목록은 쿼리 없이 반환한다.
    foreach (array_chunk($rows, 1000) as $batch) {
        $ids = array_column($batch, 'reservation_id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $legs = [];
        $seats = [];
        foreach (execute_query(
            "SELECT * FROM hb_reservation_legs WHERE reservation_id IN ($ph)", $ids, true
        ) as $leg) {
            $legs[$leg['reservation_id']][] = $leg;
        }
        foreach (execute_query(
            'SELECT l.reservation_id, l.leg_no, s.car_no, s.seat_no FROM hb_reservation_seats s '
            . 'JOIN hb_reservation_legs l ON l.leg_id=s.leg_id '
            . "WHERE l.reservation_id IN ($ph) ORDER BY s.seat_id", $ids, true
        ) as $seat) {
            $seats[$seat['reservation_id']][] = $seat;
        }
        foreach ($batch as $r) {
            $id = $r['reservation_id'];
            $out[] = res_to_dict($r, $legs[$id] ?? [], $seats[$id] ?? []);
        }
    }
    return $out;
}

/** 예약번호로 예약 1건 전체(구간·좌석 포함) 로드 (app.py load_res). 없으면 null. */
function load_res(string $rid): ?array {
    $r = execute_query('SELECT * FROM hb_reservations WHERE reservation_id=?', [$rid], true, true);
    return $r ? hydrate_reservations([$r])[0] : null;
}

/** 예약 소유자 여부: 회원 본인 또는 세션에서 확인된 비회원 예약 (app.py owns). */
function owns(array $r): bool {
    $mid = current_member();
    if ($r['member_id'] && $mid && $r['member_id'] === $mid) {
        return true;
    }
    if (!$r['member_id'] && in_array($r['reservation_id'], guest_rids(), true)) {
        return true;
    }
    return false;
}

/** 예약의 첫 출발 시각(서버 로컬 KST naive) — app.py first_dep_ts. 없으면 null. */
function first_dep_ts(string $rid): ?string {
    $row = execute_query(
        'SELECT MIN(run_date + INTERVAL dep_minute MINUTE) AS d '
        . 'FROM hb_reservation_legs WHERE reservation_id=?', [$rid], true, true);
    return $row && $row['d'] !== null ? (string) $row['d'] : null;
}

/**
 * 반환 수수료·환불액 계산 (app.py refund_calc).
 * 출발 24h 전 무료, 3h 전까지 5%, 그 이후 10%. 이미 출발이면 ['departed'=>true].
 */
function refund_calc(string $rid, int $total): ?array {
    $dep = first_dep_ts($rid);
    if ($dep === null) {
        return null;
    }
    $depTs = new DateTimeImmutable($dep, new DateTimeZone('Asia/Seoul'));
    $now = new DateTimeImmutable('now');
    $h = ($depTs->getTimestamp() - $now->getTimestamp()) / 3600.0;
    if ($h <= 0) {
        return ['departed' => true];
    }
    $rate = $h >= 24 ? 0 : ($h >= 3 ? 0.05 : 0.10);
    $fee = r100($total * $rate);
    return ['hoursLeft' => round($h, 1), 'rate' => $rate, 'fee' => $fee, 'refund' => $total - $fee];
}
