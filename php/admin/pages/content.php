<?php
// =====================================================================
// admin/pages/content.php — 콘텐츠 관리 (FAQ / 유실물 / 여행상품)
//
// 일반 사이트의 '자주 묻는 질문 / 유실물 / 여행상품' 화면 내용.
// 일반 사이트는 이 표들을 GET /api/content/faqs|lost|travel (api/content.php)로
// 읽어 그리므로, 여기서 고친 내용은 일반 사이트에서 화면을 다시 열면 바로 보인다.
//
// 종류마다 컬럼이 다르므로 저장 로직을 종류별로 명시해 둔다(일반화하지 않음).
// 모든 값은 ? 바인딩. 종류/표/키 이름은 ADMIN_CONTENT_TYPES 에 적힌 것만 쓴다.
// =====================================================================
declare(strict_types=1);

/** URL 의 {type} 으로 올 수 있는 값. 표에 없는 값은 404. 테이블 이름은 여기 적힌 것만 쓴다. */
const ADMIN_CONTENT_TYPES = [
    'faqs'   => ['label' => '자주 묻는 질문', 'table' => 'hb_faqs',            'key' => 'faq_no'],
    'lost'   => ['label' => '유실물',         'table' => 'hb_lost_items',      'key' => 'item_id'],
    'travel' => ['label' => '여행상품',       'table' => 'hb_travel_packages', 'key' => 'pkg_no'],
];

/** 스키마 CHECK 와 동일한 분류 목록. */
const ADMIN_FAQ_CATS  = ['승차권', '반환', '회원', '결제', '기타'];
const ADMIN_LOST_CATS = ['지갑', '휴대폰', '가방', '우산', '의류', '전자기기', '도서', '기타'];

function admin_page_content_home(array $p, ?array $staff): void {
    // 일반 사이트에 나가는 내용 네 가지. 공지사항은 화면이 따로 있고(pages/notices.php), 나머지는 이 파일.
    $count = static fn(string $table): int => (int) execute_query(
        'SELECT COUNT(*) c FROM ' . $table, [], true, true)['c'];   // $table 은 아래에 적은 고정 이름만
    $kinds = [['label' => '공지사항', 'path' => '/notices', 'count' => $count('hb_notices')]];
    foreach (ADMIN_CONTENT_TYPES as $key => $meta) {
        $kinds[] = ['label' => $meta['label'], 'path' => '/content/' . $key, 'count' => $count($meta['table'])];
    }
    admin_render('content_home', [
        'title' => '콘텐츠 관리', 'active' => 'content', 'staff' => $staff,
        'kinds' => $kinds,
    ]);
}

const ADMIN_CONTENT_PAGE_SIZE = 10;

/** 입력 화면에 필요한 선택지(분류, 역 이름). */
function admin_content_extra(string $type): array {
    if ($type === 'faqs') {
        return ['cats' => ADMIN_FAQ_CATS];
    }
    if ($type === 'lost') {
        $stations = execute_query('SELECT station_name FROM hb_stations ORDER BY sort_order', [], true);
        return ['cats' => ADMIN_LOST_CATS, 'stations' => array_column($stations, 'station_name')];
    }
    return [];
}

/** URL 의 {id} 가 그 종류의 키 형식에 맞는지. */
function admin_content_id_ok(string $type, string $id): bool {
    return $type === 'lost' ? (bool) preg_match('/^[A-Za-z0-9-]{1,10}$/', $id) : ctype_digit($id);
}

/** 목록: 한 쪽에 10건씩 표로 보여 준다. 제목을 누르면 수정 화면으로 간다. */
function admin_page_content_list(array $p, ?array $staff): void {
    $type = $p['type'];
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $meta = ADMIN_CONTENT_TYPES[$type];

    $total = (int) execute_query('SELECT COUNT(*) c FROM ' . $meta['table'], [], true, true)['c'];
    $pages = max(1, (int) ceil($total / ADMIN_CONTENT_PAGE_SIZE));
    $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
    $limit = (int) ADMIN_CONTENT_PAGE_SIZE;
    $offset = (int) (($page - 1) * ADMIN_CONTENT_PAGE_SIZE);

    switch ($type) {
        case 'faqs':
            $items = execute_query(
                "SELECT faq_no, category, question FROM hb_faqs ORDER BY created_at DESC, faq_no LIMIT $limit OFFSET $offset",
                [], true);
            break;
        case 'lost':
            $items = execute_query(
                'SELECT item_id, category, description, station, found_on FROM hb_lost_items '
                . "ORDER BY found_on DESC, created_at DESC, item_id LIMIT $limit OFFSET $offset", [], true);
            break;
        default:
            $items = execute_query(
                'SELECT pkg_no, title, place, duration, price, has_stay FROM hb_travel_packages '
                . "ORDER BY created_at DESC, pkg_no LIMIT $limit OFFSET $offset", [], true);
    }

    admin_render('content_list', [
        'title' => $meta['label'], 'active' => 'content', 'staff' => $staff,
        'type' => $type, 'meta' => $meta, 'items' => $items,
        'total' => $total, 'page' => $page, 'pages' => $pages,
    ]);
}

