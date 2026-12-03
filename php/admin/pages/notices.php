<?php
// =====================================================================
// admin/pages/notices.php — 공지사항 작성 / 수정 / 삭제
//
// 주의: 지금 일반 사이트의 공지 목록은 DB 가 아니라 hanbit_index.html 안의
// JS 배열(const NOTICE=[...])에서 나온다. 여기서 hb_notices 를 고쳐도
// 일반 사이트에는 아직 반영되지 않는다(GET /api/content/notices + SPA 수정 필요).
// 관리자 화면에서의 공지 CRUD 자체는 여기서 동작한다.
//
// author_id / updated_at 컬럼은 db/migrations/002_admin_draft.sql 에서 추가되므로
// 기본 스키마에서도 돌도록 여기서는 category/title/body/posted_on 만 읽고 쓴다.
// =====================================================================
declare(strict_types=1);

/** hb_notices.category 의 허용값(스키마 CHECK 와 동일). */
const ADMIN_NOTICE_CATEGORIES = ['공지', '이벤트'];
const ADMIN_NOTICE_TITLE_MAX = 200;

function admin_page_notice_list(array $p, ?array $staff): void {
    $items = execute_query(
        'SELECT notice_id, category, title, posted_on FROM hb_notices '
        . 'ORDER BY posted_on DESC, notice_id DESC', [], true);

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
    if (!ctype_digit((string) $id)) {
        admin_error(404, '공지 번호를 확인해 주세요.');
        return;
    }
    $notice = execute_query(
        'SELECT notice_id, category, title, body, posted_on FROM hb_notices WHERE notice_id=?',
        [(int) $id], true, true);
    if (!$notice) {
        admin_error(404, '해당 공지를 찾을 수 없어요.');
        return;
    }

    admin_render('notice_form', [
        'title' => '공지 수정', 'active' => 'notices', 'staff' => $staff,
        'notice' => $notice,
        'categories' => ADMIN_NOTICE_CATEGORIES,
    ]);
}

/** 작성/수정 폼 입력을 검증해 [category, title, body, posted_on] 또는 오류문구를 돌려준다. */
function admin_notice_validate(): array {
    $category = $_POST['category'] ?? '';
    if (!is_string($category) || !in_array($category, ADMIN_NOTICE_CATEGORIES, true)) {
        return ['error' => '분류를 확인해 주세요.'];
    }
    $title = trim(is_string($_POST['title'] ?? null) ? $_POST['title'] : '');
    if ($title === '' || mb_strlen($title) > ADMIN_NOTICE_TITLE_MAX) {
        return ['error' => '제목은 1~' . ADMIN_NOTICE_TITLE_MAX . '자로 입력해 주세요.'];
    }
    $body = trim(is_string($_POST['body'] ?? null) ? $_POST['body'] : '');
    if ($body === '') {
        return ['error' => '내용을 입력해 주세요.'];
    }
    $posted = trim(is_string($_POST['posted_on'] ?? null) ? $_POST['posted_on'] : '');
    $d = DateTime::createFromFormat('Y-m-d', $posted);
    if (!$d || $d->format('Y-m-d') !== $posted) {
        return ['error' => '게시일을 YYYY-MM-DD 형식으로 입력해 주세요.'];
    }
    return ['category' => $category, 'title' => $title, 'body' => $body, 'posted_on' => $posted];
}

function admin_page_notice_create(array $p, ?array $staff): void {
    $v = admin_notice_validate();
    if (isset($v['error'])) {
        admin_flash($v['error']);
        admin_redirect('/notices/new', 303);
        return;
    }
    execute_query(
        'INSERT INTO hb_notices (category, title, body, posted_on) VALUES (?, ?, ?, ?)',
        [$v['category'], $v['title'], $v['body'], $v['posted_on']]);
    $newId = (string) hb_db()->lastInsertId();

    admin_audit('notice.create', 'notice', $newId);
    admin_flash('공지를 등록했어요.');
    admin_redirect('/notices/' . rawurlencode($newId), 303);
}

function admin_page_notice_update(array $p, ?array $staff): void {
    $id = $p['id'];
    if (!ctype_digit((string) $id)) {
        admin_error(404, '공지 번호를 확인해 주세요.');
        return;
    }
    $v = admin_notice_validate();
    if (isset($v['error'])) {
        admin_flash($v['error']);
        admin_redirect('/notices/' . rawurlencode($id), 303);
        return;
    }
    $n = execute_query(
        'UPDATE hb_notices SET category=?, title=?, body=?, posted_on=? WHERE notice_id=?',
        [$v['category'], $v['title'], $v['body'], $v['posted_on'], (int) $id]);
    if ($n === 0) {
        // 값이 그대로여도 rowCount 가 0 일 수 있어, 존재 여부를 따로 확인.
        $exists = execute_query('SELECT 1 FROM hb_notices WHERE notice_id=?', [(int) $id], true, true);
        if (!$exists) {
            admin_error(404, '해당 공지를 찾을 수 없어요.');
            return;
        }
    }

    admin_audit('notice.update', 'notice', $id);
    admin_flash('공지를 수정했어요.');
    admin_redirect('/notices/' . rawurlencode($id), 303);
}

function admin_page_notice_delete(array $p, ?array $staff): void {
    $id = $p['id'];
    if (!ctype_digit((string) $id)) {
        admin_error(404, '공지 번호를 확인해 주세요.');
        return;
    }
    $n = execute_query('DELETE FROM hb_notices WHERE notice_id=?', [(int) $id]);
    if ($n === 0) {
        admin_error(404, '해당 공지를 찾을 수 없어요.');
        return;
    }

    admin_audit('notice.delete', 'notice', $id);
    admin_flash('공지를 삭제했어요.');
    admin_redirect('/notices', 303);
}
