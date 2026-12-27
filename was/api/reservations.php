<?php
// =====================================================================
// api/reservations.php — 예약 목록/상세/취소/반환 (원본 app.py 이식)
//   GET  /api/ticket/reservations            목록(view=all|myticket|reserved|refund|recent|history)
//   GET  /api/ticket/reservations/{rid}      상세 (소유권: owns)
//   POST /api/ticket/reservations/{rid}/cancel         취소 (회원 본인, 결제대기만)
//   GET  /api/ticket/reservations/{rid}/refund-quote   반환 견적
//   POST /api/ticket/reservations/{rid}/refund         반환(환불) + 좌석 released + 쿠폰 복원
//   전부 PDO 바인딩. 의도된 취약점 없음. 소유권 검증 필수.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

// -------------------------------------------------------------------
// 목록
// -------------------------------------------------------------------
hb_route('GET', '/ticket/reservations', function (): void {
    expire_holds();
    $u = require_member();
    if ($u === null) {
        return;
    }
    $mid = $u['member_id'];
    $view = $_GET['view'] ?? 'all';

    if ($view === 'myticket') {
        $rows = execute_query(
            "SELECT r.* FROM hb_reservations r WHERE r.member_id=? AND r.checkout_pending=0 AND r.status='발권완료' "
            . "AND (SELECT MIN(run_date) FROM hb_reservation_legs l WHERE l.reservation_id=r.reservation_id) "
            . ">= CURDATE() - INTERVAL 1 DAY ORDER BY created_at DESC", [$mid], true);
    } elseif ($view === 'reserved') {
        $rows = execute_query("SELECT * FROM hb_reservations WHERE member_id=? AND checkout_pending=0 AND status='결제대기' "
            . "ORDER BY created_at DESC", [$mid], true);
    } elseif ($view === 'refund') {
        $rows = execute_query("SELECT * FROM hb_reservations WHERE member_id=? AND checkout_pending=0 AND status='발권완료' "
            . "ORDER BY created_at DESC", [$mid], true);
    } elseif ($view === 'recent') {
        $rows = execute_query("SELECT * FROM hb_reservations WHERE member_id=? AND checkout_pending=0 "
            . "ORDER BY created_at DESC LIMIT 3", [$mid], true);
    } else {  // history / all
        $per = $_GET['per'] ?? 'all';
        if ($per === '1m' || $per === '3m') {
            $days = $per === '1m' ? 30 : 90;   // 상수 정수 — 인라인(바인딩 이슈 회피, 주입 위험 없음)
            $rows = execute_query(
                "SELECT * FROM hb_reservations WHERE member_id=? AND checkout_pending=0 AND created_at > NOW() - INTERVAL $days DAY "
                . "ORDER BY created_at DESC", [$mid], true);
        } else {
            $rows = execute_query("SELECT * FROM hb_reservations WHERE member_id=? AND checkout_pending=0 "
                . "ORDER BY created_at DESC", [$mid], true);
        }
    }
    ok(['view' => $view, 'reservations' => hydrate_reservations($rows)]);
});

// -------------------------------------------------------------------
// 상세
// -------------------------------------------------------------------
hb_route('GET', '/ticket/reservations/{rid}', function (array $p): void {
    $rid = $p['rid'];
    $r = execute_query('SELECT * FROM hb_reservations WHERE reservation_id=? AND checkout_pending=0', [$rid], true, true);
    if (!$r) {
        fail('NOT_FOUND', '예약을 찾을 수 없어요.', null, 404);
        return;
    }
    if (!owns($r)) {
        fail('FORBIDDEN', '조회 권한이 없어요.', null, 403);
        return;
    }
    $data = hydrate_reservations([$r])[0];
    if ($r['status'] === '결제대기' && $r['deadline_at']) {
        $deadline = new DateTimeImmutable((string) $r['deadline_at'], new DateTimeZone('Asia/Seoul'));
        $left = $deadline->getTimestamp() - (new DateTimeImmutable('now'))->getTimestamp();
        $data['minutesLeft'] = max(0, (int) ceil($left / 60));
    }
    ok(['reservation' => $data]);
});

