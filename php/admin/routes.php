<?php
// =====================================================================
// admin/routes.php — 관리자 페이지 URL 표
//
// [메서드, 경로, pages/<파일>.php, 실행할 함수]
//   - 경로는 '/admin' 뒤의 부분이다. '/voc' → 실제 URL 은 /admin/voc
//   - {이름} 은 경로 변수. 함수의 첫 번째 인자 $p['이름'] 으로 들어온다.
//   - 위에서부터 처음 맞는 줄이 실행된다. 고정 경로('/notices/new')를
//     변수 경로('/notices/{id}')보다 먼저 적는다.
//   - 페이지를 추가하려면 여기에 한 줄, pages/ 에 함수, views/ 에 화면.
// =====================================================================
declare(strict_types=1);

return [
    // ---- 로그인 / 로그아웃 (구현됨) ----
    ['GET',  '/login',                'auth',      'admin_page_login_form'],
    ['POST', '/login',                'auth',      'admin_page_login'],
    ['POST', '/logout',               'auth',      'admin_page_logout'],

    // ---- 대시보드 ----
    ['GET',  '/',                     'dashboard', 'admin_page_dashboard'],

    // ---- 문의 답변 (고객의 소리) ----
    ['GET',  '/voc',                  'voc',       'admin_page_voc_list'],
    ['GET',  '/voc/{no}',             'voc',       'admin_page_voc_detail'],
    ['POST', '/voc/{no}/reply',       'voc',       'admin_page_voc_reply'],

    // ---- 회원 관리 ----
    ['GET',  '/members',              'members',   'admin_page_member_list'],
    ['GET',  '/members/{id}',         'members',   'admin_page_member_detail'],
    ['POST', '/members/{id}/manage',  'members',   'admin_page_member_manage'],   // 상세 화면의 '변경 저장'(상태+권한)
    ['POST', '/members/{id}/status',  'members',   'admin_page_member_status'],
    ['POST', '/members/{id}/role',    'members',   'admin_page_member_role'],

    // ---- 공지사항 ----
    ['GET',  '/notices',              'notices',   'admin_page_notice_list'],
    ['GET',  '/notices/new',          'notices',   'admin_page_notice_new'],
    ['POST', '/notices',              'notices',   'admin_page_notice_create'],
    ['GET',  '/notices/{id}',         'notices',   'admin_page_notice_edit'],
    ['POST', '/notices/{id}',         'notices',   'admin_page_notice_update'],
    ['POST', '/notices/{id}/delete',  'notices',   'admin_page_notice_delete'],

    // ---- 콘텐츠 관리 (FAQ / 유실물 / 여행상품) ----
    ['GET',  '/content',              'content',   'admin_page_content_home'],
    ['GET',  '/content/{type}',       'content',   'admin_page_content_list'],
    ['GET',  '/content/{type}/new',   'content',   'admin_page_content_new'],
    ['GET',  '/content/{type}/{id}',  'content',   'admin_page_content_edit'],
    ['POST', '/content/{type}/{id}',  'content',   'admin_page_content_save'],
    ['POST', '/content/{type}/{id}/delete', 'content', 'admin_page_content_delete'],

    // ---- 분류 관리 (공지 분류 / FAQ 분류 / 유실물 종류. kind = notice | faq | lost) ----
    ['GET',  '/categories/{kind}',        'categories', 'admin_page_category_list'],
    ['POST', '/categories/{kind}',        'categories', 'admin_page_category_add'],
    ['POST', '/categories/{kind}/rename', 'categories', 'admin_page_category_rename'],
    ['POST', '/categories/{kind}/delete', 'categories', 'admin_page_category_delete'],

    // ---- 작업 기록 (hb_admin_audit, 읽기 전용) ----
    ['GET',  '/audit',                'audit',     'admin_page_audit_list'],
];
