<?php
// =====================================================================
// admin/pages/members.php — 회원 관리
//
// hb_members.status 는 기본 스키마에서 ACTIVE / WITHDRAWN 두 값만 허용한다.
// '이용 정지(SUSPENDED)'는 db/migrations/002_admin.sql 를 적용해야
// 쓸 수 있다. 미적용 상태에서 SUSPENDED 로 바꾸면 CHECK 제약에 걸리므로,
// 저장 실패를 잡아 안내 문구를 보여준다(500 로 떨어지지 않게).
// 로그인·권한 쿼리가 전부 status='ACTIVE' 조건이라, 정지하면 바로 막힌다.
// =====================================================================
declare(strict_types=1);

const ADMIN_MEMBER_PAGE_SIZE = 10;
const ADMIN_RE_MEMBER_ID = '/^[a-z0-9]{4,16}$/';
const ADMIN_MEMBER_STATUSES = ['ACTIVE', 'WITHDRAWN', 'SUSPENDED'];
const ADMIN_MEMBER_ROLES = ['MEMBER', 'STAFF'];

function admin_page_member_list(array $p, ?array $staff): void {
    $q = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 50);
    $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
    if ($status !== '' && !in_array($status, ADMIN_MEMBER_STATUSES, true)) {
        $status = '';
    }
    $role = is_string($_GET['role'] ?? null) ? $_GET['role'] : '';
    if ($role !== '' && !in_array($role, ADMIN_MEMBER_ROLES, true)) {
        $role = '';
    }
    $filter = ['q' => $q, 'status' => $status, 'role' => $role,
        'page' => max(1, (int) ($_GET['page'] ?? 1))];

    $where = '1=1';
    $params = [];
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where .= ' AND (member_id LIKE ? OR name LIKE ? OR phone LIKE ? OR email LIKE ?)';
        $params = array_merge($params, array_fill(0, 4, $like));
    }
    if ($status !== '') {
        $where .= ' AND status=?';
        $params[] = $status;
    }
    if ($role !== '') {
        $where .= ' AND role=?';
        $params[] = $role;
    }

    $total = (int) execute_query(
        'SELECT COUNT(*) c FROM hb_members WHERE ' . $where, $params, true, true)['c'];
    $pages = max(1, (int) ceil($total / ADMIN_MEMBER_PAGE_SIZE));
    $page = min(max($filter['page'], 1), $pages);
    $filter['page'] = $page;

    $limit = (int) ADMIN_MEMBER_PAGE_SIZE;
    $offset = (int) (($page - 1) * ADMIN_MEMBER_PAGE_SIZE);
    // password_hash 는 조회하지 않는다.
    $items = execute_query(
        'SELECT member_id, name, phone, email, joined_on, status, role FROM hb_members WHERE '
        . $where . " ORDER BY created_at DESC, member_id LIMIT $limit OFFSET $offset",
        $params, true);

    // 화면 위쪽 요약: 검색 조건과 무관한 전체 회원 수(일반 회원 / 직원).
    $sum = execute_query(
        "SELECT COUNT(*) a, COALESCE(SUM(role='STAFF'),0) s FROM hb_members", [], true, true);
    $summary = ['all' => (int) $sum['a'], 'staff' => (int) $sum['s'],
        'member' => (int) $sum['a'] - (int) $sum['s']];

    admin_render('members_list', [
        'title' => '회원 관리', 'active' => 'members', 'staff' => $staff,
        'summary' => $summary,
        'filter' => $filter, 'items' => $items, 'total' => $total, 'pages' => $pages,
    ]);
}

function admin_page_member_detail(array $p, ?array $staff): void {
    $id = $p['id'];
    if (!preg_match(ADMIN_RE_MEMBER_ID, $id)) {
        admin_error(404, '아이디 형식을 확인해 주세요.');
        return;
    }

    $member = execute_query(
        'SELECT member_id, name, phone, email, joined_on, status, role, donated_points '
        . 'FROM hb_members WHERE member_id=?', [$id], true, true);
    if (!$member) {
        admin_error(404, '해당 회원을 찾을 수 없어요.');
        return;
    }

    $reservations = execute_query(
        'SELECT reservation_id, status, total_amount, created_at FROM hb_reservations '
        . 'WHERE member_id=? ORDER BY created_at DESC LIMIT 10', [$id], true);
    foreach ($reservations as &$r) {
        $r['created_at'] = admin_dt($r['created_at']);
    }
    unset($r);

    admin_render('member_detail', [
        'title' => '회원 관리', 'active' => 'members', 'staff' => $staff,
        'id' => $id, 'member' => $member, 'reservations' => $reservations,
    ]);
}

/**
 * 상세 화면의 '변경 저장': 상태와 권한을 한 번에 받아 바뀐 것만 고친다.
 * 작업 기록은 상태·권한을 따로 남긴다(member.status / member.role).
 */
