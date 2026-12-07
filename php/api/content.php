<?php
// =====================================================================
// api/content.php — 게시 콘텐츠 공개 조회
//
// 관리자 페이지(/admin)에서 고친 공지·FAQ·유실물·여행상품이 일반 사이트에
// 보이게 하는 통로다. 일반 사이트(SPA)는 해당 화면을 열 때마다 여기서
// 목록을 받아 그린다(화면 파일 안에 고정 목록을 두지 않는다).
//
//   GET /api/content/notices        공지 목록        (hb_notices)
//   GET /api/content/notices/{id}   공지 1건
//   GET /api/content/faqs           자주 묻는 질문   (hb_faqs)
//   GET /api/content/lost           유실물           (hb_lost_items)
//   GET /api/content/travel         여행상품         (hb_travel_packages)
//
// 순서는 최근 등록순(공지는 게시일, 유실물은 습득일이 먼저). 번호는 지운 번호를 다시 쓰므로
// 등록 순서를 뜻하지 않는다 → created_at 으로 정렬한다(db/migrations/003_content_created_at.sql).
// 로그인 없이 읽을 수 있다. 전부 고정 SQL + PDO 바인딩(의도적 취약점 없음).
// 값은 원문 그대로 내려주고, HTML 이스케이프는 화면(JS 의 esc)이 한다.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/categories.php';

function hb_notice_out(array $r): array {
    return [
        'id'       => (int) $r['notice_id'],
        'category' => $r['category'],
        'title'    => $r['title'],
        'body'     => $r['body'],
        'date'     => substr((string) $r['posted_on'], 0, 10),
    ];
}

hb_route('GET', '/content/notices', function (): void {
    $rows = execute_query(
        'SELECT notice_id, category, title, body, posted_on FROM hb_notices '
        . 'ORDER BY posted_on DESC, created_at DESC, notice_id DESC', [], true);
    // categories: 화면 위의 분류 버튼용(관리자 페이지의 분류 관리에서 바뀐다).
    ok(['items' => array_map('hb_notice_out', $rows), 'categories' => hb_category_names('notice')]);
});

hb_route('GET', '/content/notices/{id}', function (array $p): void {
    $id = (string) ($p['id'] ?? '');
    if (!ctype_digit($id) || strlen($id) > 9) {
        fail('NOT_FOUND', '게시물을 찾을 수 없어요.', null, 404);
        return;
    }
    $row = execute_query(
        'SELECT notice_id, category, title, body, posted_on FROM hb_notices WHERE notice_id=?',
        [(int) $id], true, true);
    if (!$row) {
        fail('NOT_FOUND', '게시물을 찾을 수 없어요.', null, 404);
        return;
    }
    ok(['notice' => hb_notice_out($row)]);
});

hb_route('GET', '/content/faqs', function (): void {
    $rows = execute_query(
        'SELECT faq_no, category, question, answer FROM hb_faqs ORDER BY created_at DESC, faq_no', [], true);
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'no'       => (int) $r['faq_no'],
            'category' => $r['category'],
            'question' => $r['question'],
            'answer'   => $r['answer'],
        ];
    }
    ok(['items' => $items, 'categories' => hb_category_names('faq')]);
});

hb_route('GET', '/content/lost', function (): void {
    $rows = execute_query(
        'SELECT item_id, category, description, station, found_on FROM hb_lost_items '
        . 'ORDER BY found_on DESC, created_at DESC, item_id', [], true);
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'id'          => $r['item_id'],
            'category'    => $r['category'],
            'description' => $r['description'],
            'station'     => $r['station'],
            'date'        => substr((string) $r['found_on'], 0, 10),
        ];
    }
    ok(['items' => $items, 'categories' => hb_category_names('lost')]);
});

hb_route('GET', '/content/travel', function (): void {
    $rows = execute_query(
        'SELECT pkg_no, title, place, duration, price, itinerary, has_stay '
        . 'FROM hb_travel_packages ORDER BY created_at DESC, pkg_no', [], true);
    $items = [];
    foreach ($rows as $r) {
        // itinerary 는 JSON 컬럼(문자열로 온다). 일정 한 줄씩의 배열만 내려준다.
        $itin = is_string($r['itinerary']) ? json_decode($r['itinerary'], true) : $r['itinerary'];
        $lines = [];
        foreach (is_array($itin) ? $itin : [] as $line) {
            if (is_scalar($line)) {
                $lines[] = (string) $line;
            }
        }
        $items[] = [
            'no'        => (int) $r['pkg_no'],
            'title'     => $r['title'],
            'place'     => $r['place'],
            'duration'  => $r['duration'],
            'price'     => (int) $r['price'],
            'itinerary' => $lines,
            'stay'      => (bool) $r['has_stay'],
        ];
    }
    ok(['items' => $items]);
});
