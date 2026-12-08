<?php
// =====================================================================
// admin/pages/voc.php — 문의 답변: 고객의 소리
//
// 예전에는 SPA 마이페이지(#staff-voc) + api/staff.php 에 같은 기능이 있었고,
// 쿼리와 검증을 거기서 옮겨왔다. 그쪽은 제거되어 지금은 여기가 유일한 직원 화면이다.
//   목록   → admin_page_voc_list
//   상세   → admin_page_voc_detail
//   답변   → admin_page_voc_reply
// DB 는 MariaDB. JSON 은 JSON_EXTRACT, 대기건수는 SUM(reply IS NULL).
// 권한(STAFF)·CSRF 는 bootstrap.php 가 이미 확인하므로 여기서는 하지 않는다.
// =====================================================================
declare(strict_types=1);

const ADMIN_VOC_PAGE_SIZE = 10;
const ADMIN_VOC_KINDS = ['칭찬', '불편', '건의', '문의'];
const ADMIN_VOC_STATUS_SQL = ['wait' => ' AND reply IS NULL', 'done' => ' AND reply IS NOT NULL', 'all' => ''];
const ADMIN_RE_VOC_NO = '/^V-[0-9]{5}$/';
const ADMIN_VOC_REPLY_MAX = 2000;

/** data 컬럼(JSON 문자열)을 배열로. */
function admin_voc_data($raw): array {
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    return is_array($raw) ? $raw : [];
}

function admin_page_voc_list(array $p, ?array $staff): void {
    // 화면의 검색 폼이 보내는 값(GET).
    $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'wait';
    if (!array_key_exists($status, ADMIN_VOC_STATUS_SQL)) {
        $status = 'wait';
    }
    $kind = trim(is_string($_GET['kind'] ?? null) ? $_GET['kind'] : '');
    if ($kind !== '' && !in_array($kind, ADMIN_VOC_KINDS, true)) {
        $kind = '';
    }
    $q = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 50);

    $filter = ['status' => $status, 'kind' => $kind, 'q' => $q,
        'page' => max(1, (int) ($_GET['page'] ?? 1))];

    // WHERE 조립 — 전부 ? 바인딩.
    $where = "form_id='voc'";
    $params = [];
    if ($kind !== '') {
        $where .= " AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.kind'))=?";
        $params[] = $kind;
    }
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where .= " AND (submission_no LIKE ? OR summary LIKE ? "
            . "OR JSON_UNQUOTE(JSON_EXTRACT(data,'$.body')) LIKE ? "
            . "OR JSON_UNQUOTE(JSON_EXTRACT(data,'$.name')) LIKE ? OR member_id LIKE ?)";
        $params = array_merge($params, array_fill(0, 5, $like));
    }

    // 상태별 건수(대기/완료/전체).
    $cnt = execute_query(
        'SELECT COUNT(*) a, COALESCE(SUM(reply IS NULL),0) w FROM hb_form_submissions WHERE ' . $where,
        $params, true, true);
    $counts = ['all' => (int) $cnt['a'], 'wait' => (int) $cnt['w'],
        'done' => (int) $cnt['a'] - (int) $cnt['w']];

    $total = $counts[$status];
    $pages = max(1, (int) ceil($total / ADMIN_VOC_PAGE_SIZE));
    $page = min(max($filter['page'], 1), $pages);
    $filter['page'] = $page;

    // LIMIT/OFFSET 은 서버가 통제하는 정수라 인라인(클램프된 값이라 주입 위험 없음).
    $limit = (int) ADMIN_VOC_PAGE_SIZE;
    $offset = (int) (($page - 1) * ADMIN_VOC_PAGE_SIZE);
    $rows = execute_query(
        'SELECT submission_no, summary, data, member_id, status, created_at, replied_at, replied_by, '
        . '(reply IS NOT NULL) AS answered '
        . 'FROM hb_form_submissions WHERE ' . $where . ADMIN_VOC_STATUS_SQL[$status]
        . " ORDER BY created_at DESC, submission_no LIMIT $limit OFFSET $offset",
        $params, true);

    $items = [];
    foreach ($rows as $r) {
        $dd = admin_voc_data($r['data']);
        $items[] = [
            'no' => $r['submission_no'], 'kind' => $dd['kind'] ?? null,
            'title' => ($dd['title'] ?? null) ?: $r['summary'], 'name' => $dd['name'] ?? null,
            'member' => $r['member_id'], 'status' => $r['status'],
            'at' => admin_dt($r['created_at']),
            'answered' => (bool) $r['answered'],
            'repliedAt' => admin_dt($r['replied_at']), 'repliedBy' => $r['replied_by'],
        ];
    }

    admin_render('voc_list', [
        'title' => '문의 답변', 'active' => 'voc', 'staff' => $staff,
        'filter' => $filter, 'items' => $items, 'counts' => $counts, 'pages' => $pages,
        'total' => $total,
    ]);
}

