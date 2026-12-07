<?php
// =====================================================================
// admin/lib.php — 관리자 페이지 공통 도구
//   URL 만들기, 화면 그리기, 이동, 직원 확인, CSRF, 알림, 작업 기록.
//   일반 API 의 ok()/fail()/require_staff() 는 JSON 을 내보내므로 여기서는
//   쓰지 않고, HTML 화면용 함수를 따로 둔다. 이름은 전부 admin_ 로 시작.
// =====================================================================
declare(strict_types=1);

/** 왼쪽 메뉴. 키는 각 페이지가 넘기는 'active' 값과 맞춘다. */
const ADMIN_MENU = [
    'dashboard' => ['대시보드',   '/'],
    'voc'       => ['문의 답변',   '/voc'],
    'members'   => ['회원 관리',   '/members'],
    'content'   => ['콘텐츠 관리', '/content'],
    'audit'     => ['작업 기록',   '/audit'],
];

// ---- URL --------------------------------------------------------------

function admin_set_base(string $base): void {
    $GLOBALS['__admin_base'] = $base;
}

/** 관리자 내부 경로 → 실제 URL.  admin_url('/voc') → '/admin/voc' (서브경로 배포면 '/hanbit/admin/voc') */
function admin_url(string $path = '/'): string {
    return ($GLOBALS['__admin_base'] ?? '') . '/admin/' . ltrim($path, '/');
}

/** 정적 파일 URL.  admin_asset('admin.css') → '/static/admin.css' */
function admin_asset(string $file): string {
    return ($GLOBALS['__admin_base'] ?? '') . '/static/' . ltrim($file, '/');
}

/** 일반 사이트(SPA) 주소. */
function admin_site_url(): string {
    return ($GLOBALS['__admin_base'] ?? '') . '/';
}

// ---- 출력 --------------------------------------------------------------

/**
 * HTML 이스케이프. 화면에 값을 찍을 때는 반드시 이걸 거친다.
 *   예) echo admin_e($row['title']);
 * (PHP 의 짧은 출력 태그는 Jinja 와 달리 자동 이스케이프를 하지 않는다.)
 */
