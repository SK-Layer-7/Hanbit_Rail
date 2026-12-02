<?php
// =====================================================================
// config.sample.php — 공통 설정 샘플
//   이 파일을 config.php 로 복사한 뒤 접속정보(특히 HB_DB_PASSWORD)를 채우세요.
//     cp config.sample.php config.php
//   config.php 는 .gitignore 로 커밋에서 제외됩니다(비밀번호 평문 포함 금지).
//
// HB_* 환경변수를 우선하고, 없으면 접두사 없는 키, 그것도 없으면 기본값.
// 격리 실습망(로컬 XAMPP) 기준 기본값.
// =====================================================================
declare(strict_types=1);

// TIMESTAMPTZ -> DATETIME 로 바뀌며 타임존이 사라지므로, 앱·DB 모두 한국시로 규율한다.
date_default_timezone_set('Asia/Seoul');

mb_internal_encoding('UTF-8');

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

// ---- DB 접속 ----
define('HB_DB_HOST', hb_env('DB_HOST', '127.0.0.1'));
define('HB_DB_PORT', (int) hb_env('DB_PORT', '3306'));
define('HB_DB_NAME', hb_env('DB_NAME', 'hanbit'));
define('HB_DB_USER', hb_env('DB_USER', 'hanbit_app'));
// ⚠️ 00_setup.sql 에서 설정한 hanbit_app 비밀번호와 반드시 일치시킬 것.
define('HB_DB_PASSWORD', hb_env('DB_PASSWORD', 'CHANGE_ME'));
define('HB_DB_CHARSET', 'utf8mb4');

// 로그인/비회원조회 전용 질의의 실행 시간 상한(ms). 시간지연 주입으로
// 연결을 오래 붙잡지 못하게 한다.
define('HB_LOGIN_TIMEOUT_MS', (int) hb_env('LOGIN_TIMEOUT_MS', '3000'));

// 접근 로그(JSON 라인 → Splunk). 기본은 프로젝트 logs/ 아래.
define('HB_ACCESS_LOG', hb_env('ACCESS_LOG', __DIR__ . '/logs/access.log'));

// 세션 쿠키 기본 보안 속성.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
}