/** 추가 화면(목록 오른쪽 위의 + 버튼). 저장은 POST /content/{type}/new → admin_page_content_save. */
function admin_page_content_new(array $p, ?array $staff): void {
    $type = $p['type'];
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    admin_render('content_form', [
        'title' => ADMIN_CONTENT_TYPES[$type]['label'], 'active' => 'content', 'staff' => $staff,
        'type' => $type, 'meta' => ADMIN_CONTENT_TYPES[$type], 'row' => null,
        'extra' => admin_content_extra($type),
    ]);
}

/** 수정 화면(목록에서 제목을 눌렀을 때). */
function admin_page_content_edit(array $p, ?array $staff): void {
    $type = $p['type'];
    $id = $p['id'];
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES) || !admin_content_id_ok($type, $id)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $meta = ADMIN_CONTENT_TYPES[$type];
    switch ($type) {
        case 'faqs':
            $row = execute_query(
                'SELECT faq_no, category, question, answer FROM hb_faqs WHERE faq_no=?', [(int) $id], true, true);
            break;
        case 'lost':
            $row = execute_query(
                'SELECT item_id, category, description, station, found_on FROM hb_lost_items WHERE item_id=?',
                [$id], true, true);
            break;
        default:
            $row = execute_query(
                'SELECT pkg_no, title, place, duration, price, itinerary, has_stay '
                . 'FROM hb_travel_packages WHERE pkg_no=?', [(int) $id], true, true);
            if ($row) {
                // 일정은 DB 에 JSON 배열로 있다. 화면에서는 한 줄에 하나씩 고친다.
                $itin = is_string($row['itinerary']) ? json_decode($row['itinerary'], true) : $row['itinerary'];
                $lines = [];
                foreach (is_array($itin) ? $itin : [] as $line) {
                    if (is_scalar($line)) {
                        $lines[] = (string) $line;
                    }
                }
                $row['itinerary'] = implode("\n", $lines);
            }
    }
    if (!$row) {
        admin_error(404, '해당 항목을 찾을 수 없어요.');
        return;
    }
    admin_render('content_form', [
        'title' => $meta['label'], 'active' => 'content', 'staff' => $staff,
        'type' => $type, 'meta' => $meta, 'row' => $row,
        'extra' => admin_content_extra($type),
    ]);
}

function admin_page_content_save(array $p, ?array $staff): void {
    $type = $p['type'];
    $id = $p['id'];                       // 'new' 면 추가, 그 외에는 해당 행 수정
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $isNew = ($id === 'new');
    if (!$isNew && !admin_content_id_ok($type, $id)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }

    try {
        switch ($type) {
            case 'faqs':
                $savedId = admin_content_save_faq($id, $isNew);
                break;
            case 'lost':
                $savedId = admin_content_save_lost($id, $isNew);
                break;
            default:
                $savedId = admin_content_save_travel($id, $isNew);
        }
    } catch (Throwable $e) {
        // CHECK/FK/형식 위반 등은 500 대신 안내로. 입력하던 화면으로 돌려보낸다.
        error_log('[hanbit-admin] content.save: ' . $e->getMessage());
        admin_flash('저장하지 못했어요. 입력값을 확인해 주세요.');
        admin_redirect('/content/' . rawurlencode($type) . '/' . rawurlencode($id), 303);
        return;
    }

    admin_audit('content.save', $type, $savedId);
    admin_flash($isNew ? '추가했어요.' : '저장했어요.');
    admin_redirect('/content/' . rawurlencode($type), 303);
}

function admin_page_content_delete(array $p, ?array $staff): void {
    $type = $p['type'];
    $id = $p['id'];
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES) || !admin_content_id_ok($type, $id)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $meta = ADMIN_CONTENT_TYPES[$type];
    // 표·키 이름은 ADMIN_CONTENT_TYPES 에 적힌 고정값, 값은 ? 바인딩.
    $n = execute_query(
        'DELETE FROM ' . $meta['table'] . ' WHERE ' . $meta['key'] . '=?',
        [$type === 'lost' ? $id : (int) $id]);
    if ($n === 0) {
        admin_error(404, '해당 항목을 찾을 수 없어요.');
        return;
    }
    admin_forget_views(['faqs' => 'faq', 'lost' => 'lost', 'travel' => 'travel'][$type], $id);
    admin_audit('content.delete', $type, $id);
    admin_flash('삭제했어요.');
    admin_redirect('/content/' . rawurlencode($type), 303);
}

// ---- 종류별 저장 -------------------------------------------------------

