<?php
// =====================================================================
// admin/pages/voc.php — 문의 답변: 고객의 소리 (뼈대)
//
// 지금은 같은 기능이 SPA 마이페이지(#staff-voc) + api/staff.php 에 있다.
// 쿼리와 검증은 api/staff.php 에 이미 다 있으므로 그대로 옮겨오면 된다.
//   목록   → api/staff.php 의 GET  /staff/voc
//   상세   → api/staff.php 의 GET  /staff/voc/{no}
//   답변   → api/staff.php 의 POST /staff/voc/{no}/reply
// 옮긴 뒤에는 SPA 의 staff-voc 화면과 api/staff.php 를 지운다(README 참고).
// =====================================================================
declare(strict_types=1);

function admin_page_voc_list(array $p, ?array $staff): void {
    // 화면의 검색 폼이 보내는 값(GET).
    $filter = [
        'status' => is_string($_GET['status'] ?? null) ? $_GET['status'] : 'wait',   // wait | done | all
        'kind'   => is_string($_GET['kind'] ?? null) ? $_GET['kind'] : '',           // 칭찬 | 불편 | 건의 | 문의
        'q'      => is_string($_GET['q'] ?? null) ? $_GET['q'] : '',
        'page'   => max(1, (int) ($_GET['page'] ?? 1)),
    ];

    // TODO: $filter 검증 + hb_form_submissions 조회 (20건씩, 상태별 건수 포함).
    $items = [];
    $counts = ['wait' => null, 'done' => null, 'all' => null];

    admin_render('voc_list', [
        'title' => '문의 답변', 'active' => 'voc', 'staff' => $staff,
        'filter' => $filter, 'items' => $items, 'counts' => $counts,
    ]);
}

function admin_page_voc_detail(array $p, ?array $staff): void {
    $no = strtoupper($p['no']);

    // TODO: 접수번호 형식(V-00000) 확인 → 1건 조회 → 없으면 admin_error(404, ...).
    $voc = null;

    admin_render('voc_detail', [
        'title' => '문의 ' . $no, 'active' => 'voc', 'staff' => $staff,
        'no' => $no, 'voc' => $voc,
    ]);
}

function admin_page_voc_reply(array $p, ?array $staff): void {
    $no = strtoupper($p['no']);

    // TODO: $_POST['reply'] 검증(1~2000자) → UPDATE hb_form_submissions
    //       (reply, replied_at, replied_by=$staff['member_id'], status='답변 완료')
    //       → admin_audit('voc.reply', 'voc', $no);
    admin_flash('답변 등록은 아직 구현되지 않았어요.');
    admin_redirect('/voc/' . rawurlencode($no), 303);
}
