<?php
// =====================================================================
// admin/pages/auth.php — 관리자 로그인 / 로그아웃 (구현됨)
//   일반 사이트의 /api/auth/login 은 실습용으로 일부러 취약하게 둔 곳이다.
//   관리자 로그인은 그 코드를 쓰지 않고, 바인딩 쿼리로 따로 확인한다.
//   세션은 일반 사이트와 같은 키(member_id)를 쓴다.
// =====================================================================
declare(strict_types=1);

function admin_page_login_form(array $p, ?array $staff): void {
    if (admin_current_staff() !== null) {
        admin_redirect('/');
        return;
    }
    admin_render('login', ['title' => '관리자 로그인', 'bare' => true, 'error' => null, 'id' => '']);
}

function admin_page_login(array $p, ?array $staff): void {
    $id = is_string($_POST['id'] ?? null) ? trim($_POST['id']) : '';
    $pw = is_string($_POST['pw'] ?? null) ? $_POST['pw'] : '';

    $u = null;
    if ($id !== '' && $pw !== '') {
        $row = execute_query(
            "SELECT member_id, name, role, password_hash FROM hb_members "
            . "WHERE member_id=? AND status='ACTIVE'", [$id], true, true);
        if ($row && $row['role'] === 'STAFF' && werkzeug_check_password_hash($row['password_hash'], $pw)) {
            $u = $row;
        }
    }

    if ($u === null) {
        // 아이디가 없는지, 비밀번호가 틀렸는지, 직원이 아닌지 구분해 알려주지 않는다.
        hb_access_note(['admin_login' => 'fail']);
        admin_render('login', [
            'title' => '관리자 로그인', 'bare' => true,
            'error' => '아이디 또는 비밀번호를 확인해 주세요.', 'id' => $id,
        ], 401);
        return;
    }

    // 로그인 전 세션을 이어 쓰지 않도록 세션 ID 를 새로 발급한다.
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['member_id'] = $u['member_id'];
    hb_access_note(['admin_login' => 'success', 'staff' => $u['member_id']]);
    admin_redirect('/', 303);
}

function admin_page_logout(array $p, ?array $staff): void {
    $_SESSION = [];
    session_regenerate_id(true);
    admin_redirect('/login', 303);
}
