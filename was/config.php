<?php
// =====================================================================
// config.php — 공통 설정 (DB 접속정보는 .env 에서 읽는다)
//
// 접속정보(host/port/dbname/user/password)를 코드에 하드코딩하지 않는다.
// 같은 디렉터리의 .env 파일(KEY=VALUE)에서 읽으며, .env 는 .gitignore 로
// 커밋에서 제외된다(비밀번호 평문 금지). 템플릿은 .env.sample 참고.
//   - 로컬:  HB_DB_HOST=127.0.0.1
//   - 서버:  HB_DB_HOST=10.0.20.10   ← .env 값만 바꾸면 전환
// 이미 OS 환경변수로 설정돼 있으면 그 값을 우선한다(.env 는 덮어쓰지 않음).
// =====================================================================
declare(strict_types=1);

date_default_timezone_set('Asia/Seoul');   // TIMESTAMPTZ→DATETIME 타임존 소실 대응(KST 규율)
mb_internal_encoding('UTF-8');

/** .env(KEY=VALUE) 를 읽어 환경변수로 올린다. 이미 설정된 키는 건드리지 않는다. */
function hb_load_env(string $path): void {
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $eq = strpos($line, '=');
        if ($eq === false) {
            continue;
        }
        $key = trim(substr($line, 0, $eq));
        $val = trim(substr($line, $eq + 1));
        // 양쪽을 감싼 따옴표 제거
        if (strlen($val) >= 2 && ($val[0] === '"' || $val[0] === "'") && $val[strlen($val) - 1] === $val[0]) {
            $val = substr($val, 1, -1);
        }
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
        }
    }
}

hb_load_env(__DIR__ . '/.env');

/** HB_<NAME> → <NAME> → 기본값 순으로 환경변수를 읽는다. */
function hb_env(string $name, ?string $default = null): ?string {
    foreach (['HB_' . $name, $name] as $key) {
        $v = getenv($key);
        if ($v !== false && $v !== '') {
            return $v;
        }
    }
    return $default;
}

// ---- DB 접속 (전부 .env 에서) ----
// host/port/dbname/user 는 로컬 기본값을 fallback 으로만 둔다(.env 가 우선).
// password 는 기본값이 없다 — 반드시 .env(HB_DB_PASSWORD)로 주입해야 한다.
define('HB_DB_HOST', hb_env('DB_HOST', '127.0.0.1'));
define('HB_DB_PORT', (int) hb_env('DB_PORT', '3306'));
define('HB_DB_NAME', hb_env('DB_NAME', 'hanbit'));
define('HB_DB_USER', hb_env('DB_USER', 'hanbit_app'));
define('HB_DB_PASSWORD', hb_env('DB_PASSWORD', ''));   // 평문 기본값 없음 → .env 필수
define('HB_DB_CHARSET', 'utf8mb4');

// 로그인/비회원조회 raw 질의의 실행 시간 상한(ms).
define('HB_LOGIN_TIMEOUT_MS', (int) hb_env('LOGIN_TIMEOUT_MS', '3000'));

// 접근 로그(JSON 라인 → Splunk). 기본은 프로젝트 logs/ 아래.
define('HB_ACCESS_LOG', hb_env('ACCESS_LOG', __DIR__ . '/logs/access.log'));

// 세션 쿠키 기본 보안 속성.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
}
