<?php
// =====================================================================
// api/auth.php — 인증/회원정보 엔드포인트 (원본 app.py 이식)
//   POST /api/auth/signup, /api/auth/login★, /api/auth/logout
//   GET/PUT /api/member/me, PUT /api/member/me/password, POST /api/member/me/withdraw
//   ★ login 은 의도적 Blind SQLi (execute_raw_login). 그 외는 전부 바인딩.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';

// -------------------------------------------------------------------
// 1. 회원가입
// -------------------------------------------------------------------
hb_route('POST', '/auth/signup', function (): void {
    $d = body();
    $uid = trim((string) ($d['id'] ?? ''));
    $pw = (string) ($d['pw'] ?? '');
    $pw2 = (string) ($d['pw2'] ?? '');
    $name = trim((string) ($d['name'] ?? ''));
    $phone = digits($d['phone'] ?? '');
    $email = trim((string) ($d['email'] ?? ''));

    if (!preg_match(RE_ID, $uid)) {
        fail('VALIDATION_ERROR', '아이디는 영문 소문자와 숫자 4~16자로 입력해 주세요.', 'sid');
        return;
    }
    // 탈퇴 회원도 행이 남아(status='WITHDRAWN') 같은 아이디 재가입이 막힌다.
    $exists = execute_query('SELECT 1 FROM hb_members WHERE member_id=?', [$uid], true, true);
    if ($exists) {
        fail('ID_UNAVAILABLE', '사용할 수 없는 아이디예요.', 'sid', 409);
        return;
    }
    if (!strong_pw($pw)) {
        fail('VALIDATION_ERROR', '비밀번호는 영문과 숫자를 포함해 8자 이상이어야 해요.', 'spw');
        return;
    }
    if ($pw !== $pw2) {
        fail('VALIDATION_ERROR', '비밀번호 확인이 일치하지 않아요.', 'spw2');
        return;
    }
    if ($name === '' || mb_strlen($name) > 20) {
        fail('VALIDATION_ERROR', '이름을 입력해 주세요.', 'snm');
        return;
    }
    if (!preg_match(RE_PHONE, $phone)) {
        fail('VALIDATION_ERROR', '휴대폰 번호를 확인해 주세요.', 'sph');
        return;
    }
    if (!preg_match(RE_EMAIL, $email) || strlen($email) > 254) {
        fail('VALIDATION_ERROR', '이메일 주소를 확인해 주세요.', 'sem');
        return;
    }
    if (empty($d['agree'])) {
        fail('VALIDATION_ERROR', '필수 약관에 동의해 주세요.', 'agree');
        return;
    }
    try {
        execute_transaction([
            ['INSERT INTO hb_members (member_id,password_hash,name,phone,email) VALUES (?,?,?,?,?)',
             [$uid, werkzeug_generate_password_hash($pw), $name, $phone, $email]],
            ["INSERT INTO hb_member_coupons (member_id,coupon_id) VALUES (?,'NEW10')", [$uid]],
        ]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) === 1062) {        // 동시에 같은 아이디로 가입(PK 중복)
            fail('ID_UNAVAILABLE', '사용할 수 없는 아이디예요.', 'sid', 409);
            return;
        }
        fail('SERVER_ERROR', '가입 처리 중 오류가 발생했어요.', null, 500);
        return;
    }
    $_SESSION['member_id'] = $uid;
    ok(['member' => ['id' => $uid, 'name' => $name]], 201);
});

