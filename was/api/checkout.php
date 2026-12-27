<?php
// 결제 화면 진입 시 좌석을 5분 동안 선점한다. 확정 예약과 같은 좌석 UNIQUE 인덱스를 쓴다.
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

function release_checkout(string $key): void {
    $keys = $_SESSION['checkout_keys'] ?? [];
    if ($key === '' || !in_array($key, $keys, true)) {
        return;
    }
    $row = execute_query('SELECT reservation_id FROM hb_reservations WHERE checkout_pending=1 AND checkout_key=?', [$key], true, true);
    execute_query('DELETE FROM hb_reservations WHERE checkout_pending=1 AND checkout_key=?', [$key]);
    $_SESSION['checkout_keys'] = array_values(array_diff($keys, [$key]));
    if ($row) {
        hb_access_note(['checkout' => 'released', 'rid' => $row['reservation_id']]);
    }
}

hb_route('POST', '/ticket/checkout', function (): void {
    expire_holds();
    $d = body();
    $p = is_array($d['pax'] ?? null) ? $d['pax'] : [];
    $pax = ['ad' => (int) ($p['ad'] ?? 0), 'ch' => (int) ($p['ch'] ?? 0), 'se' => (int) ($p['se'] ?? 0)];
    if ($pax['ad'] + $pax['se'] < 1 || array_sum($pax) > 9 || array_sum($pax) < 1) {
        fail('VALIDATION_ERROR', '승객 구성을 확인해 주세요.', 'pax');
        return;
    }
    $legs = is_array($d['legs'] ?? null) ? $d['legs'] : [];
    $trip = $d['trip'] ?? (count($legs) > 1 ? 'round' : 'one');
    if (!in_array($trip, ['one', 'round'], true) || count($legs) !== ($trip === 'round' ? 2 : 1)) {
        fail('VALIDATION_ERROR', '여정 구간 수가 맞지 않아요.', 'legs');
        return;
    }
    [$res, $msg] = validate_legs($legs, $pax);
    if ($msg !== null) {
        fail('VALIDATION_ERROR', $msg, 'legs');
        return;
    }
    $bk = booked_set();
    foreach ($res['norm'] as $leg) {
        foreach ($leg['seats'] as $seat) {
            if (hb_is_taken($leg['tr'], $seat['car'], $seat['seat'], $bk)) {
                fail('SEAT_TAKEN', '선택한 좌석 중 일부가 먼저 예약되었어요. 다시 선택해 주세요.', null, 409);
                return;
            }
        }
    }
    $key = bin2hex(random_bytes(16));
    $rid = null;
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $candidate = 'HB' . date('md') . sprintf('%06d', random_int(0, 999999));
        try {
            hb_run_tx(function (PDO $pdo) use ($candidate, $key, $res, $pax, $trip): void {
                $st = $pdo->prepare("INSERT INTO hb_reservations "
                    . "(reservation_id,member_id,trip_type,pax_adult,pax_child,pax_senior,total_amount,"
                    . "status,checkout_pending,checkout_key,deadline_at) "
                    . "VALUES (?,?,?,?,?,?,?,'결제대기',1,?,DATE_ADD(NOW(), INTERVAL 5 MINUTE))");
                $st->execute([$candidate, current_member(), $trip, $pax['ad'], $pax['ch'], $pax['se'], $res['base'], $key]);
                foreach ($res['norm'] as $i => $leg) {
                    $tr = $leg['tr'];
                    $legNo = $i + 1;
                    $st = $pdo->prepare('INSERT INTO hb_reservation_legs '
                        . '(reservation_id,leg_no,train_id,train_type,train_no,dep_station,arr_station,'
                        . 'run_date,dep_minute,duration_min,seat_class,unit_fare) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
                    $st->execute([$candidate, $legNo, $tr['id'], $tr['k'], $tr['no'], $tr['dep'], $tr['arr'],
                        $tr['date'], $tr['t'], $tr['dm'], $leg['cls'], $leg['unit']]);
                    foreach ($leg['seats'] as $seat) {
                        $st = $pdo->prepare('INSERT INTO hb_reservation_seats (leg_id,train_id,car_no,seat_no) '
                            . 'SELECT leg_id,?,?,? FROM hb_reservation_legs WHERE reservation_id=? AND leg_no=?');
                        $st->execute([$tr['id'], $seat['car'], $seat['seat'], $candidate, $legNo]);
                    }
                }
            });
            $rid = $candidate;
            break;
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 && str_contains($e->getMessage(), 'hb_seat_live_uq')) {
                fail('SEAT_TAKEN', '선택한 좌석 중 일부가 먼저 예약되었어요. 다시 선택해 주세요.', null, 409);
                return;
            }
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 && str_contains($e->getMessage(), 'PRIMARY')) {
                continue;
            }
            fail('SERVER_ERROR', '좌석을 선점하지 못했어요.', null, 500);
            return;
        }
    }
    if ($rid === null) {
        fail('SERVER_ERROR', '좌석을 선점하지 못했어요.', null, 500);
        return;
    }
    $_SESSION['checkout_keys'][] = $key;
    $row = execute_query('SELECT deadline_at FROM hb_reservations WHERE reservation_id=?', [$rid], true, true);
    hb_access_note(['checkout' => 'created', 'rid' => $rid, 'seats' => array_sum($pax)]);
    ok(['key' => $key, 'rid' => $rid, 'deadline' => hb_iso($row['deadline_at'])], 201);
});

hb_route('POST', '/ticket/checkout/release', function (): void {
    $d = body();
    release_checkout((string) ($d['key'] ?? ''));
    ok(['released' => true]);
});
