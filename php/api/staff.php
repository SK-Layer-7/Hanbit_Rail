<?php
// =====================================================================
// api/staff.php — 직원 전용: 고객의 소리(voc) 관리 (원본 app.py 이식)
//   GET  /api/staff/voc            목록(status/kind/q/page)
//   GET  /api/staff/voc/{no}       상세
//   POST /api/staff/voc/{no}/reply 답변
//   require_staff 로 DB 의 role='STAFF' 확인. 전부 PDO 바인딩.
//   [PostgreSQL→MariaDB] ILIKE→LIKE, data->>'key'→data->>'$.key',
//                        (reply IS NULL)::int→SUM(reply IS NULL),
//                        UPDATE..RETURNING→UPDATE 후 SELECT.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

const VOC_PAGE_SIZE = 20;
const VOC_KINDS = ['칭찬', '불편', '건의', '문의'];
const VOC_STATUS_SQL = ['wait' => ' AND reply IS NULL', 'done' => ' AND reply IS NOT NULL', 'all' => ''];
const RE_VOC_NO = '/^V-[0-9]{5}$/';
const VOC_REPLY_MAX = 2000;

/** data 컬럼(JSON 문자열)을 배열로. */
function voc_data($raw): array {
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    return is_array($raw) ? $raw : [];
}

hb_route('GET', '/staff/voc', function (): void {
    $u = require_staff();
    if ($u === null) {
        return;
    }
    $status = $_GET['status'] ?? 'wait';
    if (!array_key_exists($status, VOC_STATUS_SQL)) {
        fail('VALIDATION_ERROR', '상태 값을 확인해 주세요.', 'status');
        return;
    }
    $where = "form_id='voc'";
    $params = [];
    $kind = trim((string) ($_GET['kind'] ?? ''));
    if ($kind !== '') {
        if (!in_array($kind, VOC_KINDS, true)) {
            fail('VALIDATION_ERROR', '유형 값을 확인해 주세요.', 'kind');
            return;
        }
        $where .= " AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.kind'))=?";
        $params[] = $kind;
    }
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 50);
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where .= " AND (submission_no LIKE ? OR summary LIKE ? "
            . "OR JSON_UNQUOTE(JSON_EXTRACT(data,'$.body')) LIKE ? "
            . "OR JSON_UNQUOTE(JSON_EXTRACT(data,'$.name')) LIKE ? OR member_id LIKE ?)";
        $params = array_merge($params, array_fill(0, 5, $like));
    }
    $cnt = execute_query(
        'SELECT COUNT(*) a, COALESCE(SUM(reply IS NULL),0) w FROM hb_form_submissions WHERE ' . $where,
        $params, true, true);
    $counts = ['all' => (int) $cnt['a'], 'wait' => (int) $cnt['w'], 'done' => (int) $cnt['a'] - (int) $cnt['w']];
    $total = $counts[$status];
    $pages = max(1, (int) ceil($total / VOC_PAGE_SIZE));
    $page = (int) ($_GET['page'] ?? 1);
    if ($page < 1) {
        $page = 1;
    }
    $page = min(max($page, 1), $pages);
    // LIMIT/OFFSET 은 서버가 통제하는 정수라 인라인(PDO emulate=off 에서 ? 바인딩이 문자열로
    // 전달돼 MySQL 이 거부하는 문제 회피). 값은 상수/클램프된 정수뿐이라 주입 위험 없음.
    $limit = (int) VOC_PAGE_SIZE;
    $offset = (int) (($page - 1) * VOC_PAGE_SIZE);
    $rows = execute_query(
        'SELECT submission_no, summary, data, member_id, status, created_at, replied_at '
        . 'FROM hb_form_submissions WHERE ' . $where . VOC_STATUS_SQL[$status]
        . " ORDER BY created_at DESC, submission_no LIMIT $limit OFFSET $offset",
        $params, true);
    $items = [];
    foreach ($rows as $r) {
        $dd = voc_data($r['data']);
        $items[] = [
            'no' => $r['submission_no'], 'kind' => $dd['kind'] ?? null,
            'title' => ($dd['title'] ?? null) ?: $r['summary'], 'name' => $dd['name'] ?? null,
            'member' => $r['member_id'], 'status' => $r['status'],
            'at' => hb_iso($r['created_at']), 'repliedAt' => hb_iso($r['replied_at']),
        ];
    }
    hb_access_note(['staff' => $u['member_id']]);
    ok(['items' => $items, 'counts' => $counts, 'total' => $total,
        'page' => $page, 'pages' => $pages, 'size' => VOC_PAGE_SIZE]);
});

hb_route('GET', '/staff/voc/{no}', function (array $p): void {
    $u = require_staff();
    if ($u === null) {
        return;
    }
    $no = strtoupper($p['no']);
    if (!preg_match(RE_VOC_NO, $no)) {
        fail('VALIDATION_ERROR', '접수번호 형식을 확인해 주세요.', 'no');
        return;
    }
    $r = execute_query(
        'SELECT submission_no, summary, data, member_id, status, created_at, reply, replied_at, replied_by '
        . "FROM hb_form_submissions WHERE submission_no=? AND form_id='voc'", [$no], true, true);
    if (!$r) {
        fail('NOT_FOUND', '해당 접수번호를 찾을 수 없어요.', null, 404);
        return;
    }
    hb_access_note(['staff' => $u['member_id'], 'voc' => $no]);
    ok(['no' => $r['submission_no'], 'summary' => $r['summary'], 'data' => voc_data($r['data']),
        'member' => $r['member_id'], 'status' => $r['status'], 'at' => hb_iso($r['created_at']),
        'reply' => $r['reply'], 'repliedAt' => hb_iso($r['replied_at']), 'repliedBy' => $r['replied_by']]);
});

hb_route('POST', '/staff/voc/{no}/reply', function (array $p): void {
    $u = require_staff();
    if ($u === null) {
        return;
    }
    $no = strtoupper($p['no']);
    if (!preg_match(RE_VOC_NO, $no)) {
        fail('VALIDATION_ERROR', '접수번호 형식을 확인해 주세요.', 'no');
        return;
    }
    $reply = body()['reply'] ?? null;
    if (!is_string($reply) || trim($reply) === '') {
        fail('VALIDATION_ERROR', '답변 내용을 입력해 주세요.', 'reply');
        return;
    }
    $reply = trim($reply);
    if (mb_strlen($reply) > VOC_REPLY_MAX) {
        fail('VALIDATION_ERROR', '답변은 ' . VOC_REPLY_MAX . '자까지 쓸 수 있어요.', 'reply');
        return;
    }
    // MariaDB 10.11 은 UPDATE..RETURNING 미지원 → UPDATE 후 SELECT 로 결과를 읽는다.
    execute_query(
        "UPDATE hb_form_submissions SET reply=?, replied_at=now(), replied_by=?, status='답변 완료' "
        . "WHERE submission_no=? AND form_id='voc'", [$reply, $u['member_id'], $no]);
    $r = execute_query(
        'SELECT submission_no, status, reply, replied_at, replied_by '
        . "FROM hb_form_submissions WHERE submission_no=? AND form_id='voc'", [$no], true, true);
    if (!$r) {
        fail('NOT_FOUND', '해당 접수번호를 찾을 수 없어요.', null, 404);
        return;
    }
    hb_access_note(['staff' => $u['member_id'], 'voc_reply' => $no]);
    ok(['no' => $r['submission_no'], 'status' => $r['status'], 'reply' => $r['reply'],
        'repliedAt' => hb_iso($r['replied_at']), 'repliedBy' => $r['replied_by']]);
});
