<?php
// =====================================================================
// api/pay.php — 결제 / 예약만하기 / 예약승차권 결제전환 (원본 app.py 이식)
//   POST /api/ticket/pay  (mode: pay | hold, 회원/비회원)
//   - 금액은 항상 서버가 validate_legs 로 재계산(클라이언트 금액 불신).
//   - 좌석 경쟁은 hb_seat_live_uq(live_key 생성컬럼) UNIQUE 로 최종 보장.
//   - 쿠폰은 같은 트랜잭션에서 사용처리(중복사용 방지).
//   전부 PDO 바인딩 + 트랜잭션. 의도된 취약점 없음.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

const HB_PAY_METHODS = ['신용·체크카드', '간편결제', '계좌이체'];

/**
 * 예약승차권(결제대기)을 발권완료로 전환. 금액은 요청이 아니라 DB 의 구간운임으로만 계산.
 */
function pay_held_reservation(string $mid, string $payRid, array $d, string $mode): void {
    $method = $d['method'] ?? null;
    if ($mode === 'pay' && !in_array($method, HB_PAY_METHODS, true)) {
        fail('VALIDATION_ERROR', '결제 수단을 선택해 주세요.', 'method');
        return;
    }
    $r = execute_query('SELECT * FROM hb_reservations WHERE reservation_id=?', [$payRid], true, true);
    if (!$r || $r['member_id'] !== $mid || $r['status'] !== '결제대기' || (int) $r['checkout_pending'] !== 0) {
        fail('HOLD_EXPIRED', '결제 기한이 지나 예약이 취소되었어요. 다시 예매해 주세요.', null, 409);
        return;
    }
    $legs = execute_query('SELECT unit_fare FROM hb_reservation_legs WHERE reservation_id=?', [$payRid], true);
    if (!$legs) {
        fail('SERVER_ERROR', '결제 처리 중 오류가 발생했어요.', null, 500);
        return;
    }
    $pax = ['ad' => (int) $r['pax_adult'], 'ch' => (int) $r['pax_child'], 'se' => (int) $r['pax_senior']];
    $base = 0;
    foreach ($legs as $l) {
        $base += hb_leg_fare((int) $l['unit_fare'], $pax);
    }

    $couponId = null;
    $off = 0;
    if ($mode === 'pay' && !empty($d['coupon'])) {
        $c = execute_query(
            'SELECT c.rate FROM hb_member_coupons uc JOIN hb_coupons c ON c.coupon_id=uc.coupon_id '
            . 'WHERE uc.member_id=? AND uc.coupon_id=? AND uc.used=0', [$mid, $d['coupon']], true, true);
        if ($c) {
            $couponId = $d['coupon'];
            $off = r100($base * (float) $c['rate']);
        }
    }
    $total = $base - $off;

    if (isset($d['amount']) && (int) $d['amount'] !== $total) {
        fail('AMOUNT_MISMATCH', '결제 금액이 서버 계산과 달라요. 다시 시도해 주세요.', null, 400);
        return;
    }

    $cardLast4 = null;
    if ($method === '신용·체크카드') {
        $tail = substr(digits((string) ($d['cardLast4'] ?? '')), -4);
        $cardLast4 = (strlen($tail) === 4) ? $tail : null;
    }

    try {
        hb_run_tx(function (PDO $pdo) use ($method, $cardLast4, $total, $couponId, $off, $payRid, $mid) {
            $st = $pdo->prepare(
                "UPDATE hb_reservations SET status='발권완료', pay_method=?, card_last4=?, "
                . "paid_at=now(), total_amount=?, coupon_id=?, coupon_off=? "
                . "WHERE reservation_id=? AND member_id=? AND status='결제대기' AND checkout_pending=0 AND deadline_at>NOW()");
            $st->execute([$method, $cardLast4, $total, $couponId, $off, $payRid, $mid]);
            if ($st->rowCount() === 0) {
                throw new HbTxAbort('HOLD_EXPIRED');
            }
            if ($couponId) {
                $st2 = $pdo->prepare(SQL_USE_COUPON);
                $st2->execute([$mid, $couponId]);
                if ($st2->rowCount() === 0) {
                    throw new HbTxAbort('COUPON_USED');
                }
            }
        });
    } catch (HbTxAbort $e) {
        if ($e->abortCode === 'COUPON_USED') {
            fail('COUPON_USED', '이미 사용한 쿠폰이에요. 쿠폰을 다시 선택해 주세요.', 'coupon', 409);
            return;
        }
        fail('HOLD_EXPIRED', '결제 기한이 지나 예약이 취소되었어요. 다시 예매해 주세요.', null, 409);
        return;
    } catch (Throwable $e) {
        fail('SERVER_ERROR', '결제 처리 중 오류가 발생했어요.', null, 500);
        return;
    }
    hb_access_note(['pay' => 'hold->issued', 'rid' => $payRid]);
    ok(['rid' => $payRid, 'status' => '발권완료', 'total' => $total, 'couponOff' => $off]);
}

