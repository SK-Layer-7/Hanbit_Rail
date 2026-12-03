<?php
// =====================================================================
// admin/pages/notices.php — 공지사항 작성 / 수정 / 삭제 (뼈대)
//
// 주의: 지금 일반 사이트의 공지 목록은 DB 가 아니라 hanbit_index.html 안의
// JS 배열(const NOTICE=[...])에서 나온다. 여기서 hb_notices 를 고쳐도
// 일반 사이트에는 반영되지 않는다. 반영하려면 두 가지가 더 필요하다.
//   1) api/content.php 의 GET /api/content/notices 구현 (지금은 501 응답)
//   2) SPA 가 NOTICE 배열 대신 그 API 를 불러 쓰도록 수정
// =====================================================================
declare(strict_types=1);

/** hb_notices.category 의 허용값(스키마 CHECK 와 동일). */
const ADMIN_NOTICE_CATEGORIES = ['공지', '이벤트'];

function admin_page_notice_list(array $p, ?array $staff): void {
    // TODO: SELECT notice_id, category, title, posted_on FROM hb_notices ORDER BY posted_on DESC, notice_id DESC
    $items = [];

    admin_render('notices_list', [
        'title' => '공지사항', 'active' => 'notices', 'staff' => $staff,
        'items' => $items,
    ]);
}

function admin_page_notice_new(array $p, ?array $staff): void {
    admin_render('notice_form', [
        'title' => '공지 작성', 'active' => 'notices', 'staff' => $staff,
        'notice' => null,                               // null 이면 새 글
        'categories' => ADMIN_NOTICE_CATEGORIES,
    ]);
}

function admin_page_notice_edit(array $p, ?array $staff): void {
    $id = $p['id'];

    // TODO: 숫자인지 확인 → SELECT * FROM hb_notices WHERE notice_id=? → 없으면 404.
    $notice = ['notice_id' => $id, 'category' => '공지', 'title' => '', 'body' => '', 'posted_on' => ''];

    admin_render('notice_form', [
        'title' => '공지 수정', 'active' => 'notices', 'staff' => $staff,
        'notice' => $notice,
        'categories' => ADMIN_NOTICE_CATEGORIES,
    ]);
}

function admin_page_notice_create(array $p, ?array $staff): void {
    // TODO: $_POST['category'|'title'|'body'|'posted_on'] 검증(제목 200자 이내) → INSERT hb_notices
    //       → admin_audit('notice.create', 'notice', (string) $newId);
    admin_flash('공지 등록은 아직 구현되지 않았어요.');
    admin_redirect('/notices', 303);
}

function admin_page_notice_update(array $p, ?array $staff): void {
    $id = $p['id'];

    // TODO: 검증 → UPDATE hb_notices SET ... WHERE notice_id=?
    //       → admin_audit('notice.update', 'notice', $id);
    admin_flash('공지 수정은 아직 구현되지 않았어요.');
    admin_redirect('/notices/' . rawurlencode($id), 303);
}

function admin_page_notice_delete(array $p, ?array $staff): void {
    $id = $p['id'];

    // TODO: DELETE FROM hb_notices WHERE notice_id=?
    //       → admin_audit('notice.delete', 'notice', $id);
    admin_flash('공지 삭제는 아직 구현되지 않았어요.');
    admin_redirect('/notices', 303);
}