/** @return string 저장된 질문 번호 */
function admin_content_save_faq(string $id, bool $isNew): string {
    $category = $_POST['category'] ?? '';
    if (!in_array($category, ADMIN_FAQ_CATS, true)) {
        throw new RuntimeException('faq category');
    }
    $question = trim((string) ($_POST['question'] ?? ''));
    $answer = trim((string) ($_POST['answer'] ?? ''));
    if ($question === '' || mb_strlen($question) > 300 || $answer === '') {
        throw new RuntimeException('faq fields');
    }
    if ($isNew) {
        $no = admin_lowest_free_no(array_column(
            execute_query('SELECT faq_no FROM hb_faqs', [], true), 'faq_no'), 1);
        execute_query('INSERT INTO hb_faqs (faq_no, category, question, answer) VALUES (?, ?, ?, ?)',
            [$no, $category, $question, $answer]);
        return (string) $no;
    }
    execute_query('UPDATE hb_faqs SET category=?, question=?, answer=? WHERE faq_no=?',
        [$category, $question, $answer, (int) $id]);
    return $id;
}

/** @return string 저장된 관리번호 */
function admin_content_save_lost(string $id, bool $isNew): string {
    $category = $_POST['category'] ?? '';
    if (!in_array($category, ADMIN_LOST_CATS, true)) {
        throw new RuntimeException('lost category');
    }
    $description = trim((string) ($_POST['description'] ?? ''));
    $station = trim((string) ($_POST['station'] ?? ''));
    $found = trim((string) ($_POST['found_on'] ?? ''));
    $d = DateTime::createFromFormat('Y-m-d', $found);
    if ($description === '' || mb_strlen($description) > 100 || $station === ''
        || !$d || $d->format('Y-m-d') !== $found) {
        throw new RuntimeException('lost fields');
    }
    if ($isNew) {
        // 관리번호는 'L' + 숫자(2600 부터). 비어 있는 가장 작은 번호를 쓴다.
        $used = array_column(execute_query(
            "SELECT CAST(SUBSTRING(item_id, 2) AS UNSIGNED) n FROM hb_lost_items WHERE item_id REGEXP '^L[0-9]+$'",
            [], true), 'n');
        $itemId = 'L' . admin_lowest_free_no($used, 2600);
        execute_query(
            'INSERT INTO hb_lost_items (item_id, category, description, station, found_on) '
            . 'VALUES (?, ?, ?, ?, ?)', [$itemId, $category, $description, $station, $found]);
        return $itemId;
    }
    execute_query(
        'UPDATE hb_lost_items SET category=?, description=?, station=?, found_on=? WHERE item_id=?',
        [$category, $description, $station, $found, $id]);
    return $id;
}

/** @return string 저장된 상품 번호 */
function admin_content_save_travel(string $id, bool $isNew): string {
    $title = trim((string) ($_POST['title'] ?? ''));
    $place = trim((string) ($_POST['place'] ?? ''));
    $duration = trim((string) ($_POST['duration'] ?? ''));
    $priceRaw = $_POST['price'] ?? '';
    $hasStay = isset($_POST['has_stay']) ? 1 : 0;

    if ($title === '' || mb_strlen($title) > 100 || $place === '' || mb_strlen($place) > 50
        || $duration === '' || mb_strlen($duration) > 20) {
        throw new RuntimeException('travel fields');
    }
    if (!ctype_digit((string) $priceRaw)) {
        throw new RuntimeException('travel price');
    }
    $price = (int) $priceRaw;
    // 일정: 화면에서는 한 줄에 하나씩 적고, DB 에는 JSON 배열로 넣는다.
    $lines = [];
    foreach (preg_split('/\R/u', (string) ($_POST['itinerary'] ?? '')) as $line) {
        $line = trim($line);
        if ($line !== '') {
            $lines[] = mb_substr($line, 0, 100);
        }
    }
    if (!$lines || count($lines) > 20) {
        throw new RuntimeException('travel itinerary');
    }
    $itin = json_encode($lines, JSON_UNESCAPED_UNICODE);

    if ($isNew) {
        // 상품 번호는 비어 있는 가장 작은 번호를 쓴다(0 부터).
        $next = admin_lowest_free_no(array_column(
            execute_query('SELECT pkg_no FROM hb_travel_packages', [], true), 'pkg_no'), 0);
        execute_query(
            'INSERT INTO hb_travel_packages (pkg_no, title, place, duration, price, itinerary, has_stay) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$next, $title, $place, $duration, $price, $itin, $hasStay]);
        return (string) $next;
    }
    execute_query(
        'UPDATE hb_travel_packages SET title=?, place=?, duration=?, price=?, itinerary=?, has_stay=? '
        . 'WHERE pkg_no=?', [$title, $place, $duration, $price, $itin, $hasStay, (int) $id]);
    return $id;
}
