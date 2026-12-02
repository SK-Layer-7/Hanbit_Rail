<?php
// =====================================================================
// admin/pages/members.php — 회원 관리 (뼈대)
//
// 지금 hb_members.status 는 ACTIVE / WITHDRAWN 두 값만 허용한다.
// '이용 정지'를 넣으려면 SUSPENDED 값이 필요하다
// (db/migrations/002_admin_draft.sql). 로그인·권한 쿼리가 전부
// status='ACTIVE' 조건이라, 값만 바꾸면 정지된 회원은 바로 막힌다.
// =====================================================================
declare(strict_types=1);

function admin_page_member_list(array $p, ?array $staff): void {
    $filter = [
        'q'      => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',        // 아이디 / 이름 / 휴대폰 / 이메일
        'status' => is_string($_GET['status'] ?? null) ? $_GET['status'] : '',   // '' | ACTIVE | WITHDRAWN | SUSPENDED
        'role'   => is_string($_GET['role'] ?? null) ? $_GET['role'] : '',       // '' | MEMBER | STAFF
        'page'   => max(1, (int) ($_GET['page'] ?? 1)),
    ];

    // TODO: hb_members 검색. LIKE 는 반드시 ? 바인딩으로(api/staff.php 의 $like 만드는 방식 참고).
    //       password_hash 는 SELECT 하지 않는다.
    $items = [];
    $total = null;

    admin_render('members_list', [
        'title' => '회원 관리', 'active' => 'members', 'staff' => $staff,
        'filter' => $filter, 'items' => $items, 'total' => $total,
    ]);
}

function admin_page_member_detail(array $p, ?array $staff): void {
    $id = $p['id'];

    // TODO: 아이디 형식(RE_ID: 영소문자·숫자 4~16자) 확인 → 회원 1건 조회 → 없으면 404.
    //       함께 보여줄 것: 최근 예약(hb_reservations), 문의 내역(hb_form_submissions).
    $member = null;
    $reservations = [];

    admin_render('member_detail', [
        'title' => '회원 ' . $id, 'active' => 'members', 'staff' => $staff,
        'id' => $id, 'member' => $member, 'reservations' => $reservations,
    ]);
}

function admin_page_member_status(array $p, ?array $staff): void {
    $id = $p['id'];

    // TODO: $_POST['status'] 가 허용값인지 확인 → UPDATE hb_members SET status=?
    //       - 자기 자신은 정지할 수 없게 한다($id === $staff['member_id'] 이면 거부).
    //       → admin_audit('member.status', 'member', $id, ['to' => ...]);
    admin_flash('상태 변경은 아직 구현되지 않았어요.');
    admin_redirect('/members/' . rawurlencode($id), 303);
}

function admin_page_member_role(array $p, ?array $staff): void {
    $id = $p['id'];

    // TODO: $_POST['role'] 이 MEMBER / STAFF 인지 확인 → UPDATE hb_members SET role=?
    //       - 자기 자신의 STAFF 권한은 뺄 수 없게 한다(직원이 0명이 되는 것 방지).
    //       → admin_audit('member.role', 'member', $id, ['to' => ...]);
    admin_flash('권한 변경은 아직 구현되지 않았어요.');
    admin_redirect('/members/' . rawurlencode($id), 303);
}