/** 결제창 진입 시 생성한 5분 선점을 결제 또는 회원의 20분 예약으로 확정한다. */
function finish_checkout(array $d, string $mode): void {
    $key = (string) ($d['checkoutKey'] ?? '');
    if ($key === '' || !in_array($key, $_SESSION['checkout_keys'] ?? [], true)) {
        fail('HOLD_EXPIRED', '좌석 선점이 끝났어요. 다시 선택해 주세요.', null, 409);
        return;
    }
    $mid = current_member();
    $method = $d['method'] ?? null;
    if ($mode === 'hold' && !$mid) {
        fail('LOGIN_REQUIRED', '예약만 하기는 회원만 이용할 수 있어요.', null, 401);
        return;
    }
    if ($mode === 'pay' && !in_array($method, HB_PAY_METHODS, true)) {
        fail('VALIDATION_ERROR', '결제 수단을 선택해 주세요.', 'method');
        return;
    }
    $guest = null;
    if (!$mid) {
        $g = is_array($d['guest'] ?? null) ? $d['guest'] : [];
        $name = trim((string) ($g['name'] ?? ''));
        $phone = digits((string) ($g['phone'] ?? ''));
        $pw = (string) ($g['pw'] ?? '');
        if ($name === '' || !preg_match(RE_PHONE, $phone) || !preg_match(RE_PW4, $pw)
            || $pw !== (string) ($g['pw2'] ?? '')) {
            fail('VALIDATION_ERROR', '비회원 정보를 확인해 주세요.', 'guest');
            return;
        }
        $guest = ['name' => $name, 'phone' => $phone, 'hash' => werkzeug_generate_password_hash($pw)];
    }
    $tail = $method === '신용·체크카드' ? substr(digits((string) ($d['cardLast4'] ?? '')), -4) : '';
    $last4 = strlen($tail) === 4 ? $tail : null;
    try {
        $result = hb_run_tx(function (PDO $pdo) use ($key, $mid, $mode, $method, $guest, $last4, $d): array {
            $st = $pdo->prepare('SELECT * FROM hb_reservations WHERE checkout_key=? AND checkout_pending=1 FOR UPDATE');
            $st->execute([$key]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r || $r['status'] !== '결제대기' || $r['deadline_at'] <= date('Y-m-d H:i:s')
                || $r['member_id'] !== $mid) {
                throw new HbTxAbort('HOLD_EXPIRED');
            }
            $st = $pdo->prepare('SELECT unit_fare FROM hb_reservation_legs WHERE reservation_id=?');
            $st->execute([$r['reservation_id']]);
            $pax = ['ad' => (int) $r['pax_adult'], 'ch' => (int) $r['pax_child'], 'se' => (int) $r['pax_senior']];
            $base = 0;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $leg) {
                $base += hb_leg_fare((int) $leg['unit_fare'], $pax);
            }
            if ($base < 1) {
                throw new HbTxAbort('HOLD_EXPIRED');
            }
            $coupon = null;
            $off = 0;
            if ($mid && $mode === 'pay' && !empty($d['coupon'])) {
                $st = $pdo->prepare('SELECT c.rate FROM hb_member_coupons uc JOIN hb_coupons c ON c.coupon_id=uc.coupon_id '
                    . 'WHERE uc.member_id=? AND uc.coupon_id=? AND uc.used=0');
                $st->execute([$mid, $d['coupon']]);
                $rate = $st->fetchColumn();
                if ($rate === false) {
                    throw new HbTxAbort('COUPON_USED');
                }
                $coupon = (string) $d['coupon'];
                $off = r100($base * (float) $rate);
            }
            $total = $base - $off;
            if (isset($d['amount']) && (int) $d['amount'] !== $total) {
                throw new HbTxAbort('AMOUNT_MISMATCH');
            }
            $st = $pdo->prepare("UPDATE hb_reservations SET checkout_pending=0, checkout_key=NULL, "
                . "guest_name=?, guest_phone=?, guest_pw_hash=?, total_amount=?, coupon_id=?, coupon_off=?, "
                . "pay_method=?, card_last4=?, status=?, paid_at=?, deadline_at=? "
                . "WHERE reservation_id=? AND checkout_pending=1 AND deadline_at>NOW()");
            $st->execute([$guest['name'] ?? null, $guest['phone'] ?? null, $guest['hash'] ?? null,
                $total, $coupon, $off, $mode === 'pay' ? $method : null, $last4,
                $mode === 'pay' ? '발권완료' : '결제대기', $mode === 'pay' ? date('Y-m-d H:i:s') : null,
                $mode === 'hold' ? date('Y-m-d H:i:s', time() + 1200) : $r['deadline_at'], $r['reservation_id']]);
            if ($st->rowCount() !== 1) {
                throw new HbTxAbort('HOLD_EXPIRED');
            }
            if ($coupon) {
                $st = $pdo->prepare(SQL_USE_COUPON);
                $st->execute([$mid, $coupon]);
                if ($st->rowCount() !== 1) {
                    throw new HbTxAbort('COUPON_USED');
                }
            }
            return ['rid' => $r['reservation_id'], 'status' => $mode === 'pay' ? '발권완료' : '결제대기',
                'total' => $total, 'couponOff' => $off];
        });
    } catch (HbTxAbort $e) {
        $messages = ['HOLD_EXPIRED' => '좌석 선점이 끝났어요. 다시 선택해 주세요.',
            'COUPON_USED' => '이미 사용한 쿠폰이에요.', 'AMOUNT_MISMATCH' => '결제 금액을 다시 확인해 주세요.'];
        fail($e->abortCode, $messages[$e->abortCode] ?? '결제하지 못했어요.', null, 409);
        return;
    } catch (Throwable $e) {
        fail('SERVER_ERROR', '결제 처리 중 오류가 발생했어요.', null, 500);
        return;
    }
    $_SESSION['checkout_keys'] = array_values(array_diff($_SESSION['checkout_keys'] ?? [], [$key]));
    if (!empty($d['cartId'])) {
        [$clause, $params] = cart_owner_clause();
        execute_query('DELETE FROM hb_cart_items WHERE cart_id=? AND ' . $clause,
            array_merge([(string) $d['cartId']], $params));
    }
    if (!$mid) {
        $_SESSION['guest_rids'] = array_values(array_unique(array_merge(guest_rids(), [$result['rid']])));
    }
    hb_access_note(['checkout' => 'completed', 'mode' => $mode, 'rid' => $result['rid']]);
    ok($result, 201);
}