// -------------------------------------------------------------------
// 취소 (회원 본인, 결제대기만)
// -------------------------------------------------------------------
hb_route('POST', '/ticket/reservations/{rid}/cancel', function (array $p): void {
    $u = require_member();
    if ($u === null) {
        return;
    }
    $rid = $p['rid'];
    $r = execute_query('SELECT * FROM hb_reservations WHERE reservation_id=? AND checkout_pending=0', [$rid], true, true);
    if (!$r) {
        fail('NOT_FOUND', '예약을 찾을 수 없어요.', null, 404);
        return;
    }
    if ($r['member_id'] !== $u['member_id']) {
        fail('FORBIDDEN', '권한이 없어요.', null, 403);
        return;
    }
    if ($r['status'] !== '결제대기') {
        fail('INVALID_STATE', '결제 전 예약만 취소할 수 있어요.', null, 409);
        return;
    }
    execute_transaction([
        ["UPDATE hb_reservations SET status='취소', cancel_reason='고객 취소' WHERE reservation_id=?", [$rid]],
        [SQL_RELEASE_SEATS, [$rid]],
    ]);
    ok(['id' => $rid, 'status' => '취소', 'cancelReason' => '고객 취소']);
});

// -------------------------------------------------------------------
// 반환 견적
// -------------------------------------------------------------------
hb_route('GET', '/ticket/reservations/{rid}/refund-quote', function (array $p): void {
    $rid = $p['rid'];
    $r = execute_query('SELECT * FROM hb_reservations WHERE reservation_id=? AND checkout_pending=0', [$rid], true, true);
    if (!$r) {
        fail('NOT_FOUND', '예약을 찾을 수 없어요.', null, 404);
        return;
    }
    if (!owns($r)) {
        fail('FORBIDDEN', '권한이 없어요.', null, 403);
        return;
    }
    if ($r['status'] !== '발권완료') {
        fail('INVALID_STATE', '발권한 승차권만 반환할 수 있어요.', null, 409);
        return;
    }
    $c = refund_calc($rid, (int) $r['total_amount']);
    if ($c && !empty($c['departed'])) {
        fail('DEPARTED', '이미 출발한 열차가 포함되어 있어요. 역 창구에서 반환하거나 전화반환을 접수해 주세요.', null, 409);
        return;
    }
    $c['id'] = $rid;
    $c['total'] = (int) $r['total_amount'];
    ok($c);
});

// -------------------------------------------------------------------
// 반환(환불)
// -------------------------------------------------------------------
hb_route('POST', '/ticket/reservations/{rid}/refund', function (array $p): void {
    $rid = $p['rid'];
    $r = execute_query('SELECT * FROM hb_reservations WHERE reservation_id=? AND checkout_pending=0', [$rid], true, true);
    if (!$r) {
        fail('NOT_FOUND', '예약을 찾을 수 없어요.', null, 404);
        return;
    }
    if (!owns($r)) {
        fail('FORBIDDEN', '권한이 없어요.', null, 403);
        return;
    }
    if ($r['status'] !== '발권완료') {
        fail('INVALID_STATE', '발권한 승차권만 반환할 수 있어요.', null, 409);
        return;
    }
    $c = refund_calc($rid, (int) $r['total_amount']);
    if ($c && !empty($c['departed'])) {
        fail('DEPARTED', '이미 출발한 열차가 포함되어 있어요. 역 창구에서 반환해 주세요.', null, 409);
        return;
    }
    $stmts = [
        ["UPDATE hb_reservations SET status='반환완료', refund_amount=?, refunded_at=now() "
            . "WHERE reservation_id=?", [$c['refund'], $rid]],
        [SQL_RELEASE_SEATS, [$rid]],
    ];
    if ($r['coupon_id'] && $r['member_id']) {
        $stmts[] = ['UPDATE hb_member_coupons SET used=0, used_at=NULL WHERE member_id=? AND coupon_id=?',
            [$r['member_id'], $r['coupon_id']]];
    }
    execute_transaction($stmts);
    ok(['id' => $rid, 'status' => '반환완료', 'fee' => $c['fee'], 'refund' => $c['refund'],
        'couponRestored' => (bool) ($r['coupon_id'] && $r['member_id'])]);
});
