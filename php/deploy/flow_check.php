<?php
// =====================================================================
// deploy/flow_check.php — 배포 후 기능 점검 (서버에서 CLI 로 실행)
//
//   사용:  php deploy/flow_check.php [주소]      (기본 http://127.0.0.1:5000)
//
// 체험 계정(hanbit)과 비회원으로 실제 API 를 순서대로 호출한다:
//   로그인 → 열차·좌석 조회 → 장바구니 → 예약·취소 → 결제·반환 → 접수 → 비회원 예매·조회·반환 → 예전 주소
// 줄마다 "메서드 경로 상태코드 결과" 를 찍는다. 아래는 정상일 때도 ERR 로 나오는 줄이다.
//   - 첫 /api/member/me, 마지막 /api/member/me : LOGIN_REQUIRED (로그인 전·후 확인)
//   - 두 번째 로그인 줄 : INVALID_CREDENTIALS (틀린 비밀번호)
//   - 세 번째 결제 줄 : SEAT_TAKEN (같은 좌석 재결제)
//   - /api/staff/voc : FORBIDDEN (일반 회원)
//   - 비회원 조회 둘째 줄 : WRONG_PASSWORD
// 그 외에 ERR 나 500 이 보이면 /var/log/hanbit/apache_error.log 를 본다.
//
// ⚠ 실행할 때마다 DB 에 점검용 데이터가 남는다: 예약 3건(취소·반환 상태, 좌석은 풀림),
//   고객의 소리 "점검용 접수" 1건, 공지 1번 조회수 +1. 격리 실습망에서만 쓴다.
// 웹으로는 열리지 않는다(.htaccess 가 모든 요청을 index.php 로 보내고, 배포 때 deploy/ 는 빠진다).
// =====================================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$B = rtrim($argv[1] ?? 'http://127.0.0.1:5000', '/'); $jar = tempnam(sys_get_temp_dir(), 'hbj'); $TMP = [$jar];
function call(string $m, string $path, $body = null, ?string $j = null): array {
    global $B, $jar; $c = curl_init($B . $path);
    curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $j ?? $jar, CURLOPT_COOKIEFILE => $j ?? $jar, CURLOPT_TIMEOUT => 15]);
    if ($body !== null) { curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE)); curl_setopt($c, CURLOPT_HTTPHEADER, ['Content-Type: application/json']); }
    $r = curl_exec($c); $s = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
    $d = json_decode((string) $r, true);
    $ok = is_array($d) ? ($d['ok'] ? 'ok' : 'ERR ' . ($d['error']['code'] ?? '?') . ' ' . ($d['error']['message'] ?? '')) : 'non-json';
    printf("%-6s %-52s %d %s\n", $m, mb_strimwidth($path, 0, 52, '…'), $s, $ok);
    return $d['data'] ?? [];
}
$date = (new DateTime('+3 days'))->format('Y-m-d');
echo "== 회원 흐름 (날짜 $date)\n";
call('GET', '/api/member/me');
call('POST', '/api/auth/login', ['id' => 'hanbit', 'pw' => 'wrong-pw']);
$d = call('POST', '/api/auth/login', ['id' => 'hanbit', 'pw' => 'hanbit1234']);
$d = call('GET', '/api/member/me'); echo "   member=", json_encode($d['member'] ?? null, JSON_UNESCAPED_UNICODE), "\n";
$s = call('POST', '/api/ticket/search', ['dep' => '서울', 'arr' => '부산', 'date' => $date, 'ret' => null, 'trip' => 'one', 'pax' => ['ad' => 1, 'ch' => 0, 'se' => 0], 'leg' => 1, 'filt' => 'all']);
$trains = $s['trains'] ?? []; echo "   trains=", count($trains), " km=", $s['km'] ?? '?', " first=", $trains[0]['id'] ?? '-', "\n";
$tr = null; foreach ($trains as $t) { if (($t['fares']['일반']['remain'] ?? 1) > 0) { $tr = $t; break; } } $tr = $tr ?? ($trains[0] ?? null);
if ($tr) {
    echo "   pick=", $tr['id'], " fares=", json_encode($tr['fares'] ?? null, JSON_UNESCAPED_UNICODE), "\n";
    $sd = call('GET', '/api/ticket/seats?train=' . rawurlencode($tr['id']) . '&cls=' . rawurlencode('일반'));
    $taken = array_flip($sd['taken'] ?? []); $L = $sd['layout'] ?? ['rows' => 15, 'cols' => ['A', 'B', 'C', 'D']]; $free = [];
    for ($r = 1; $r <= $L['rows'] && count($free) < 3; $r++) foreach ($L['cols'] as $cName) { if (!isset($taken[$r . $cName]) && count($free) < 3) $free[] = $r . $cName; }
    echo "   car=", $sd['car'] ?? '?', " taken=", count($taken), " free3=", implode(',', $free), "\n";
    $leg = fn($seat) => [['train' => $tr['id'], 'cls' => '일반', 'seats' => [['car' => $sd['car'], 'seat' => $seat]]]];
    $c = call('POST', '/api/member/cart', ['q' => ['dep' => '서울', 'arr' => '부산', 'date' => $date, 'ret' => $date, 'trip' => 'one', 'ad' => 1, 'ch' => 0, 'se' => 0], 'legs' => $leg($free[0])]);
    $cl = call('GET', '/api/member/cart'); $cid = $cl['items'][0]['id'] ?? null; echo "   cart items=", count($cl['items'] ?? []), "\n";
    if ($cid) call('DELETE', '/api/member/cart/' . rawurlencode((string) $cid));
    $base = ['trip' => 'one', 'pax' => ['ad' => 1, 'ch' => 0, 'se' => 0], 'agree' => true, 'coupon' => null, 'cartId' => null];
    $h = call('POST', '/api/ticket/pay', $base + ['mode' => 'hold', 'method' => null, 'legs' => $leg($free[0]), 'cardLast4' => null]);
    if (!empty($h['rid'])) { call('GET', '/api/ticket/reservations/' . $h['rid']); call('POST', '/api/ticket/reservations/' . $h['rid'] . '/cancel', new stdClass()); }
    $p = call('POST', '/api/ticket/pay', $base + ['mode' => 'pay', 'method' => '신용·체크카드', 'legs' => $leg($free[1]), 'cardLast4' => '1234']);
    $rid = $p['rid'] ?? null; echo "   rid=", $rid, " data=", json_encode($p, JSON_UNESCAPED_UNICODE), "\n";
    call('POST', '/api/ticket/pay', $base + ['mode' => 'pay', 'method' => '신용·체크카드', 'legs' => $leg($free[1]), 'cardLast4' => '1234']);   // 같은 좌석 → SEAT_TAKEN 기대
    $l = call('GET', '/api/ticket/reservations?view=all'); echo "   reservations=", count($l['reservations'] ?? []), "\n";
    foreach (['myticket', 'reserved', 'refund', 'recent', 'history'] as $v) call('GET', '/api/ticket/reservations?view=' . $v);
    call('GET', '/api/member/mileage');
    if ($rid) { $q = call('GET', "/api/ticket/reservations/$rid/refund-quote"); echo "   quote=", json_encode($q), "\n"; call('POST', "/api/ticket/reservations/$rid/refund", new stdClass()); }
}
call('POST', '/api/content/view', ['type' => 'notice', 'id' => '1']);
$f = call('POST', '/api/customer/forms', ['formId' => 'voc', 'data' => ['kind' => '문의', 'title' => '점검용 접수', 'body' => 'PHP 판 점검', 'name' => '김한빛', 'phone' => '01012345678', 'email' => 'hanbit@example.com']]);
echo "   form=", json_encode($f, JSON_UNESCAPED_UNICODE), "\n";
call('GET', '/api/customer/forms/mine?formId=voc');
if (!empty($f['no'])) call('GET', '/api/customer/forms/' . $f['no']);
call('GET', '/api/staff/voc');                 // 일반 회원 → FORBIDDEN 기대
call('PUT', '/api/member/me', ['name' => '김한빛', 'phone' => '01012345678', 'email' => 'hanbit@example.com', 'pw' => 'hanbit1234']);
call('GET', '/api/content/notices');           // 뼈대 → 501 기대
call('POST', '/api/auth/logout', new stdClass());
call('GET', '/api/member/me');

