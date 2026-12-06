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

function admin_page_content_list(array $p, ?array $staff): void {
    $type = $p['type'];
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $meta = ADMIN_CONTENT_TYPES[$type];

    switch ($type) {
        case 'faqs':
            $items = execute_query(
                'SELECT faq_no, category, question, answer FROM hb_faqs ORDER BY faq_no', [], true);
            $extra = ['cats' => ADMIN_FAQ_CATS];
            break;
        case 'lost':
            $items = execute_query(
                'SELECT item_id, category, description, station, found_on FROM hb_lost_items '
                . 'ORDER BY found_on DESC, item_id', [], true);
            $stations = execute_query(
                'SELECT station_name FROM hb_stations ORDER BY sort_order', [], true);
            $extra = ['cats' => ADMIN_LOST_CATS,
                'stations' => array_column($stations, 'station_name')];
            break;
        case 'travel':
            $rows = execute_query(
                'SELECT pkg_no, title, place, duration, price, itinerary, has_stay '
                . 'FROM hb_travel_packages ORDER BY pkg_no', [], true);
            foreach ($rows as &$r) {
                // itinerary(JSON) 은 폼에서 보기 좋게 문자열로 편다.
                $r['itinerary'] = is_string($r['itinerary'])
                    ? $r['itinerary'] : json_encode($r['itinerary'], JSON_UNESCAPED_UNICODE);
            }
            unset($r);
            $items = $rows;
            $extra = [];
            break;
        default:
            $items = [];
            $extra = [];
    }

    admin_render('content_list', [
        'title' => $meta['label'], 'active' => 'content', 'staff' => $staff,
        'type' => $type, 'meta' => $meta, 'items' => $items, 'extra' => $extra,
    ]);
}

/** 추가 화면(목록 오른쪽 위의 추가 버튼). 저장은 POST /content/{type}/new → admin_page_content_save. */
function admin_page_content_new(array $p, ?array $staff): void {
    $type = $p['type'];
    if (!array_key_exists($type, ADMIN_CONTENT_TYPES)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $extra = [];
    if ($type === 'faqs') {
        $extra = ['cats' => ADMIN_FAQ_CATS];
    } elseif ($type === 'lost') {
        $stations = execute_query('SELECT station_name FROM hb_stations ORDER BY sort_order', [], true);
        $extra = ['cats' => ADMIN_LOST_CATS, 'stations' => array_column($stations, 'station_name')];
    }
    admin_render('content_new', [
        'title' => ADMIN_CONTENT_TYPES[$type]['label'], 'active' => 'content', 'staff' => $staff,
        'type' => $type, 'meta' => ADMIN_CONTENT_TYPES[$type], 'extra' => $extra,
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

    try {
        switch ($type) {
            case 'faqs':
                admin_content_save_faq($id, $isNew);
                break;
            case 'lost':
                admin_content_save_lost($id, $isNew);
                break;
            case 'travel':
                admin_content_save_travel($id, $isNew);
                break;
        }
    } catch (Throwable $e) {
        // CHECK/FK/형식 위반 등은 500 대신 안내로.
        error_log('[hanbit-admin] content.save: ' . $e->getMessage());
        admin_flash('저장하지 못했어요. 입력값(분류·역 이름·형식)을 확인해 주세요.');
        admin_redirect('/content/' . rawurlencode($type), 303);
        return;
    }

    admin_audit('content.save', $type, (string) $id);
    admin_flash($isNew ? '추가했어요.' : '저장했어요.');
    admin_redirect('/content/' . rawurlencode($type), 303);
}

// ---- 종류별 저장 -------------------------------------------------------

function admin_content_save_faq(string $id, bool $isNew): void {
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
        execute_query('INSERT INTO hb_faqs (category, question, answer) VALUES (?, ?, ?)',
            [$category, $question, $answer]);
    } else {
        if (!ctype_digit($id)) {
            throw new RuntimeException('faq id');
        }
        execute_query('UPDATE hb_faqs SET category=?, question=?, answer=? WHERE faq_no=?',
            [$category, $question, $answer, (int) $id]);
    }
}

function admin_content_save_lost(string $id, bool $isNew): void {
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
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9-]{1,10}$/', $itemId)) {
            throw new RuntimeException('lost item_id');
        }
        execute_query(
            'INSERT INTO hb_lost_items (item_id, category, description, station, found_on) '
            . 'VALUES (?, ?, ?, ?, ?)', [$itemId, $category, $description, $station, $found]);
    } else {
        execute_query(
            'UPDATE hb_lost_items SET category=?, description=?, station=?, found_on=? WHERE item_id=?',
            [$category, $description, $station, $found, $id]);
    }
}

function admin_content_save_travel(string $id, bool $isNew): void {
    $title = trim((string) ($_POST['title'] ?? ''));
    $place = trim((string) ($_POST['place'] ?? ''));
    $duration = trim((string) ($_POST['duration'] ?? ''));
    $priceRaw = $_POST['price'] ?? '';
    $itinRaw = trim((string) ($_POST['itinerary'] ?? ''));
    $hasStay = isset($_POST['has_stay']) ? 1 : 0;

    if ($title === '' || mb_strlen($title) > 100 || $place === '' || mb_strlen($place) > 50
        || $duration === '' || mb_strlen($duration) > 20) {
        throw new RuntimeException('travel fields');
    }
    if (!ctype_digit((string) $priceRaw)) {
        throw new RuntimeException('travel price');
    }
    $price = (int) $priceRaw;
    // itinerary 는 유효한 JSON 이어야 한다.
    $decoded = json_decode($itinRaw, true);
    if ($itinRaw === '' || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('travel itinerary');
    }
    $itin = json_encode($decoded, JSON_UNESCAPED_UNICODE);

    if ($isNew) {
        $pkgNo = $_POST['pkg_no'] ?? '';
        if (!ctype_digit((string) $pkgNo)) {
            throw new RuntimeException('travel pkg_no');
        }
        execute_query(
            'INSERT INTO hb_travel_packages (pkg_no, title, place, duration, price, itinerary, has_stay) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?)',
            [(int) $pkgNo, $title, $place, $duration, $price, $itin, $hasStay]);
    } else {
        if (!ctype_digit($id)) {
            throw new RuntimeException('travel id');
        }
        execute_query(
            'UPDATE hb_travel_packages SET title=?, place=?, duration=?, price=?, itinerary=?, has_stay=? '
            . 'WHERE pkg_no=?', [$title, $place, $duration, $price, $itin, $hasStay, (int) $id]);
    }
}
