<?php
// =====================================================================
// admin/bootstrap.php — 관리자 페이지(/admin) 진입점
//
// index.php 가 '/admin' 으로 시작하는 요청을 hb_admin_handle() 로 넘긴다.
// 일반 화면(SPA + /api JSON)과 달리, 관리자 페이지는 서버가 HTML 을 만들어
// 내려주는 별도 화면이다(views/layout.php).
//
// 처리 순서:  권한 확인 → CSRF 확인(POST) → routes.php 에서 페이지 찾기 → 실행
//   - 권한과 CSRF 를 여기 한 곳에서 걸기 때문에, 페이지를 새로 추가해도
//     검사를 빠뜨릴 수 없다. 페이지 쪽에서는 따로 확인하지 않아도 된다.
//   - 이 폴더의 파일은 URL 로 직접 열리지 않는다(.htaccess 가 모든 요청을
//     index.php 로 보낸다).
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/accesslog.php';
require_once __DIR__ . '/../lib/categories.php';
require_once __DIR__ . '/lib.php';

/** 로그인 없이 열리는 경로. 이 외에는 전부 직원(STAFF) 확인을 거친다. */
const ADMIN_PUBLIC_PATHS = ['/login'];

/**
 * @param string $method 요청 메서드
 * @param string $path   '/admin' 뒤의 경로. 예) '', '/', '/voc', '/voc/V-00001'
 * @param string $base   배포 베이스경로. 예) '' 또는 '/hanbit'
 */
function hb_admin_handle(string $method, string $path, string $base): void {
    $method = strtoupper($method);
    $path = '/' . trim($path, '/');                 // '' → '/',  '/voc/' → '/voc'
    admin_set_base($base);

    // 관리자 화면은 폼 전송을 쓴다 → 접근 로그가 본문을 키=값으로 풀어 pw 를 가리게 한다.
    $GLOBALS['__hb_log_form'] = true;
    hb_access_note(['admin' => $path]);

    try {
        // 1) 권한: 세션의 회원이 지금도 ACTIVE + STAFF 인지 DB 에서 매번 확인.
        $staff = null;
        if (!in_array($path, ADMIN_PUBLIC_PATHS, true)) {
            $staff = admin_current_staff();
            if ($staff === null) {
                if (empty($_SESSION['member_id'])) {
                    admin_redirect('/login');
                } else {
                    admin_error(403, '직원 계정만 이용할 수 있어요.');
                }
                return;
            }
            hb_access_note(['staff' => $staff['member_id']]);
        }

        // 2) CSRF: 상태를 바꾸는 요청(POST)은 전부 토큰이 맞아야 한다.
        if ($method === 'POST' && !admin_csrf_ok()) {
            admin_error(400, '요청이 만료됐어요. 이전 화면에서 다시 시도해 주세요.');
            return;
        }

        // 3) 라우팅: routes.php 의 표에서 위에서부터 처음 맞는 줄을 실행.
        $routes = require __DIR__ . '/routes.php';
        $pathMatched = false;
        foreach ($routes as [$m, $pattern, $file, $fn]) {
            $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
            if (!preg_match($regex, $path, $mt)) {
                continue;
            }
            if ($m !== $method) {
                $pathMatched = true;
                continue;
            }
            $params = array_filter($mt, 'is_string', ARRAY_FILTER_USE_KEY);
            require_once __DIR__ . '/pages/' . $file . '.php';
            $fn($params, $staff);
            return;
        }

        if ($pathMatched) {
            admin_error(405, '허용되지 않은 요청 방식이에요.');
        } else {
            admin_error(404, '페이지를 찾을 수 없어요.');
        }
    } catch (Throwable $e) {
        // 스택트레이스·DB 오류를 화면에 내보내지 않는다.
        error_log('[hanbit-admin] ' . $e->getMessage());
        admin_error(500, '서버 오류가 발생했어요.');
    }
}