function admin_page_voc_detail(array $p, ?array $staff): void {
    $no = strtoupper($p['no']);
    if (!preg_match(ADMIN_RE_VOC_NO, $no)) {
        admin_error(404, '접수번호 형식을 확인해 주세요.');
        return;
    }

    $r = execute_query(
        'SELECT submission_no, summary, data, member_id, status, created_at, reply, replied_at, replied_by '
        . "FROM hb_form_submissions WHERE submission_no=? AND form_id='voc'", [$no], true, true);
    if (!$r) {
        admin_error(404, '해당 접수번호를 찾을 수 없어요.');
        return;
    }

    $dd = admin_voc_data($r['data']);
    $voc = [
        'kind' => $dd['kind'] ?? null,
        'title' => ($dd['title'] ?? null) ?: $r['summary'],
        'name' => $dd['name'] ?? null,
        'email' => $dd['email'] ?? null,
        'phone' => $dd['phone'] ?? null,
        'body' => $dd['body'] ?? '',
        'file' => $dd['file'] ?? null,
        'fileSaved' => $dd['file_saved'] ?? null,
        'member' => $r['member_id'],
        'status' => $r['status'],
        'at' => admin_dt($r['created_at']),
        'reply' => $r['reply'],
        'repliedAt' => admin_dt($r['replied_at']),
        'repliedBy' => $r['replied_by'],
    ];

    // 이 건 말고 답변을 기다리는 문의: 건수와, 바로 넘어갈 가장 오래된 한 건.
    $waitCount = (int) execute_query(
        "SELECT COUNT(*) c FROM hb_form_submissions WHERE form_id='voc' AND reply IS NULL AND submission_no<>?",
        [$no], true, true)['c'];
    $next = execute_query(
        "SELECT submission_no FROM hb_form_submissions WHERE form_id='voc' AND reply IS NULL AND submission_no<>? "
        . 'ORDER BY created_at, submission_no LIMIT 1', [$no], true, true);

    admin_render('voc_detail', [
        'title' => '문의 ' . $no, 'active' => 'voc', 'staff' => $staff,
        'no' => $no, 'voc' => $voc,
        'waitCount' => $waitCount, 'nextNo' => $next ? $next['submission_no'] : null,
        'replyMax' => ADMIN_VOC_REPLY_MAX,
    ]);
}

function admin_page_voc_reply(array $p, ?array $staff): void {
    $no = strtoupper($p['no']);
    if (!preg_match(ADMIN_RE_VOC_NO, $no)) {
        admin_error(404, '접수번호 형식을 확인해 주세요.');
        return;
    }

    $reply = $_POST['reply'] ?? null;
    if (!is_string($reply) || trim($reply) === '') {
        admin_flash('답변 내용을 입력해 주세요.');
        admin_redirect('/voc/' . rawurlencode($no), 303);
        return;
    }
    $reply = trim($reply);
    if (mb_strlen($reply) > ADMIN_VOC_REPLY_MAX) {
        admin_flash('답변은 ' . ADMIN_VOC_REPLY_MAX . '자까지 쓸 수 있어요.');
        admin_redirect('/voc/' . rawurlencode($no), 303);
        return;
    }

    // MariaDB 10.11 은 UPDATE..RETURNING 미지원 → UPDATE 후 조회로 확인.
    $n = execute_query(
        "UPDATE hb_form_submissions SET reply=?, replied_at=now(), replied_by=?, status='답변 완료' "
        . "WHERE submission_no=? AND form_id='voc'", [$reply, $staff['member_id'], $no]);
    if ($n === 0) {
        admin_error(404, '해당 접수번호를 찾을 수 없어요.');
        return;
    }

    admin_audit('voc.reply', 'voc', $no);
    admin_flash('답변을 등록했어요.');
    admin_redirect('/voc/' . rawurlencode($no), 303);
}
