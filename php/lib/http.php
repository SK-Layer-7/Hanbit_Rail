<?php
// =====================================================================
// lib/http.php — API 공통 헬퍼 + 간이 라우터 (원본 app.py 헬퍼 이식)
//   ok()/fail(), 입력 검증 정규식/함수, 세션·권한 헬퍼, 라우팅.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/accesslog.php';

// ---- 입력 검증 정규식 (app.py 와 동일) ----
const RE_ID    = '/^[a-z0-9]{4,16}$/';
const RE_PHONE = '/^01[016789]\d{7,8}$/';
const RE_EMAIL = '/^[^\s@]+@[^\s@]+\.[^\s@]+$/';
const RE_PW4   = '/^\d{4}$/';
const RE_SEAT  = '/^[0-9]{1,2}[A-D]$/';
const RE_RID   = '/^HB\d{10}$/';

const HB_LIVE = ['결제대기', '발권완료'];

// ---- 응답 헬퍼 ----
function ok(mixed $data = null, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'data' => $data ?? new stdClass()],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function fail(string $code, string $message, ?string $field = null, int $status = 400): void {
    hb_access_note(['err' => $code]);                 // 오류코드는 접근 로그에 합쳐진다
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    $err = ['code' => $code, 'message' => $message];
    if ($field !== null) {
        $err['field'] = $field;
    }
    echo json_encode(['ok' => false, 'error' => $err],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

// ---- 요청 본문 ----
function body(): array {
    static $cached = null;
    if ($cached === null) {
        $j = json_decode(hb_raw_body(), true);
        $cached = is_array($j) ? $j : [];
    }
    return $cached;
}

// ---- 소소한 유틸 (app.py 와 동일) ----
function digits(?string $s): string {
    return preg_replace('/\D/', '', $s ?? '');
}

function strong_pw(string $pw): bool {
    return strlen($pw) >= 8 && preg_match('/[A-Za-z]/', $pw) && preg_match('/\d/', $pw);
}

function pw_ok(?string $storedHash, ?string $pw): bool {
    return werkzeug_check_password_hash($storedHash, $pw ?? '');
}

/** JS Math.round(n/100)*100 (0.5 올림). trains.php 의 hb_r100 과 동일 정의. */
function r100(float $n): int {
    return (int) floor($n / 100.0 + 0.5) * 100;
}

function today(): string {
    return (new DateTimeImmutable('now'))->format('Y-m-d');
}

// ---- 세션 / 권한 ----
function current_member(): ?string {
    return $_SESSION['member_id'] ?? null;
}

function guest_rids(): array {
    return $_SESSION['guest_rids'] ?? [];
}

/**
 * 로그인 필요. 통과하면 회원 행(배열)을 반환, 실패하면 401 응답을 보내고 null 반환.
 * 세션 값이 아니라 DB(status='ACTIVE') 값을 다시 읽어 확인한다.
 */
function require_member(): ?array {
    $mid = current_member();
    if (!$mid) {
        fail('LOGIN_REQUIRED', '로그인이 필요한 서비스예요', null, 401);
        return null;
    }
    $u = execute_query("SELECT * FROM hb_members WHERE member_id=? AND status='ACTIVE'",
        [$mid], true, true);
    if (!$u) {
        $_SESSION = [];
        fail('LOGIN_REQUIRED', '로그인이 필요한 서비스예요', null, 401);
        return null;
    }
    return $u;
}

/** 직원 전용. DB 의 role 이 STAFF 일 때만 통과. */
function require_staff(): ?array {
    $u = require_member();
    if ($u === null) {
        return null;
    }
    if (($u['role'] ?? '') !== 'STAFF') {
        fail('FORBIDDEN', '직원만 이용할 수 있어요.', null, 403);
        return null;
    }
    return $u;
}

/** 마이페이지 마일리지 계산 (app.py mileage_of). */
function mileage_of(string $mid, int $donated): array {
    $row = execute_query(
        "SELECT COALESCE(SUM(total_amount),0) s FROM hb_reservations "
        . "WHERE member_id=? AND status='발권완료'", [$mid], true, true);
    $earned = (int) floor((int) $row['s'] * 0.05);
    return ['earned' => $earned, 'used' => $donated, 'bal' => max(0, $earned - $donated)];
}

// ---- 간이 라우터 ----
$GLOBALS['HB_ROUTES'] = [];

/** 라우트 등록. pattern 의 {name} 은 경로변수(슬래시 제외)로 캡처된다. */
function hb_route(string $method, string $pattern, callable $handler): void {
    $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
    $GLOBALS['HB_ROUTES'][] = [strtoupper($method), $regex, $handler];
}

/** /api 이후 경로($apiPath, 예 "/login","/me/password")로 디스패치. */
function hb_dispatch(string $method, string $apiPath): void {
    $method = strtoupper($method);
    $pathMatched = false;
    foreach ($GLOBALS['HB_ROUTES'] as [$m, $regex, $handler]) {
        if (preg_match($regex, $apiPath, $mt)) {
            if ($m !== $method) {
                $pathMatched = true;
                continue;
            }
            $params = [];
            foreach ($mt as $k => $v) {
                if (is_string($k)) {
                    $params[$k] = rawurldecode($v);
                }
            }
            $handler($params);
            return;
        }
    }
    if ($pathMatched) {
        fail('METHOD_NOT_ALLOWED', '허용되지 않은 메서드예요.', null, 405);
    } else {
        fail('NOT_FOUND', '페이지를 찾을 수 없어요.', null, 404);
    }
}