function admin_e(mixed $v): string {
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * views/<view>.php 를 공통 틀(views/layout.php) 안에 넣어 출력한다.
 * $view 는 코드에 적은 고정 이름만 쓴다(사용자 입력을 넣지 말 것).
 * $vars 의 키가 화면에서 변수가 된다. 공통 키:
 *   title  브라우저 제목 / 화면 제목
 *   active 왼쪽 메뉴에서 강조할 항목(ADMIN_MENU 의 키)
 *   staff  로그인한 직원 행(hb_admin_handle 이 넘겨준 값)
 *   bare   true 면 메뉴 없는 단독 화면(로그인, 오류)
 */
function admin_render(string $view, array $vars = [], int $status = 200): void {
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');

    $vars += ['title' => '관리자', 'active' => '', 'staff' => null, 'bare' => false];
    $vars['viewFile'] = __DIR__ . '/views/' . $view . '.php';

    (static function (array $__vars): void {
        extract($__vars, EXTR_SKIP);
        require __DIR__ . '/views/layout.php';
    })($vars);
}

/** 오류 화면(메뉴 없는 단독 화면). */
function admin_error(int $status, string $message): void {
    admin_render('error', ['title' => '오류', 'bare' => true, 'status' => $status, 'message' => $message], $status);
}

/** 관리자 내부 경로로 이동. POST 처리 뒤에는 303 을 쓴다(새로고침 시 재전송 방지). */
function admin_redirect(string $path, int $status = 302): void {
    header('Location: ' . admin_url($path), true, $status);
}

/** 아직 만들지 않은 부분을 화면에 표시하는 상자. 구현이 끝나면 호출을 지운다. */
function admin_todo(array $items): void {
    echo '<div class="todo"><strong>아직 구현 전</strong><ul>';
    foreach ($items as $item) {
        echo '<li>' . admin_e($item) . '</li>';
    }
    echo '</ul></div>';
}

/**
 * DB 의 DATETIME('YYYY-MM-DD HH:MM:SS') 을 화면용 'YYYY-MM-DD HH:MM' 로.
 * (api 의 hb_iso 는 lib/domain.php 소속이라 관리자 컨텍스트에서는 쓰지 않는다.)
 */
function admin_dt(?string $v): ?string {
    if ($v === null || $v === '') {
        return null;
    }
    return substr((string) $v, 0, 16);
}

/**
 * 번호식 페이지 이동. 10쪽씩 묶어 보여 주고, 그 아래에 '현재 / 전체' 를 적는다:  « 11 12 … 20 »
 *   « »  10쪽 앞/뒤 (끝을 넘으면 첫 쪽/마지막 쪽으로). 한 쪽씩은 번호를 눌러 옮긴다.
 * $url 은 쪽 번호를 받아 그 쪽의 주소를 돌려주는 함수. 한 쪽뿐이면 아무것도 그리지 않는다.
 */
function admin_pager(int $page, int $pages, callable $url): string {
    if ($pages <= 1) {
        return '';
    }
    $page = min(max($page, 1), $pages);
    $start = intdiv($page - 1, 10) * 10 + 1;
    $end = min($start + 9, $pages);

    $step = static function (int $to, string $mark, string $label, bool $enabled) use ($url): string {
        if (!$enabled) {
            return '<span class="off" aria-hidden="true">' . $mark . '</span>';
        }
        // 마우스를 올려도 말풍선이 뜨지 않게 title 은 달지 않는다(화면 낭독기용 aria-label 만).
        return '<a href="' . admin_e($url($to)) . '" aria-label="' . admin_e($label) . '">' . $mark . '</a>';
    };

    // 번호 칸은 항상 10개를 그린다(마지막 묶음이 짧아도 빈 칸으로 채워 « » 위치가 움직이지 않는다).
    $out = '<nav class="pager" aria-label="페이지 이동"><div class="nums">';
    $out .= $step(max(1, $page - 10), '&laquo;', '10쪽 앞으로', $page > 1);
    for ($n = $start; $n < $start + 10; $n++) {
        if ($n > $end) {
            $out .= '<span class="blank" aria-hidden="true"></span>';
        } elseif ($n === $page) {
            $out .= '<span class="on" aria-current="page">' . $n . '</span>';
        } else {
            $out .= '<a href="' . admin_e($url($n)) . '">' . $n . '</a>';
        }
    }
    $out .= $step(min($pages, $page + 10), '&raquo;', '10쪽 뒤로', $page < $pages);
    // 현재 쪽 / 전체 쪽. 현재 쪽 칸은 전체 쪽 자릿수만큼 폭을 잡고 오른쪽 맞춤 → 자릿수가 늘어도 '/' 가 움직이지 않는다.
    $out .= '</div><div class="total"><span class="cur" style="width:' . strlen((string) $pages) . 'ch">'
        . $page . '</span> / ' . $pages . '</div></nav>';
    return $out;
}

// ---- 콘텐츠 번호 ---------------------------------------------------------

/**
 * 새 글에 줄 번호: 쓰이지 않는 가장 작은 번호($start 부터).
 * 지운 번호를 다시 채워서, 추가·삭제를 반복해도 번호가 글 수를 크게 넘지 않는다.
 * @param int[] $used 지금 쓰이고 있는 번호들
 */
function admin_lowest_free_no(array $used, int $start): int {
    $taken = array_flip(array_map('intval', $used));
    $n = $start;
    while (isset($taken[$n])) {
        $n++;
    }
    return $n;
}

/** 글을 지울 때 그 번호의 조회수도 지운다(같은 번호를 물려받는 새 글이 0 에서 시작하게). */
function admin_forget_views(string $viewType, string $targetId): void {
    try {
        execute_query('DELETE FROM hb_page_views WHERE view_type=? AND target_id=?', [$viewType, $targetId]);
    } catch (Throwable $e) {
        error_log('[hanbit-admin] forget views: ' . $e->getMessage());
    }
}

// ---- 회원 상태 / 권한 표시 -----------------------------------------------
// DB 값(ACTIVE, STAFF …)은 화면에 그대로 내보내지 않고 여기 표의 한글 이름으로 보여 준다.

const ADMIN_MEMBER_STATUS_LABELS = ['ACTIVE' => '이용 중', 'SUSPENDED' => '이용 정지', 'WITHDRAWN' => '탈퇴'];
const ADMIN_MEMBER_ROLE_LABELS = ['MEMBER' => '일반 회원', 'STAFF' => '직원'];

/** 상태 표시: 이용 중=초록, 이용 정지=빨강, 탈퇴=회색. */
function admin_member_status_badge(string $status): string {
    $class = ['ACTIVE' => 'done', 'SUSPENDED' => 'off'][$status] ?? '';
    return '<span class="badge ' . $class . '">' . admin_e(ADMIN_MEMBER_STATUS_LABELS[$status] ?? $status) . '</span>';
}

/** 권한 표시: 직원만 채운 색으로 눈에 띄게, 일반 회원은 글자만. */
function admin_member_role_badge(string $role): string {
    if ($role === 'STAFF') {
        return '<span class="badge staff">직원</span>';
    }
    return admin_e(ADMIN_MEMBER_ROLE_LABELS[$role] ?? $role);
}

// ---- 권한 --------------------------------------------------------------

/**
 * 세션의 회원이 지금도 ACTIVE 이고 role 이 STAFF 면 그 행을, 아니면 null.
 * 세션 값만 믿지 않고 DB 를 다시 읽는다(권한을 뺏으면 다음 요청부터 막힌다).
 */
function admin_current_staff(): ?array {
    $mid = $_SESSION['member_id'] ?? null;
    if (!is_string($mid) || $mid === '') {
        return null;
    }
    $u = execute_query(
        "SELECT member_id, name, role FROM hb_members WHERE member_id=? AND status='ACTIVE'",
        [$mid], true, true);
    if (!$u || ($u['role'] ?? '') !== 'STAFF') {
        return null;
    }
    return $u;
}

// ---- CSRF --------------------------------------------------------------

function admin_csrf_token(): string {
    if (empty($_SESSION['admin_csrf']) || !is_string($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf'];
}

/** 모든 POST 폼 안에 넣는 숨은 입력칸. 화면에서 admin_csrf_field() 를 그대로 출력한다. */
function admin_csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . admin_e(admin_csrf_token()) . '">';
}

function admin_csrf_ok(): bool {
    $sent = $_POST['_csrf'] ?? '';
    $want = $_SESSION['admin_csrf'] ?? '';
    return is_string($sent) && is_string($want) && $want !== '' && hash_equals($want, $sent);
}

// ---- 알림 --------------------------------------------------------------

/** 다음 화면에 한 번 보여줄 알림을 남긴다. */
function admin_flash(string $message): void {
    $_SESSION['admin_flash'] = $message;
}

/** 남겨둔 알림을 꺼내고 지운다(layout.php 가 호출). */
function admin_flash_take(): ?string {
    $m = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);
    return is_string($m) && $m !== '' ? $m : null;
}

// ---- 작업 기록 ---------------------------------------------------------

/**
 * 관리자가 무엇을 바꿨는지 남긴다. 값을 바꾸는 모든 POST 처리에서 호출한다.
 *   admin_audit('member.status', 'member', $id, ['to' => 'SUSPENDED']);
 * 두 곳에 남는다: 접근 로그(JSON 라인 → Splunk)의 필드, 그리고 DB 의 hb_admin_audit.
 * DB 기록은 실패해도(예: db/migrations/002_admin.sql 미적용) 본 작업을 막지 않는다.
 */
function admin_audit(string $action, string $targetType, string $targetId, array $detail = []): void {
    hb_access_note(['admin_action' => $action, 'admin_target' => $targetType . ':' . $targetId]);

    $staffId = $_SESSION['member_id'] ?? null;
    if (!is_string($staffId) || $staffId === '') {
        return;
    }
    try {
        execute_query(
            'INSERT INTO hb_admin_audit (staff_id, action, target_type, target_id, detail, ip) '
            . 'VALUES (?, ?, ?, ?, ?, ?)',
            [$staffId, mb_substr($action, 0, 40), mb_substr($targetType, 0, 20), mb_substr($targetId, 0, 40),
                $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null,
                mb_substr((string) (hb_client_ip() ?? ''), 0, 45) ?: null]);
    } catch (Throwable $e) {
        error_log('[hanbit-admin] audit: ' . $e->getMessage());
    }
}