echo "== 비회원 흐름\n"; $gj = tempnam(sys_get_temp_dir(), 'hbg'); $TMP[] = $gj;
if ($tr) {
    $g = call('POST', '/api/ticket/pay', $base + ['mode' => 'pay', 'method' => '신용·체크카드', 'legs' => $leg($free[2]), 'cardLast4' => '1234', 'guest' => ['name' => '점검용', 'phone' => '01099990000', 'pw' => '1234', 'pw2' => '1234']], $gj);
    $grid = $g['rid'] ?? null; echo "   guest rid=", $grid, "\n";
    $nj = tempnam(sys_get_temp_dir(), 'hbn'); $TMP[] = $nj;     // 새 세션에서 조회
    $r = call('POST', '/api/guest/ticket', ['type' => 'guest', 'by' => 'id', 'rid' => $grid, 'pw' => '1234'], $nj); echo "   found=", count($r['reservations'] ?? []), "\n";
    call('POST', '/api/guest/ticket', ['type' => 'guest', 'by' => 'id', 'rid' => $grid, 'pw' => '0000'], $nj);
    $r = call('POST', '/api/guest/ticket', ['type' => 'guest', 'by' => 'phone', 'name' => '점검용', 'phone' => '01099990000', 'pw' => '1234'], $nj); echo "   found=", count($r['reservations'] ?? []), "\n";
    call('POST', '/api/guest/ticket', ['type' => 'ghist', 'name' => '점검용', 'phone' => '01099990000', 'pw' => '1234'], $nj);
    if ($grid) { call('GET', "/api/ticket/reservations/$grid/refund-quote", null, $nj); call('POST', "/api/ticket/reservations/$grid/refund", new stdClass(), $nj); }
}
echo "== 예전 주소\n"; $oj = tempnam(sys_get_temp_dir(), 'hbo'); $TMP[] = $oj;
call('POST', '/api/login', ['id' => 'hanbit', 'pw' => 'hanbit1234'], $oj); call('GET', '/api/me', null, $oj); call('POST', '/api/logout', new stdClass(), $oj);
foreach ($TMP as $t) { @unlink($t); }   // 쿠키 임시 파일 정리