function admin_page_member_manage(array $p, ?array $staff): void {
    $id = $p['id'];
    if (!preg_match(ADMIN_RE_MEMBER_ID, $id)) {
        admin_error(404, '아이디 형식을 확인해 주세요.');
        return;
    }
    $back = '/members/' . rawurlencode($id);
    $toStatus = $_POST['status'] ?? '';
    $toRole = $_POST['role'] ?? '';
    if (!is_string($toStatus) || !in_array($toStatus, ADMIN_MEMBER_STATUSES, true)
        || !is_string($toRole) || !in_array($toRole, ADMIN_MEMBER_ROLES, true)) {
        admin_flash('상태와 권한 값을 확인해 주세요.');
        admin_redirect($back, 303);
        return;
    }
    $cur = execute_query('SELECT status, role FROM hb_members WHERE member_id=?', [$id], true, true);
    if (!$cur) {
        admin_error(404, '해당 회원을 찾을 수 없어요.');
        return;
    }
    // 자기 자신은 정지·탈퇴시키거나 직원 권한을 뺄 수 없다(스스로를 잠그는 것 방지).
    if ($id === $staff['member_id'] && ($toStatus !== 'ACTIVE' || $toRole !== 'STAFF')) {
        admin_flash('자기 자신의 상태나 직원 권한은 바꿀 수 없어요.');
        admin_redirect($back, 303);
        return;
    }

    $done = [];
    try {
        if ($toStatus !== $cur['status']) {
            execute_query('UPDATE hb_members SET status=? WHERE member_id=?', [$toStatus, $id]);
            admin_audit('member.status', 'member', $id, ['to' => $toStatus]);
            $done[] = "상태를 '" . ADMIN_MEMBER_STATUS_LABELS[$toStatus] . "'(으)로";
        }
        if ($toRole !== $cur['role']) {
            execute_query('UPDATE hb_members SET role=? WHERE member_id=?', [$toRole, $id]);
            admin_audit('member.role', 'member', $id, ['to' => $toRole]);
            $done[] = "권한을 '" . ADMIN_MEMBER_ROLE_LABELS[$toRole] . "'(으)로";
        }
    } catch (Throwable $e) {
        error_log('[hanbit-admin] member.manage: ' . $e->getMessage());
        admin_flash('저장하지 못했어요. 잠시 뒤에 다시 시도해 주세요.');
        admin_redirect($back, 303);
        return;
    }

    admin_flash($done ? implode(', ', $done) . ' 바꿨어요.' : '바뀐 내용이 없어요.');
    admin_redirect($back, 303);
}

function admin_page_member_status(array $p, ?array $staff): void {
    $id = $p['id'];
    if (!preg_match(ADMIN_RE_MEMBER_ID, $id)) {
        admin_error(404, '아이디 형식을 확인해 주세요.');
        return;
    }
    $to = $_POST['status'] ?? '';
    if (!is_string($to) || !in_array($to, ADMIN_MEMBER_STATUSES, true)) {
        admin_flash('상태 값을 확인해 주세요.');
        admin_redirect('/members/' . rawurlencode($id), 303);
        return;
    }
    // 자기 자신은 정지/탈퇴시킬 수 없다(관리자가 스스로를 잠그는 것 방지).
    if ($id === $staff['member_id'] && $to !== 'ACTIVE') {
        admin_flash('자기 자신의 상태는 바꿀 수 없어요.');
        admin_redirect('/members/' . rawurlencode($id), 303);
        return;
    }

    try {
        $n = execute_query(
            'UPDATE hb_members SET status=? WHERE member_id=?', [$to, $id]);
    } catch (Throwable $e) {
        // SUSPENDED 는 002 마이그레이션 적용 전에는 CHECK 제약에 걸린다.
        error_log('[hanbit-admin] member.status: ' . $e->getMessage());
        admin_flash('상태를 바꾸지 못했어요. (이용 정지는 db/migrations/002_admin.sql 적용 후 쓸 수 있어요)');
        admin_redirect('/members/' . rawurlencode($id), 303);
        return;
    }
    if ($n === 0) {
        admin_error(404, '해당 회원을 찾을 수 없어요.');
        return;
    }

    admin_audit('member.status', 'member', $id, ['to' => $to]);
    admin_flash('상태를 \'' . ADMIN_MEMBER_STATUS_LABELS[$to] . '\'(으)로 바꿨어요.');
    admin_redirect('/members/' . rawurlencode($id), 303);
}

function admin_page_member_role(array $p, ?array $staff): void {
    $id = $p['id'];
    if (!preg_match(ADMIN_RE_MEMBER_ID, $id)) {
        admin_error(404, '아이디 형식을 확인해 주세요.');
        return;
    }
    $to = $_POST['role'] ?? '';
    if (!is_string($to) || !in_array($to, ADMIN_MEMBER_ROLES, true)) {
        admin_flash('권한 값을 확인해 주세요.');
        admin_redirect('/members/' . rawurlencode($id), 303);
        return;
    }
    // 자기 자신의 직원 권한은 뺄 수 없다(직원이 0명이 되는 상황 방지).
    if ($id === $staff['member_id'] && $to !== 'STAFF') {
        admin_flash('자기 자신의 직원 권한은 해제할 수 없어요.');
        admin_redirect('/members/' . rawurlencode($id), 303);
        return;
    }

    $n = execute_query('UPDATE hb_members SET role=? WHERE member_id=?', [$to, $id]);
    if ($n === 0) {
        admin_error(404, '해당 회원을 찾을 수 없어요.');
        return;
    }

    admin_audit('member.role', 'member', $id, ['to' => $to]);
    admin_flash('권한을 \'' . ADMIN_MEMBER_ROLE_LABELS[$to] . '\'(으)로 바꿨어요.');
    admin_redirect('/members/' . rawurlencode($id), 303);
}
