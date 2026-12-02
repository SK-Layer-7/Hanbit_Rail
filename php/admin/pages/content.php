<?php
// =====================================================================
// admin/pages/content.php — 페이지 내용 수정 (뼈대)
//
// 일반 사이트의 '자주 묻는 질문 / 유실물 / 여행상품' 화면에 나오는 내용.
// DB 에 테이블은 있지만, 공지와 마찬가지로 지금 일반 사이트는
// hanbit_index.html 안의 JS 배열(FAQ / LOSTT / PKG)을 쓴다.
// 여기서 고친 내용이 보이려면 공개 조회 API + SPA 수정이 함께 필요하다.
// =====================================================================
declare(strict_types=1);

/** URL 의 {type} 으로 올 수 있는 값. 표에 없는 값은 404. 테이블 이름은 여기 적힌 것만 쓴다. */
const ADMIN_CONTENT_TYPES = [
    'faqs'   => ['label' => '자주 묻는 질문', 'table' => 'hb_faqs',            'key' => 'faq_no'],
    'lost'   => ['label' => '유실물',         'table' => 'hb_lost_items',      'key' => 'item_id'],
    'travel' => ['label' => '여행상품',       'table' => 'hb_travel_packages', 'key' => 'pkg_no'],
];

function admin_page_content_home(array $p, ?array $staff): void {
    admin_render('content_home', [
        'title' => '페이지 내용', 'active' => 'content', 'staff' => $staff,
        'types' => ADMIN_CONTENT_TYPES,
    ]);
}

function admin_page_content_list(array $p, ?array $staff): void {
    $type = $p['type'];
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }

    // TODO: ADMIN_CONTENT_TYPES[$type]['table'] 조회. 종류마다 컬럼이 다르므로
    //       화면(views/content_list.php)도 종류별로 나눠 그린다.
    $items = [];

    admin_render('content_list', [
        'title' => ADMIN_CONTENT_TYPES[$type]['label'], 'active' => 'content', 'staff' => $staff,
        'type' => $type, 'meta' => ADMIN_CONTENT_TYPES[$type], 'items' => $items,
    ]);
}

function admin_page_content_save(array $p, ?array $staff): void {
    $type = $p['type'];
    $id = $p['id'];                       // 'new' 면 추가, 그 외에는 해당 행 수정
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }

    // TODO: 종류별 입력 검증 → INSERT 또는 UPDATE
    //       → admin_audit('content.save', $type, $id);
    admin_flash('내용 저장은 아직 구현되지 않았어요.');
    admin_redirect('/content/' . rawurlencode($type), 303);
}
