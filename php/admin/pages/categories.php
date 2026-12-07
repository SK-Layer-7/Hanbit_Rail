<?php
// =====================================================================
// admin/pages/categories.php — 분류 관리 (공지 분류 / FAQ 분류 / 유실물 종류)
//
// 글 목록 화면의 '분류 관리' 버튼으로 들어온다. 그 종류의 분류를 추가·이름 변경·삭제한다.
//   - 이름을 바꾸면 그 분류를 쓰던 글도 함께 바뀐다(한 트랜잭션).
//   - 글이 쓰고 있는 분류는 지울 수 없다(글이 분류 없이 남지 않게).
//   - 이름은 1~10자, 같은 종류 안에서 겹칠 수 없다.
// 분류 이름은 한글이라 주소가 아니라 폼 값(POST)으로 받는다. 전부 ? 바인딩.
// 테이블·컬럼 이름은 ADMIN_CATEGORY_KINDS 에 적힌 고정값만 쓴다.
// =====================================================================
declare(strict_types=1);

/** URL 의 {kind} → 어느 글의 분류인지. 표에 없는 값은 404. */
const ADMIN_CATEGORY_KINDS = [
    'notice' => ['label' => '공지사항',       'noun' => '분류', 'table' => 'hb_notices',    'list' => '/notices'],
    'faq'    => ['label' => '자주 묻는 질문', 'noun' => '분류', 'table' => 'hb_faqs',       'list' => '/content/faqs'],
    'lost'   => ['label' => '유실물',         'noun' => '종류', 'table' => 'hb_lost_items', 'list' => '/content/lost'],
];

/** 입력한 이름을 다듬고 확인한다. 문제가 있으면 [null, 오류문구]. */
function admin_category_clean(mixed $raw, string $noun): array {
    $name = trim(is_string($raw) ? preg_replace('/\s+/u', ' ', $raw) : '');
    if ($name === '') {
        return [null, $noun . ' 이름을 입력해 주세요.'];
    }
    if (mb_strlen($name) > HB_CATEGORY_NAME_MAX) {
        return [null, $noun . ' 이름은 ' . HB_CATEGORY_NAME_MAX . '자까지 쓸 수 있어요.'];
    }
    return [$name, null];
}

