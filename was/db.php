<?php
// =====================================================================
// db.php — MariaDB(PDO) 연결 및 쿼리 헬퍼 (원본 database.py 이식)
//
// - PDO(mysql) 싱글턴. execute_query / execute_transaction /
//   execute_raw_login / execute_raw_guest / check_db 를 제공.
// - 일반 쿼리는 모두 "?" 파라미터 바인딩을 전제로 한다.
// - 의도적 취약점(Blind SQLi / UNION SQLi)은 execute_raw_login /
//   execute_raw_guest 에서만, 바인딩 없이 완성 SQL 문자열을 실행한다.
//
// [방어 설계 — 취약점 자체는 그대로 두고 피해범위만 제한]
//   - PDO::ATTR_EMULATE_PREPARES=false           : 서버측 프리페어
//   - PDO::MYSQL_ATTR_MULTI_STATEMENTS=false      : 스택 쿼리(;로 여러 문장) 원천 차단
//   - raw 헬퍼는 START TRANSACTION READ ONLY       : 주입으로 데이터 변경/삭제 불가
//   - raw 헬퍼는 max_statement_time 상한           : 시간지연 주입으로 연결 고갈 불가
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/config.php';

// 이 앱이 읽고 쓰는 테이블(원본 REQUIRED_TABLES 와 동일). 기동 시 존재 확인.
const HB_REQUIRED_TABLES = [
    'hb_stations', 'hb_train_types', 'hb_train_cars',
    'hb_members', 'hb_coupons', 'hb_member_coupons',
    'hb_reservations', 'hb_reservation_legs', 'hb_reservation_seats',
    'hb_cart_items', 'hb_form_submissions', 'hb_page_views',
];
const HB_SEED_STATION_COUNT = 20;

/**
 * 연결 직후에 보내는 명령.
 *
 * WAF 가 넘긴 요청 ID 가 있으면 끝에 주석으로 붙인다. 연결 하나가 요청 하나이므로,
 * DB 쿼리 로그(general.log)에서 이 줄의 연결 번호로 그 요청의 쿼리를 전부 묶을 수 있다.
 * 요청 ID 가 없으면(WAF 를 거치지 않은 요청, 명령줄 실행) 주석 없이 보낸다.
 *
 * ID 는 SQL 에 그대로 이어 붙이므로 여기서 한 번 더 걸러, 주석을 닫는 문자(별표, 빗금)나
 * 빈칸, 따옴표가 든 값은 쓰지 않는다.
 */
function hb_db_init_command(): string {
    $sql = "SET time_zone='+09:00'";
    $rid = function_exists('hb_web_request_id') ? hb_web_request_id() : null;
    if (!is_string($rid) || preg_match('/\A[A-Za-z0-9@._~-]{1,124}\z/', $rid) !== 1) {
        return $sql;
    }
    return $sql . ' /* hb_rid=' . $rid . ' */';
}

/** PDO 싱글턴. 최초 호출 시 연결을 만든다. */
function hb_db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        HB_DB_HOST, HB_DB_PORT, HB_DB_NAME, HB_DB_CHARSET
    );
    $pdo = new PDO($dsn, HB_DB_USER, HB_DB_PASSWORD, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,   // 스택 쿼리 차단(핵심 방어)
        // DATETIME 에 타임존이 없으므로 세션 시간대를 KST 로 고정 → NOW() 등이 한국시.
        // 요청 ID 가 있으면 같은 줄 끝에 주석으로 붙는다(hb_db_init_command).
        PDO::MYSQL_ATTR_INIT_COMMAND => hb_db_init_command(),
    ]);
    return $pdo;
}

/**
 * 단일 쿼리 실행.
 *   $fetch=true  : SELECT 결과를 배열로 반환($one=true 면 단일 행 또는 null)
 *   $fetch=false : INSERT/UPDATE/DELETE. 영향 행 수(int) 반환.
 * $params 는 "?" 바인딩용 위치 배열.
 */
