<?php
// =====================================================================
// index.php — 단일 진입점(프런트 컨트롤러)
// 원본 Flask app.py 의 라우팅/정적서빙/세션/접근로그를 이식한다.
//   - 화면 주소      → lib/pages.php 표에 있는 경로(/ticket/book, /member/login …)
//                       전부 같은 화면 파일(hanbit_index.html)을 내려주고,
//                       어느 화면을 그릴지는 주소를 보고 화면 쪽 JS 가 정한다.
//   - '/static/...'  → 정적파일(css/js/img/font)
//   - '/admin...'    → 관리자 페이지(admin/bootstrap.php, 직원 전용)
//   - '/api/<분류>/...' → JSON API (auth·member·ticket·guest·customer·content·staff)
//   - 그 외          → 404
// 서브경로(/hanbit) 배포를 위해 베이스경로를 자동 감지해 화면에 알려준다(window.HB.base).
// =====================================================================
declare(strict_types=1);

$APP_DIR = __DIR__;

require_once $APP_DIR . '/config.php';
require_once $APP_DIR . '/lib/accesslog.php';
require_once $APP_DIR . '/lib/pages.php';

// 세션 시작(쿠키 보안속성은 config.php 에서 설정됨).
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

hb_access_log_init();   // 요청 타이머 + 종료 시 로그 기록 등록

// 처리되지 않은 예외가 스택트레이스를 노출하지 않도록 JSON 500 으로 변환한다.
set_exception_handler(function (Throwable $e): void {
    error_log('[hanbit] uncaught: ' . $e->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['ok' => false, 'error' => ['code' => 'SERVER_ERROR', 'message' => '서버 오류가 발생했어요.']],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
});

// ---- 베이스경로 / 요청경로 계산 ----
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$base = rtrim($scriptDir, '/');                       // 예: "/hanbit" (docroot 배포 시 "")
$reqPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
$reqPath = rawurldecode($reqPath);
if ($base !== '' && str_starts_with($reqPath, $base)) {
    $reqPath = substr($reqPath, strlen($base));
}
if ($reqPath === '') {
    $reqPath = '/';
}

// ---- JSON 응답 헬퍼 ----
function send_json(array $payload, int $status): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

// ---- 정적파일 content-type ----
function hb_content_type(string $file): string {
    static $map = [
        'html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8', 'json' => 'application/json; charset=utf-8',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
        'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'webp' => 'image/webp',
        'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf',
    ];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    return $map[$ext] ?? 'application/octet-stream';
}

// ---- SPA 서빙: 절대경로를 베이스로 치환해 서브경로 배포에서도 동작 ----
function serve_spa(string $appDir, string $base): void {
    $html = @file_get_contents($appDir . '/hanbit_index.html');
    if ($html === false) {
        send_json(['ok' => false, 'error' => ['code' => 'SERVER_ERROR', 'message' => '메인 페이지를 불러올 수 없어요.']], 500);
        return;
    }
    if ($base !== '') {
        // 정적자산 절대경로를 서브경로로 교정(원본 파일은 그대로 둔다).
        $html = str_replace('/static/', $base . '/static/', $html);
    }
    // 화면 주소 표와 베이스경로를 화면(JS)에 넘긴다. 표는 lib/pages.php 한 곳에서 관리.
    $boot = json_encode(['base' => $base, 'pages' => HB_PAGES],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    $html = str_replace('<!--HB_BOOT-->', '<script>window.HB=' . $boot . ';</script>', $html);
    http_response_code(200);
    header('Cache-Control: no-cache');
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
}

// ---- 정적파일 서빙 ----
function serve_static(string $appDir, string $reqPath): void {
    $rel = ltrim(substr($reqPath, strlen('/static/')), '/');
    // 경로 탈출 방지: 정규화 후 static 디렉터리 안인지 확인.
    $full = realpath($appDir . '/static/' . $rel);
    $root = realpath($appDir . '/static');
    if ($full === false || $root === false || !str_starts_with($full, $root) || !is_file($full)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not Found';
        return;
    }
    http_response_code(200);
    header('Content-Type: ' . hb_content_type($full));
    header('Content-Length: ' . filesize($full));
    readfile($full);
}

// ---- 라우팅 ----
$page = $reqPath === '/index.php' ? ['home', ''] : hb_page_match($reqPath);
if ($page !== null) {
    // 어떤 화면을 봤는지 접근 로그에 남긴다(page=화면 이름, target=글 번호·역 이름 등).
    hb_access_note($page[1] === '' ? ['page' => $page[0]] : ['page' => $page[0], 'target' => $page[1]]);
    serve_spa($APP_DIR, $base);
} elseif (str_starts_with($reqPath, '/static/')) {
    serve_static($APP_DIR, $reqPath);
} elseif ($reqPath === '/admin' || str_starts_with($reqPath, '/admin/')) {
    // 관리자 페이지(서버가 HTML 을 만들어 내려주는 별도 화면). 권한 확인은 admin/bootstrap.php 가 한다.
    require_once $APP_DIR . '/admin/bootstrap.php';
    hb_admin_handle($_SERVER['REQUEST_METHOD'] ?? 'GET', substr($reqPath, strlen('/admin')), $base);
} elseif (str_starts_with($reqPath, '/api/')) {
    // 실제 엔드포인트로 디스패치. api 그룹 파일이 hb_route 로 라우트를 등록한다.
    require_once $APP_DIR . '/lib/http.php';
    require_once $APP_DIR . '/api/auth.php';
    require_once $APP_DIR . '/api/search.php';
    require_once $APP_DIR . '/api/pay.php';
    require_once $APP_DIR . '/api/guest.php';
    require_once $APP_DIR . '/api/reservations.php';
    require_once $APP_DIR . '/api/cart.php';
    require_once $APP_DIR . '/api/forms.php';
    require_once $APP_DIR . '/api/staff.php';
    require_once $APP_DIR . '/api/mileage.php';
    require_once $APP_DIR . '/api/content.php';         // 공지·FAQ·유실물·여행상품 공개 조회
    $apiPath = substr($reqPath, strlen('/api'));        // 예: "/auth/login", "/member/me/password"
    // 예전 주소(/api/login 등)는 새 주소로 바꿔서 처리하고, 로그에 legacy=1 로 표시한다.
    $newPath = hb_api_legacy($apiPath);
    if ($newPath !== null) {
        hb_access_note(['legacy' => 1]);
        $apiPath = $newPath;
    }
    hb_access_note(['api' => ltrim($apiPath, '/')]);
    hb_dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $apiPath);
} else {
    // 표에 없는 주소. 화면 파일을 내려주지 않고 404 로 끝낸다(스캐너가 200 을 받지 않게).
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ko"><meta charset="utf-8"><title>페이지를 찾을 수 없어요 | 한빛철도</title>'
        . '<body style="font-family:sans-serif;text-align:center;padding:80px 20px">'
        . '<h1>404</h1><p>페이지를 찾을 수 없어요.</p>'
        . '<p><a href="' . htmlspecialchars($base . '/', ENT_QUOTES) . '">한빛철도 홈으로</a></p></body></html>';
}
