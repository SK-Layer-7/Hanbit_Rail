<?php
// =====================================================================
// api/cart.php — 장바구니 담기/조회/삭제 (원본 app.py 이식)
//   GET    /api/member/cart
//   POST   /api/member/cart
//   DELETE /api/member/cart/{cart_id}
//   소유자 판별: 회원은 member_id, 비로그인은 세션키(cart_owner_clause).
//   전부 PDO 바인딩. 의도된 취약점 없음.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

hb_route('GET', '/member/cart', function (): void {
    [$clause, $params] = cart_owner_clause();
    $rows = execute_query('SELECT * FROM hb_cart_items WHERE ' . $clause . ' ORDER BY created_at',
        $params, true);
    $items = [];
    foreach ($rows as $r) {
        $q = json_decode((string) $r['query'], true) ?: [];
        $legs = json_decode((string) $r['legs'], true) ?: [];
        $pax = ['ad' => (int) ($q['ad'] ?? 0), 'ch' => (int) ($q['ch'] ?? 0), 'se' => (int) ($q['se'] ?? 0)];
        $total = 0;
        foreach ($legs as $l) {
            $total += hb_leg_fare((int) $l['fare'], $pax);
        }
        $items[] = ['id' => $r['cart_id'], 'at' => hb_iso($r['created_at']),
                    'q' => $q, 'legs' => $legs, 'total' => $total];
    }
    ok(['items' => $items]);
});

hb_route('POST', '/member/cart', function (): void {
    $d = body();
    [$clause, $params] = cart_owner_clause();
    $cnt = execute_query('SELECT COUNT(*) c FROM hb_cart_items WHERE ' . $clause, $params, true, true);
    if ((int) $cnt['c'] >= 10) {
        fail('CART_FULL', '장바구니에는 10건까지 담을 수 있어요.', null, 409);
        return;
    }
    $q = is_array($d['q'] ?? null) ? $d['q'] : [];
    $pax = ['ad' => (int) ($q['ad'] ?? 0), 'ch' => (int) ($q['ch'] ?? 0), 'se' => (int) ($q['se'] ?? 0)];
    [$res, $msg] = validate_legs(is_array($d['legs'] ?? null) ? $d['legs'] : [], $pax);
    if ($msg !== null) {
        fail('VALIDATION_ERROR', $msg, 'legs');
        return;
    }
    $legsJson = [];
    foreach ($res['norm'] as $lg) {
        $tr = $lg['tr'];
        $legsJson[] = [
            'tr' => ['id' => $tr['id'], 'k' => $tr['k'], 'no' => $tr['no'], 'dep' => $tr['dep'],
                     'arr' => $tr['arr'], 'date' => $tr['date'], 't' => $tr['t'], 'dm' => $tr['dm']],
            'cls' => $lg['cls'], 'seats' => $lg['seats'], 'fare' => $lg['unit'],
        ];
    }
    $cartId = 'C' . (string) (int) round(microtime(true) * 1000);
    $mid = current_member();
    $sid = $mid ? null : ($_SESSION['sid'] ?? null);
    execute_query(
        'INSERT INTO hb_cart_items (cart_id,member_id,session_key,`query`,legs) VALUES (?,?,?,?,?)',
        [$cartId, $mid, $sid,
         json_encode($q, JSON_UNESCAPED_UNICODE),
         json_encode($legsJson, JSON_UNESCAPED_UNICODE)]);
    ok(['id' => $cartId], 201);
});

hb_route('DELETE', '/member/cart/{cart_id}', function (array $p): void {
    $cartId = $p['cart_id'];
    [$clause, $params] = cart_owner_clause();
    $r = execute_query('SELECT 1 FROM hb_cart_items WHERE cart_id=? AND ' . $clause,
        array_merge([$cartId], $params), true, true);
    if (!$r) {
        fail('FORBIDDEN', '삭제 권한이 없어요.', null, 403);
        return;
    }
    execute_query('DELETE FROM hb_cart_items WHERE cart_id=?', [$cartId]);
    ok(['id' => $cartId]);
});
