<?php
// =====================================================================
// lib/accesslog.php — 접근 로그 (JSON 라인 → Splunk)
// 원본 app.py 의 @app.before_request / @app.after_request 를 이식.
// 요청 1건을 JSON 한 줄로 적재. 비밀번호성 필드는 반드시 마스킹한다.
// =====================================================================
declare(strict_types=1);

// 비밀번호성 필드(중첩 포함)는 로그에 남기지 않는다(원본 MASK_KEYS 와 동일).
// '_csrf' 는 관리자 페이지 폼의 CSRF 토큰(로그에 남으면 그 세션의 요청을 위조할 수 있다).
const HB_MASK_KEYS = ['pw', 'pw2', 'op', 'np', 'np2', 'gw', 'gw2', '_csrf', 'key', 'checkoutKey'];

// 로그에 남기는 쿼리 문자열(주소의 ? 뒤)의 최대 바이트 수. 전체 요청 줄은 WEB 감사 로그에 있다.
const HB_QUERY_LOG_MAX = 2048;

/** 원본 요청 본문을 1회만 읽어 캐시(엔드포인트와 로거가 공유). */
function hb_raw_body(): string {
    static $raw = null;
    if ($raw === null) {
        $raw = file_get_contents('php://input');
        if ($raw === false) {
            $raw = '';
        }
    }
    return $raw;
}

/** .htaccess가 연결에서 설정한 주소만 신뢰한다. 헤더나 클라이언트 주소는 사용하지 않는다. */
function hb_from_web(): bool {
    $proxy = hb_env('REQUEST_ID_PROXY_IP');
    return $proxy !== null && $proxy !== '' && $proxy === ($_SERVER['HB_CONN_PEER'] ?? null);
}

function hb_web_request_id(): ?string {
    $id = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';
    return hb_from_web() && is_string($id) && preg_match('/\A[A-Za-z0-9@._~-]{1,124}\z/', $id)
        ? $id : null;
}

/** mod_remoteip가 처리한 주소를 우선하고 기존 단일 프록시 설정도 지원한다. */
function hb_client_ip(): ?string {
    $client = $_SERVER['REMOTE_ADDR'] ?? null;
    if (hb_from_web() && $client === $_SERVER['HB_CONN_PEER']) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        $last = trim(end($parts));
        if (filter_var($last, FILTER_VALIDATE_IP) !== false) {
            return $last;
        }
    }
    return $client;
}

/** 비밀번호성 키를 재귀적으로 ***  로 가린다. */
function hb_mask_body(mixed $obj): mixed {
    if (is_array($obj)) {
        $out = [];
        foreach ($obj as $k => $v) {
            $out[$k] = (is_string($k) && in_array($k, HB_MASK_KEYS, true)) ? '***' : hb_mask_body($v);
        }
        return $out;
    }
    return $obj;
}

/**
 * 쿼리 문자열에서 비밀번호성 키의 값만 *** 로 가린다. 나머지는 받은 그대로 둔다
 * (공격 문자열을 풀거나 바꾸지 않는다). 키는 PHP 가 $_GET 을 만들 때와 같게
 * parse_str 로 읽고, 가릴지는 본문과 같은 규칙(hb_mask_body)으로 정한다.
 */
function hb_mask_query(string $query): string {
    $parts = explode('&', $query);
    foreach ($parts as $i => $part) {
        $eq = strpos($part, '=');
        if ($eq === false) {
            continue;                                            // 값이 없으면 가릴 것도 없다
        }
        $one = [];
        @parse_str($part, $one);
        if ($one !== hb_mask_body($one)) {
            $parts[$i] = substr($part, 0, $eq) . '=***';
        }
    }
    return implode('&', $parts);
}

/** 요청 시작 시각을 기록하고, 종료 시 로그가 한 번 쓰이도록 등록. */
function hb_access_log_init(): void {
    static $inited = false;
    if ($inited) {
        return;
    }
    $inited = true;
    $GLOBALS['__hb_t0'] = microtime(true);
    // 추가 필드(login/pay/err 등)를 엔드포인트가 넣을 수 있게 초기화.
    if (!isset($GLOBALS['__hb_log_extra'])) {
        $GLOBALS['__hb_log_extra'] = [];
    }
    register_shutdown_function(static function (): void {
        hb_access_write(http_response_code() ?: 200);
    });
}

/** 엔드포인트가 추가 로그 필드를 넘긴다(원본 access_note). */
function hb_access_note(array $fields): void {
    if (!isset($GLOBALS['__hb_log_extra'])) {
        $GLOBALS['__hb_log_extra'] = [];
    }
    $GLOBALS['__hb_log_extra'] = array_merge($GLOBALS['__hb_log_extra'], $fields);
}

