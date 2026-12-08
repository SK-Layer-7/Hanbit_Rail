<?php
// =====================================================================
// admin/pages/audit.php — 작업 기록 (읽기 전용)
//
// admin_audit() 이 hb_admin_audit 에 남긴 기록을 최신순으로 보여 준다.
// 누가(직원) 언제 무엇을(작업) 어디에(대상) 했는지 확인하는 화면이고,
// 여기서 기록을 고치거나 지우는 기능은 두지 않는다.
// 테이블이 없으면(db/migrations/002_admin.sql 미적용) 안내만 보여 준다.
// =====================================================================
declare(strict_types=1);

const ADMIN_AUDIT_PAGE_SIZE = 15;

/** 작업 이름 → 화면 표시. 표에 없는 값은 원래 이름 그대로 보여 준다. */
const ADMIN_AUDIT_ACTIONS = [
    'voc.reply'     => '문의 답변',
    'member.status' => '회원 상태 변경',
    'member.role'   => '회원 권한 변경',
    'notice.create' => '공지 등록',
    'notice.update' => '공지 수정',
    'notice.delete' => '공지 삭제',
    'content.save'  => '콘텐츠 저장',
    'content.delete' => '콘텐츠 삭제',
    'category.add'    => '분류 추가',
    'category.rename' => '분류 이름 변경',
    'category.delete' => '분류 삭제',
];

/** 대상 → 관리자 화면 주소(없으면 null). 삭제된 공지처럼 열 수 없는 대상은 링크를 걸지 않는다. */
function admin_audit_target_path(string $action, string $type, string $id): ?string {
    switch ($type) {
        case 'voc':
            return '/voc/' . rawurlencode($id);
        case 'member':
            return '/members/' . rawurlencode($id);
        case 'notice':
            return $action === 'notice.delete' ? null : '/notices/' . rawurlencode($id);
        case 'faqs':
        case 'lost':
        case 'travel':
            return $action === 'content.delete'
                ? '/content/' . rawurlencode($type)
                : '/content/' . rawurlencode($type) . '/' . rawurlencode($id);
        case 'notice-cat':
        case 'faq-cat':
        case 'lost-cat':
            return '/categories/' . substr($type, 0, -4);      // 분류 관리 화면
        default:
            return null;
    }
}

function admin_page_audit_list(array $p, ?array $staff): void {
    $action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
    if ($action !== '' && !array_key_exists($action, ADMIN_AUDIT_ACTIONS)) {
        $action = '';
    }
    $q = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 40);
    $filter = ['action' => $action, 'q' => $q, 'page' => max(1, (int) ($_GET['page'] ?? 1))];

    $where = '1=1';
    $params = [];
    if ($action !== '') {
        $where .= ' AND action=?';
        $params[] = $action;
    }
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where .= ' AND (staff_id LIKE ? OR target_id LIKE ? OR ip LIKE ?)';
        $params = array_merge($params, array_fill(0, 3, $like));
    }

    try {
        $total = (int) execute_query(
            'SELECT COUNT(*) c FROM hb_admin_audit WHERE ' . $where, $params, true, true)['c'];
        $pages = max(1, (int) ceil($total / ADMIN_AUDIT_PAGE_SIZE));
        $page = min($filter['page'], $pages);
        $filter['page'] = $page;

        $limit = (int) ADMIN_AUDIT_PAGE_SIZE;
        $offset = (int) (($page - 1) * ADMIN_AUDIT_PAGE_SIZE);
        $rows = execute_query(
            'SELECT audit_id, staff_id, action, target_type, target_id, detail, ip, created_at '
            . 'FROM hb_admin_audit WHERE ' . $where
            . " ORDER BY audit_id DESC LIMIT $limit OFFSET $offset", $params, true);
    } catch (Throwable $e) {
        error_log('[hanbit-admin] audit.list: ' . $e->getMessage());
        admin_render('audit_list', [
            'title' => '작업 기록', 'active' => 'audit', 'staff' => $staff,
            'filter' => $filter, 'items' => [], 'total' => 0, 'pages' => 1,
            'actions' => ADMIN_AUDIT_ACTIONS, 'missing' => true,
        ]);
        return;
    }

    $items = [];
    foreach ($rows as $r) {
        $detail = is_string($r['detail']) ? json_decode($r['detail'], true) : $r['detail'];
        $parts = [];
        foreach (is_array($detail) ? $detail : [] as $k => $v) {
            $parts[] = $k . '=' . (is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE));
        }
        $items[] = [
            'at' => substr((string) $r['created_at'], 0, 19),
            'staff' => $r['staff_id'],
            'action' => $r['action'],
            'label' => ADMIN_AUDIT_ACTIONS[$r['action']] ?? $r['action'],
            'type' => $r['target_type'],
            'target' => $r['target_id'],
            'path' => admin_audit_target_path($r['action'], $r['target_type'], $r['target_id']),
            'detail' => implode(', ', $parts),
            'ip' => $r['ip'],
        ];
    }

    admin_render('audit_list', [
        'title' => '작업 기록', 'active' => 'audit', 'staff' => $staff,
        'filter' => $filter, 'items' => $items, 'total' => $total, 'pages' => $pages,
        'actions' => ADMIN_AUDIT_ACTIONS, 'missing' => false,
    ]);
}
