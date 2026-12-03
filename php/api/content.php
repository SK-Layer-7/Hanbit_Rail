<?php
// =====================================================================
// api/content.php — 게시 콘텐츠 공개 조회 (뼈대, 전부 501)
//
// 관리자 페이지(/admin)에서 공지·FAQ 를 고치면 일반 사이트에 보이게 하려고
// 만든 자리다. 지금 일반 사이트(SPA)는 hanbit_index.html 안의 JS 배열을
// 쓰고 이 API 를 부르지 않는다. 그래서 아래를 구현하기 전까지 동작 변화는 없다.
//
//   GET /api/content/notices        공지 목록   (hb_notices)
//   GET /api/content/notices/{id}   공지 1건
//   GET /api/content/faqs           자주 묻는 질문 (hb_faqs)
//
// 구현 순서: 1) 아래 세 곳을 SELECT 로 채운다(로그인 불필요, PDO 바인딩).
//            2) SPA 가 NOTICE / FAQ 배열 대신 이 API 를 부르게 바꾼다.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';

hb_route('GET', '/content/notices', function (): void {
    // TODO: SELECT notice_id, category, title, posted_on FROM hb_notices ORDER BY posted_on DESC, notice_id DESC
    fail('NOT_IMPLEMENTED', '아직 준비 중이에요.', null, 501);
});

hb_route('GET', '/content/notices/{id}', function (array $p): void {
    // TODO: $p['id'] 가 숫자인지 확인 → SELECT ... WHERE notice_id=? → 없으면 404
    fail('NOT_IMPLEMENTED', '아직 준비 중이에요.', null, 501);
});

hb_route('GET', '/content/faqs', function (): void {
    // TODO: SELECT faq_no, category, question, answer FROM hb_faqs ORDER BY faq_no
    fail('NOT_IMPLEMENTED', '아직 준비 중이에요.', null, 501);
});