hb_route('POST', '/ticket/pay', function (): void {
    expire_holds();
    $d = body();
    $mode = $d['mode'] ?? 'pay';
    if (!in_array($mode, ['pay', 'hold'], true)) {
        fail('VALIDATION_ERROR', '결제 모드를 확인해 주세요.', 'mode');
        return;
    }
    if (empty($d['agree'])) {
        fail('VALIDATION_ERROR', '필수 약관에 동의해 주세요.', 'agree');
        return;
    }
    if (!empty($d['checkoutKey'])) {
        finish_checkout($d, $mode);
        return;
    }
    // 예약승차권 결제전환은 요청의 legs/pax 를 보지 않고 따로 처리.
    if (current_member() && !empty($d['rid'])) {
        pay_held_reservation(current_member(), (string) $d['rid'], $d, $mode);
        return;
    }

    $paxIn = is_array($d['pax'] ?? null) ? $d['pax'] : [];
    $pax = ['ad' => (int) ($paxIn['ad'] ?? 0), 'ch' => (int) ($paxIn['ch'] ?? 0), 'se' => (int) ($paxIn['se'] ?? 0)];
    if ($pax['ad'] + $pax['se'] < 1 || array_sum($pax) > 9 || array_sum($pax) < 1) {
        fail('VALIDATION_ERROR', '승객 구성을 확인해 주세요.', 'pax');
        return;
    }

    $mid = current_member();
    $guest = null;
    if (!$mid) {
        if ($mode === 'hold') {
            fail('LOGIN_REQUIRED', '예약만 하기는 회원만 이용할 수 있어요.', null, 401);
            return;
        }
        $g = is_array($d['guest'] ?? null) ? $d['guest'] : [];
        $gname = trim((string) ($g['name'] ?? ''));
        $gphone = digits($g['phone'] ?? '');
        $gpw = (string) ($g['pw'] ?? '');
        if ($gname === '') {
            fail('VALIDATION_ERROR', '예매자 이름을 입력해 주세요.', 'gn');
            return;
        }
        if (!preg_match(RE_PHONE, $gphone)) {
            fail('VALIDATION_ERROR', '휴대폰 번호를 확인해 주세요.', 'gp');
            return;
        }
        if (!preg_match(RE_PW4, $gpw)) {
            fail('VALIDATION_ERROR', '비밀번호는 숫자 4자리로 입력해 주세요.', 'gw');
            return;
        }
        if ($gpw !== (string) ($g['pw2'] ?? '')) {
            fail('VALIDATION_ERROR', '비밀번호 확인이 일치하지 않아요.', 'gw2');
            return;
        }
        $guest = ['name' => $gname, 'phone' => $gphone, 'pw' => $gpw];
    }

    $method = $d['method'] ?? null;
    if ($mode === 'pay' && !in_array($method, HB_PAY_METHODS, true)) {
        fail('VALIDATION_ERROR', '결제 수단을 선택해 주세요.', 'method');
        return;
    }

    $legs = is_array($d['legs'] ?? null) ? $d['legs'] : [];
    $trip = $d['trip'] ?? (count($legs) > 1 ? 'round' : 'one');
    if (count($legs) !== ($trip === 'round' ? 2 : 1)) {
        fail('VALIDATION_ERROR', '여정 구간 수가 맞지 않아요.', 'legs');
        return;
    }
    [$res, $msg] = validate_legs($legs, $pax);
    if ($msg !== null) {
        fail('VALIDATION_ERROR', $msg, 'legs');
        return;
    }
    $norm = $res['norm'];
    $base = $res['base'];

    // 쿠폰 (회원·즉시결제만)
    $couponId = null;
    $off = 0;
    if ($mid && $mode === 'pay' && !empty($d['coupon'])) {
        $c = execute_query(
            'SELECT c.rate FROM hb_member_coupons uc JOIN hb_coupons c ON c.coupon_id=uc.coupon_id '
            . 'WHERE uc.member_id=? AND uc.coupon_id=? AND uc.used=0', [$mid, $d['coupon']], true, true);
        if ($c) {
            $couponId = $d['coupon'];
            $off = r100($base * (float) $c['rate']);
        }
    }
    $total = $base - $off;

    if (isset($d['amount']) && (int) $d['amount'] !== $total) {
        fail('AMOUNT_MISMATCH', '결제 금액이 서버 계산과 달라요. 다시 시도해 주세요.', null, 400);
        return;
    }

    // 좌석 선점 검사(최종은 UNIQUE 인덱스가 보장)
    $bk = booked_set();
    foreach ($norm as $lg) {
        foreach ($lg['seats'] as $z) {
            $key = $lg['tr']['id'] . '|' . $z['car'] . '|' . $z['seat'];
            if (isset($bk[$key])) {
                fail('SEAT_TAKEN', '선택한 좌석 중 일부가 먼저 예약되었어요. 열차를 다시 선택해 주세요.', null, 409);
                return;
            }
        }
    }

    $status = $mode === 'pay' ? '발권완료' : '결제대기';
    $nowTs = new DateTimeImmutable('now');
    $deadline = $nowTs->add(new DateInterval('PT20M'));
    $nowStr = $nowTs->format('Y-m-d H:i:s');
    $deadlineStr = $deadline->format('Y-m-d H:i:s');

    $cardLast4 = null;
    if ($mode === 'pay' && $method === '신용·체크카드') {
        $tail = substr(digits((string) ($d['cardLast4'] ?? '')), -4);
        $cardLast4 = (strlen($tail) === 4) ? $tail : null;
    }
    $guestHash = $guest ? werkzeug_generate_password_hash($guest['pw']) : null;

    $build = function (string $rid) use ($norm, $guest, $guestHash, $mid, $pax, $total, $couponId, $off,
            $method, $mode, $cardLast4, $status, $deadlineStr, $nowStr, $trip): array {
        $stmts = [[
            'INSERT INTO hb_reservations (reservation_id,member_id,guest_name,guest_phone,guest_pw_hash,'
            . 'trip_type,pax_adult,pax_child,pax_senior,total_amount,coupon_id,coupon_off,pay_method,'
            . 'card_last4,status,deadline_at,paid_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$rid, $mid, $guest ? $guest['name'] : null, $guest ? $guest['phone'] : null,
             $guestHash,
             $trip, $pax['ad'], $pax['ch'], $pax['se'], $total, $couponId, $off,
             $mode === 'pay' ? $method : null, $cardLast4, $status, $deadlineStr,
             $mode === 'pay' ? $nowStr : null],
        ]];
        foreach ($norm as $i => $lg) {
            $tr = $lg['tr'];
            $legNo = $i + 1;
            $stmts[] = [
                'INSERT INTO hb_reservation_legs (reservation_id,leg_no,train_id,train_type,train_no,'
                . 'dep_station,arr_station,run_date,dep_minute,duration_min,seat_class,unit_fare) '
                . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [$rid, $legNo, $tr['id'], $tr['k'], $tr['no'], $tr['dep'], $tr['arr'], $tr['date'],
                 $tr['t'], $tr['dm'], $lg['cls'], $lg['unit']],
            ];
            foreach ($lg['seats'] as $z) {
                $stmts[] = [
                    'INSERT INTO hb_reservation_seats (leg_id,train_id,car_no,seat_no) '
                    . 'SELECT leg_id,?,?,? FROM hb_reservation_legs WHERE reservation_id=? AND leg_no=?',
                    [$tr['id'], $z['car'], $z['seat'], $rid, $legNo],
                ];
            }
        }
        return $stmts;
    };

    $rid = null;
    for ($i = 0; $i < 5; $i++) {
        $cand = 'HB' . date('md') . sprintf('%06d', random_int(0, 999999));
        $stmts = $build($cand);
        try {
            hb_run_tx(function (PDO $pdo) use ($stmts, $mode, $couponId, $mid) {
                foreach ($stmts as [$sql, $params]) {
                    $st = $pdo->prepare($sql);
                    $st->execute($params);
                }
                if ($mode === 'pay' && $couponId) {
                    $st = $pdo->prepare(SQL_USE_COUPON);
                    $st->execute([$mid, $couponId]);
                    if ($st->rowCount() === 0) {
                        throw new HbTxAbort('COUPON_USED');
                    }
                }
            });
            $rid = $cand;
            break;
        } catch (HbTxAbort $e) {
            fail('COUPON_USED', '이미 사용한 쿠폰이에요. 쿠폰을 다시 선택해 주세요.', 'coupon', 409);
            return;
        } catch (PDOException $e) {
            $em = $e->getMessage();
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                if (strpos($em, 'hb_seat_live_uq') !== false) {   // 동시 예약 경쟁에서 밀림
                    fail('SEAT_TAKEN', '선택한 좌석 중 일부가 먼저 예약되었어요. 열차를 다시 선택해 주세요.', null, 409);
                    return;
                }
                if (strpos($em, 'PRIMARY') !== false) {           // 예약번호 충돌 → 다시 뽑기
                    continue;
                }
            }
            fail('SERVER_ERROR', '예매 처리 중 오류가 발생했어요.', null, 500);
            return;
        }
    }
    if ($rid === null) {
        fail('SERVER_ERROR', '예매 처리 중 오류가 발생했어요.', null, 500);
        return;
    }

    if (!empty($d['cartId'])) {
        [$clause, $cparams] = cart_owner_clause();
        execute_query('DELETE FROM hb_cart_items WHERE cart_id=? AND ' . $clause,
            array_merge([(string) $d['cartId']], $cparams));
    }
    if (!$mid) {
        $rids = $_SESSION['guest_rids'] ?? [];
        $rids[] = $rid;
        $_SESSION['guest_rids'] = array_values(array_unique($rids));
    }
    hb_access_note(['pay' => 'new', 'mode' => $mode, 'rid' => $rid]);
    ok([
        'rid' => $rid, 'status' => $status, 'total' => $total, 'couponOff' => $off,
        'deadline' => $mode === 'hold' ? $deadline->format('c') : null,
    ], 201);
});
