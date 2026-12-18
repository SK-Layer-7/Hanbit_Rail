<?php
// =====================================================================
// api/mileage.php — 마일리지 조회·기부 / 조회수 (원본 app.py 이식)
//   GET  /api/member/mileage
//   POST /api/member/mileage/donate
//   POST /api/content/view
//   전부 PDO 바인딩 + 트랜잭션. 의도된 취약점 없음.
//   [PostgreSQL→MariaDB] ON CONFLICT..DO UPDATE RETURNING
//                        → INSERT..ON DUPLICATE KEY UPDATE 후 SELECT.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

const HB_VIEW_TYPES = ['notice', 'faq', 'stations', 'lost', 'travel'];

hb_route('GET', '/member/mileage', function (): void {
    $u = require_member();
    if ($u === null) {
        return;
    }
    $m = mileage_of($u['member_id'], (int) $u['donated_points']);
    $coupons = execute_query(
        'SELECT c.coupon_id id, c.name, c.rate, uc.used FROM hb_member_coupons uc '
        . 'JOIN hb_coupons c ON c.coupon_id=uc.coupon_id WHERE uc.member_id=?', [$u['member_id']], true);
    foreach ($coupons as &$c) {
        $c['rate'] = (float) $c['rate'];
        $c['used'] = (bool) $c['used'];
    }
    unset($c);
    ok(['earned' => $m['earned'], 'used' => $m['used'], 'bal' => $m['bal'], 'coupons' => $coupons]);
});

hb_route('POST', '/member/mileage/donate', function (): void {
    $u = require_member();
    if ($u === null) {
        return;
    }
    $d = body();
    $raw = $d['amt'] ?? 0;
    $amt = is_numeric($raw) ? (int) $raw : 0;
    if ($amt < 100 || $amt % 100 !== 0) {
        fail('VALIDATION_ERROR', '100점 단위로 입력해 주세요.', 'amt');
        return;
    }
    $mid = $u['member_id'];
    try {
        $left = hb_run_tx(function (PDO $pdo) use ($mid, $amt): int {
            // 회원 행을 잠그고 잔액을 재계산 → 동시요청 직렬화, 잔액 초과 차감 방지.
            $st = $pdo->prepare('SELECT donated_points FROM hb_members WHERE member_id=? FOR UPDATE');
            $st->execute([$mid]);
            $donated = (int) $st->fetch()['donated_points'];
            $st2 = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) s FROM hb_reservations "
                . "WHERE member_id=? AND status='발권완료'");
            $st2->execute([$mid]);
            $earned = (int) floor((int) $st2->fetch()['s'] * 0.05);
            $bal = max(0, $earned - $donated);
            if ($amt > $bal) {
                throw new HbTxAbort('OVER_BALANCE');
            }
            $st3 = $pdo->prepare('UPDATE hb_members SET donated_points=donated_points+?, updated_at=now() '
                . 'WHERE member_id=?');
            $st3->execute([$amt, $mid]);
            return $bal - $amt;
        });
    } catch (HbTxAbort $e) {
        fail('VALIDATION_ERROR', '기부 가능한 마일리지보다 많아요.', 'amt');
        return;
    }
    ok(['donated' => $amt, 'bal' => $left]);
});

hb_route('POST', '/content/view', function (): void {
    $d = body();
    $vtype = $d['type'] ?? null;
    $tid = (string) ($d['id'] ?? '');
    if (!in_array($vtype, HB_VIEW_TYPES, true) || $tid === '' || mb_strlen($tid) > 40) {
        fail('VALIDATION_ERROR', '조회 대상을 확인해 주세요.', 'type');
        return;
    }
    // ON CONFLICT..RETURNING → ON DUPLICATE KEY UPDATE 후 같은 트랜잭션에서 SELECT.
    $count = hb_run_tx(function (PDO $pdo) use ($vtype, $tid): int {
        $st = $pdo->prepare(
            'INSERT INTO hb_page_views (view_type,target_id,view_count) VALUES (?,?,1) '
            . 'ON DUPLICATE KEY UPDATE view_count=view_count+1, updated_at=now()');
        $st->execute([$vtype, $tid]);
        $sel = $pdo->prepare('SELECT view_count FROM hb_page_views WHERE view_type=? AND target_id=?');
        $sel->execute([$vtype, $tid]);
        return (int) $sel->fetch()['view_count'];
    });
    ok(['type' => $vtype, 'id' => $tid, 'count' => $count]);
});
