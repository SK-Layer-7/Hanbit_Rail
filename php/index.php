<?php
// =====================================================================
// index.php — 단일 진입점(프런트 컨트롤러)
// 원본 Flask app.py 의 라우팅/정적서빙/세션/접근로그를 이식한다.
//   - '/'            → SPA(hanbit_index.html) 서빙
//   - '/static/...'  → 정적파일(css/js/img/font)
//   - '/admin...'    → 관리자 페이지(admin/bootstrap.php, 직원 전용)
//   - '/api/...'     → (4단계) 라우팅만 뚫고 501 stub
//   - 그 외          → 404
// 서브경로(/hanbit) 배포를 위해 베이스경로를 자동 감지하고, SPA 의 절대경로
// ('/static/', fetch('/api/')) 를 서빙 시점에 베이스로 치환한다(원본 무수정).
// =====================================================================
declare(strict_types=1);

$APP_DIR = __DIR__;

require_once $APP_DIR . '/config.php';
require_once $APP_DIR . '/lib/accesslog.php';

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
        // 정적자산 절대경로와 API 호출 베이스를 서브경로로 교정(원본 파일은 그대로 둔다).
        $html = str_replace('/static/', $base . '/static/', $html);
        $html = str_replace("fetch('/api/'", "fetch('" . $base . "/api/'", $html);
    }
    http_response_code(200);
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
if ($reqPath === '/' || $reqPath === '/index.php') {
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
    require_once $APP_DIR . '/api/content.php';         // 공지·FAQ 공개 조회(뼈대, 501)
    $apiPath = substr($reqPath, strlen('/api'));        // 예: "/login", "/me/password"
    hb_access_note(['api' => ltrim($apiPath, '/')]);
    hb_dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $apiPath);
} else {
    send_json(['ok' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => '페이지를 찾을 수 없어요.']], 404);
}