/** 요청 1건을 JSON 한 줄로 적재(중복 방지). */
function hb_access_write(int $status): void {
    static $logged = false;
    if ($logged) {
        return;
    }
    $logged = true;

    try {
        $t0 = $GLOBALS['__hb_t0'] ?? microtime(true);
        $now = DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', microtime(true)));
        if ($now !== false) {
            $now = $now->setTimezone(new DateTimeZone(date_default_timezone_get()));
            $ts = $now->format('Y-m-d\TH:i:s.uP');
        } else {
            $ts = date('c');
        }

        // path 는 경로만, query 는 ? 뒤를 받은 그대로(비밀번호성 값만 가려서) 남긴다.
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $qpos = strpos($uri, '?');
        $parsed = parse_url($uri, PHP_URL_PATH);
        if ($parsed === false) {
            // 깨진 주소(예: ///a)에는 parse_url 이 false 를 준다. ? 앞부분을 경로로 쓴다.
            $parsed = $qpos === false ? $uri : substr($uri, 0, $qpos);
        }
        $path = rtrim((string) ($parsed ?? $uri), '?');
        // mb_substr 은 깨진 바이트를 ? 로 바꿔 버리므로, 바이트를 건드리지 않는 mb_strcut 으로 자른다.
        $query = $qpos === false ? ''
            : hb_mask_query(mb_strcut(substr($uri, $qpos + 1), 0, HB_QUERY_LOG_MAX, 'UTF-8'));
        $webId = hb_web_request_id();

        $rec = [
            'ts'     => $ts,
            'request_id' => $webId ?? 'was:' . bin2hex(random_bytes(16)),
            'request_id_source' => $webId !== null ? 'web' : 'was',
            'ip'     => hb_client_ip(),
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'path'   => $path,
            'query'  => $query,
            'status' => $status,
            'member' => $_SESSION['member_id'] ?? null,          // = user
            'ua'     => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'body'   => new stdClass(),
        ];

        // 본문: JSON 이면 파싱 후 마스킹, 아니면 원문 1KB(body_raw).
        $ctype = $_SERVER['CONTENT_TYPE'] ?? '';
        $raw = hb_raw_body();
        if (($GLOBALS['__hb_log_extra']['api'] ?? '') === 'auth/login') {
            // 깨진 JSON이나 다른 형식으로 전송된 로그인 본문도 평문으로 남기지 않는다.
            $input = json_decode($raw, true);
            if (is_string($input['id'] ?? null)) {
                $rec['body'] = ['id' => $input['id'], 'pw' => '***'];
            }
        } elseif (stripos($ctype, 'application/json') !== false) {
            $j = json_decode($raw, true);
            if (is_array($j)) {
                $rec['body'] = hb_mask_body($j);
            } elseif ($raw !== '') {
                $rec['body_raw'] = mb_substr($raw, 0, 1024, 'UTF-8');
            }
        } elseif (stripos($ctype, 'multipart/form-data') !== false) {
            // 파일 업로드(multipart). 본문 바이트는 로그에 남기지 않고, 폼 필드와
            // 업로드된 파일 이름·크기만 남긴다(Splunk 탐지에 쓰라고 파일명을 남긴다).
            $b = hb_mask_body($_POST);
            foreach ($_FILES as $fk => $fv) {
                $b['_upload'][$fk] = ['name' => $fv['name'] ?? null, 'size' => $fv['size'] ?? null];
            }
            if ($b) {
                $rec['body'] = $b;
            }
        } elseif (!empty($GLOBALS['__hb_log_form'])
            && stripos($ctype, 'application/x-www-form-urlencoded') !== false) {
            // 관리자 페이지(/admin)의 폼 전송: 원문 그대로 남기면 로그인 비밀번호가
            // 평문으로 적재된다. 키=값으로 풀어 JSON 본문과 같은 규칙으로 가린다.
            // (admin/bootstrap.php 가 플래그를 켠 요청에만 적용. /api 쪽 기록 방식은 그대로.)
            $form = [];
            parse_str($raw, $form);
            if ($form) {
                $rec['body'] = hb_mask_body($form);
            }
        } elseif ($raw !== '') {
            $rec['body_raw'] = mb_substr($raw, 0, 1024, 'UTF-8');
        }

        if (!empty($_SESSION['sid'])) {
            $rec['sid'] = $_SESSION['sid'];                      // 비회원 추적용
        }
        $rec['dur_ms'] = round((microtime(true) - $t0) * 1000, 1);

        if (!empty($GLOBALS['__hb_log_extra'])) {
            $rec = array_merge($rec, $GLOBALS['__hb_log_extra']);
        }

        // 주소·UA·본문에 깨진 바이트가 있어도 줄이 비지 않게, 그 바이트만 바꿔서 남긴다.
        $line = json_encode($rec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $dir = dirname(HB_ACCESS_LOG);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(HB_ACCESS_LOG, $line . "\n", FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        // 로깅 실패가 요청 처리를 깨뜨리지 않게 한다.
    }
}