function execute_query(string $sql, array $params = [], bool $fetch = false, bool $one = false): mixed {
    $stmt = hb_db()->prepare($sql);
    $stmt->execute(array_values($params));
    if ($fetch) {
        if ($one) {
            $row = $stmt->fetch();
            return $row === false ? null : $row;
        }
        return $stmt->fetchAll();
    }
    return $stmt->rowCount();
}

/**
 * 여러 문장을 하나의 트랜잭션으로 원자적 실행.
 * $statements: [ [sql, params], ... ]  — 모두 "?" 바인딩.
 * 하나라도 실패하면 전체 롤백 후 예외 재발생.
 */
function execute_transaction(array $statements): bool {
    $pdo = hb_db();
    try {
        $pdo->beginTransaction();
        foreach ($statements as [$sql, $params]) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_values($params ?? []));
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** raw 헬퍼 공통: 읽기전용 트랜잭션 + 실행시간 상한으로 완성 SQL 을 그대로 실행. */
function hb_execute_raw_readonly(string $sql): array {
    $pdo = hb_db();
    // max_statement_time 은 초 단위(소수 허용). 최소 1초 보장.
    $sec = max(1, (int) ceil(HB_LOGIN_TIMEOUT_MS / 1000));
    try {
        $pdo->exec('START TRANSACTION READ ONLY');
        $pdo->exec('SET max_statement_time=' . $sec);
        $stmt = $pdo->query($sql);           // 바인딩 없음 = 문자열 결합분이 그대로 질의됨
        $rows = $stmt->fetchAll();
        $pdo->exec('ROLLBACK');              // 읽기전용이라 커밋할 것이 없다
        return $rows;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        // 세션 연결을 재사용하므로 상한을 반드시 원복(일반 쿼리에 영향 금지).
        try { $pdo->exec('SET max_statement_time=0'); } catch (Throwable $e) { /* noop */ }
    }
}

/**
 * [의도적 취약점: Blind SQLi - 훈련용] /api/auth/login 전용.
 * 세미콜론 차단은 호출부(auth)에서 한다. 여기서는 완성 SQL 을 읽기전용으로 실행만 한다.
 */
function execute_raw_login(string $sql): array {
    return hb_execute_raw_readonly($sql);
}

/**
 * [의도적 취약점: UNION SQL Injection - 훈련용] /api/guest/ticket 전용.
 */
function execute_raw_guest(string $sql): array {
    return hb_execute_raw_readonly($sql);
}

/**
 * 접속·스키마 확인만 한다(테이블 생성·시드 없음).
 * 테이블이 없거나 역 수가 다르면 RuntimeException 을 던져 기동을 멈춘다.
 */
function check_db(): bool {
    $placeholders = implode(',', array_fill(0, count(HB_REQUIRED_TABLES), '?'));
    $rows = execute_query(
        "SELECT table_name FROM information_schema.tables "
        . "WHERE table_schema = DATABASE() AND table_name IN ($placeholders)",
        HB_REQUIRED_TABLES, true
    );
    $have = array_map(static fn($r) => $r['table_name'], $rows);
    $missing = array_values(array_diff(HB_REQUIRED_TABLES, $have));
    if ($missing) {
        throw new RuntimeException(
            "DB '" . HB_DB_NAME . "' 에 필요한 테이블이 없습니다: " . implode(', ', $missing)
            . ". hb_schema_mysql.sql 적용 여부와 접속 정보를 확인하세요."
        );
    }
    $n = (int) execute_query('SELECT COUNT(*) c FROM hb_stations', [], true, true)['c'];
    if ($n !== HB_SEED_STATION_COUNT) {
        throw new RuntimeException("hb_stations 행 수($n)가 기준 데이터(" . HB_SEED_STATION_COUNT . ")와 다릅니다.");
    }
    return true;
}