function admin_page_category_list(array $p, ?array $staff): void {
    $kind = $p['kind'];
    if (!array_key_exists($kind, ADMIN_CATEGORY_KINDS)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $meta = ADMIN_CATEGORY_KINDS[$kind];

    $missing = false;
    $items = [];
    try {
        // 분류마다 그 분류를 쓰는 글 수를 함께 센다.
        $items = execute_query(
            'SELECT c.name, (SELECT COUNT(*) FROM ' . $meta['table'] . ' t WHERE t.category = c.name) AS used '
            . 'FROM hb_categories c WHERE c.kind=? ORDER BY c.sort_order, c.created_at, c.name', [$kind], true);
    } catch (Throwable $e) {
        error_log('[hanbit-admin] category.list: ' . $e->getMessage());
        $missing = true;
    }

    admin_render('categories', [
        'title' => $meta['label'], 'active' => 'content', 'staff' => $staff,
        'kind' => $kind, 'meta' => $meta, 'items' => $items, 'missing' => $missing,
        'max' => HB_CATEGORY_NAME_MAX,
    ]);
}

function admin_page_category_add(array $p, ?array $staff): void {
    $kind = $p['kind'];
    if (!array_key_exists($kind, ADMIN_CATEGORY_KINDS)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $meta = ADMIN_CATEGORY_KINDS[$kind];
    $back = '/categories/' . $kind;

    [$name, $err] = admin_category_clean($_POST['name'] ?? null, $meta['noun']);
    if ($err !== null) {
        admin_flash($err);
        admin_redirect($back, 303);
        return;
    }
    $dup = execute_query('SELECT 1 FROM hb_categories WHERE kind=? AND name=?', [$kind, $name], true, true);
    if ($dup) {
        admin_flash("'" . $name . "'은(는) 이미 있어요.");
        admin_redirect($back, 303);
        return;
    }
    // 새 분류는 맨 뒤에 놓는다.
    $next = (int) execute_query(
        'SELECT COALESCE(MAX(sort_order), 0) + 1 n FROM hb_categories WHERE kind=?', [$kind], true, true)['n'];
    execute_query('INSERT INTO hb_categories (kind, name, sort_order) VALUES (?, ?, ?)', [$kind, $name, $next]);

    admin_audit('category.add', $kind . '-cat', $name);
    admin_flash("'" . $name . "'을(를) 추가했어요.");
    admin_redirect($back, 303);
}

function admin_page_category_rename(array $p, ?array $staff): void {
    $kind = $p['kind'];
    if (!array_key_exists($kind, ADMIN_CATEGORY_KINDS)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $meta = ADMIN_CATEGORY_KINDS[$kind];
    $back = '/categories/' . $kind;

    $old = is_string($_POST['old'] ?? null) ? $_POST['old'] : '';
    [$name, $err] = admin_category_clean($_POST['name'] ?? null, $meta['noun']);
    if ($err !== null) {
        admin_flash($err);
        admin_redirect($back, 303);
        return;
    }
    if ($name === $old) {
        admin_flash('바뀐 내용이 없어요.');
        admin_redirect($back, 303);
        return;
    }
    $exists = execute_query('SELECT 1 FROM hb_categories WHERE kind=? AND name=?', [$kind, $old], true, true);
    if (!$exists) {
        admin_error(404, '해당 ' . $meta['noun'] . '을(를) 찾을 수 없어요.');
        return;
    }
    $dup = execute_query('SELECT 1 FROM hb_categories WHERE kind=? AND name=?', [$kind, $name], true, true);
    if ($dup) {
        admin_flash("'" . $name . "'은(는) 이미 있어요.");
        admin_redirect($back, 303);
        return;
    }

    // 분류 이름과, 그 분류를 쓰던 글을 한꺼번에 바꾼다.
    $pdo = hb_db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE hb_categories SET name=? WHERE kind=? AND name=?')->execute([$name, $kind, $old]);
        $pdo->prepare('UPDATE ' . $meta['table'] . ' SET category=? WHERE category=?')->execute([$name, $old]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('[hanbit-admin] category.rename: ' . $e->getMessage());
        admin_flash('이름을 바꾸지 못했어요. 잠시 뒤에 다시 시도해 주세요.');
        admin_redirect($back, 303);
        return;
    }

    admin_audit('category.rename', $kind . '-cat', $name, ['from' => $old]);
    admin_flash("'" . $old . "'을(를) '" . $name . "'(으)로 바꿨어요.");
    admin_redirect($back, 303);
}

function admin_page_category_delete(array $p, ?array $staff): void {
    $kind = $p['kind'];
    if (!array_key_exists($kind, ADMIN_CATEGORY_KINDS)) {
        admin_error(404, '페이지를 찾을 수 없어요.');
        return;
    }
    $meta = ADMIN_CATEGORY_KINDS[$kind];
    $back = '/categories/' . $kind;
    $name = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';

    $used = (int) execute_query(
        'SELECT COUNT(*) c FROM ' . $meta['table'] . ' WHERE category=?', [$name], true, true)['c'];
    if ($used > 0) {
        admin_flash("'" . $name . "'은(는) 글 " . $used . '건이 쓰고 있어서 지울 수 없어요.');
        admin_redirect($back, 303);
        return;
    }
    $left = (int) execute_query('SELECT COUNT(*) c FROM hb_categories WHERE kind=?', [$kind], true, true)['c'];
    if ($left <= 1) {
        admin_flash($meta['noun'] . '은(는) 하나 이상 있어야 해요.');
        admin_redirect($back, 303);
        return;
    }
    $n = execute_query('DELETE FROM hb_categories WHERE kind=? AND name=?', [$kind, $name]);
    if ($n === 0) {
        admin_error(404, '해당 ' . $meta['noun'] . '을(를) 찾을 수 없어요.');
        return;
    }

    admin_audit('category.delete', $kind . '-cat', $name);
    admin_flash("'" . $name . "'을(를) 삭제했어요.");
    admin_redirect($back, 303);
}