// -------------------------------------------------------------------
// 2. 로그인  ★★★ [의도적 취약점: Blind SQLi - 훈련용] ★★★
// -------------------------------------------------------------------
hb_route('POST', '/auth/login', function (): void {
    $d = body();
    $uid = $d['id'] ?? '';
    $upw = $d['pw'] ?? '';
    if (!is_string($uid) || !is_string($upw)) {
        $uid = '';
        $upw = '';
    }

    // [의도적 취약점] 1단계: uid 를 바인딩 없이 SQL 에 직접 결합 → 조건 참/거짓이
    //   로그인 성공/실패로 드러나는 Boolean 오라클.
    //   공격 예) id = hanbit' AND 1=1 --  + 올바른 pw → 성공 / 1=2 → 실패
    // 2단계: 찾은 member_id 로 "바인딩된" 질의를 다시 해 해시를 읽고 PHP 에서 검증.
    //   → 주석으로 비번 조건을 지우는 우회는 안 되고, UNION 으로 끼워도 실제 비번 필요.
    // 세미콜론은 거부(여러 문장 차단). 조건 주입에는 불필요.
    $member = null;
    if (strpos($uid, ';') === false) {
        $vulnerableSql =
            "SELECT member_id FROM hb_members "
            . "WHERE member_id = '" . $uid . "' "
            . "AND status = 'ACTIVE'";
        try {
            $rows = execute_raw_login($vulnerableSql);
            if ($rows) {
                $found = execute_query(
                    "SELECT member_id, name, password_hash, role FROM hb_members "
                    . "WHERE member_id=? AND status='ACTIVE'",
                    [(string) $rows[0]['member_id']], true, true);
                if ($found && pw_ok($found['password_hash'], $upw)) {
                    $member = $found;
                }
            }
        } catch (Throwable $e) {
            // 블라인드 유지: DB 오류·조회 데이터 절대 노출 금지. 실패와 동일 응답.
            $member = null;
        }
    }

    header('Content-Type: application/json; charset=utf-8');
    if ($member) {
        $_SESSION = [];
        $_SESSION['member_id'] = $member['member_id'];
        hb_access_note(['login' => 'success']);
        http_response_code(200);
        echo json_encode(['ok' => true, 'data' => ['member' => [
            'id' => $member['member_id'], 'name' => $member['name'], 'role' => $member['role']]]],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }
    // 실패: 성공과 상태코드(200) 동일, 사유 구분 없는 동일 메시지(블라인드 성질 유지).
    hb_access_note(['login' => 'fail']);
    http_response_code(200);
    echo json_encode(['ok' => false, 'error' => [
        'code' => 'INVALID_CREDENTIALS',
        'message' => '아이디 또는 비밀번호를 확인해 주세요.']],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
});

// -------------------------------------------------------------------
hb_route('POST', '/auth/logout', function (): void {
    $_SESSION = [];
    ok(new stdClass());
});

// -------------------------------------------------------------------
// 회원 정보 (마이페이지)
// -------------------------------------------------------------------
hb_route('GET', '/member/me', function (): void {
    $u = require_member();
    if ($u === null) {
        return;
    }
    $mid = $u['member_id'];
    $cnt = execute_query(
        "SELECT COALESCE(SUM(status='발권완료'),0) tk, COALESCE(SUM(status='결제대기'),0) hd "
        . "FROM hb_reservations WHERE member_id=?", [$mid], true, true);
    $cart = execute_query('SELECT COUNT(*) c FROM hb_cart_items WHERE member_id=?', [$mid], true, true);
    $m = mileage_of($mid, (int) $u['donated_points']);
    ok([
        'member' => [
            'id' => $mid, 'name' => $u['name'], 'phone' => $u['phone'], 'email' => $u['email'],
            'joined' => $u['joined_on'], 'donated' => (int) $u['donated_points'], 'role' => $u['role'],
        ],
        'counts' => [
            'issued' => (int) $cnt['tk'], 'holding' => (int) $cnt['hd'],
            'cart' => (int) $cart['c'], 'mileage' => $m['bal'],
        ],
    ]);
});

hb_route('PUT', '/member/me', function (): void {
    $u = require_member();
    if ($u === null) {
        return;
    }
    $d = body();
    if (!pw_ok($u['password_hash'], $d['pw'] ?? null)) {
        fail('WRONG_PASSWORD', '현재 비밀번호가 일치하지 않아요.', 'pw', 403);
        return;
    }
    $name = trim((string) ($d['name'] ?? ''));
    $phone = digits($d['phone'] ?? '');
    $email = trim((string) ($d['email'] ?? ''));
    if ($name === '' || mb_strlen($name) > 20) {
        fail('VALIDATION_ERROR', '이름을 입력해 주세요.', 'name');
        return;
    }
    if (!preg_match(RE_PHONE, $phone)) {
        fail('VALIDATION_ERROR', '휴대폰 번호를 확인해 주세요.', 'phone');
        return;
    }
    if (!preg_match(RE_EMAIL, $email) || strlen($email) > 254) {
        fail('VALIDATION_ERROR', '이메일 주소를 확인해 주세요.', 'email');
        return;
    }
    execute_query('UPDATE hb_members SET name=?, phone=?, email=?, updated_at=now() WHERE member_id=?',
        [$name, $phone, $email, $u['member_id']]);
    ok(['member' => ['id' => $u['member_id'], 'name' => $name, 'phone' => $phone, 'email' => $email]]);
});

hb_route('PUT', '/member/me/password', function (): void {
    $u = require_member();
    if ($u === null) {
        return;
    }
    $d = body();
    if (!pw_ok($u['password_hash'], $d['op'] ?? null)) {
        fail('WRONG_PASSWORD', '현재 비밀번호가 일치하지 않아요.', 'op', 403);
        return;
    }
    $np = (string) ($d['np'] ?? '');
    if (!strong_pw($np)) {
        fail('VALIDATION_ERROR', '새 비밀번호는 영문과 숫자를 포함해 8자 이상이어야 해요.', 'np');
        return;
    }
    if ($np !== (string) ($d['np2'] ?? '')) {
        fail('VALIDATION_ERROR', '새 비밀번호 확인이 일치하지 않아요.', 'np2');
        return;
    }
    execute_query('UPDATE hb_members SET password_hash=?, updated_at=now() WHERE member_id=?',
        [werkzeug_generate_password_hash($np), $u['member_id']]);
    ok(new stdClass());
});

hb_route('POST', '/member/me/withdraw', function (): void {
    $u = require_member();
    if ($u === null) {
        return;
    }
    $d = body();
    if (!pw_ok($u['password_hash'], $d['pw'] ?? null)) {
        fail('WRONG_PASSWORD', '비밀번호가 일치하지 않아요.', 'pw', 403);
        return;
    }
    if (empty($d['agree'])) {
        fail('VALIDATION_ERROR', '안내 사항 확인에 동의해 주세요.', 'agree');
        return;
    }
    // 행은 남기고 상태만 바꾼다. 예약은 지우지 않고, 같은 아이디 재가입은 막힌다.
    execute_query("UPDATE hb_members SET status='WITHDRAWN', withdrawn_at=now(), updated_at=now() "
        . "WHERE member_id=?", [$u['member_id']]);
    $_SESSION = [];
    ok(new stdClass());
});
