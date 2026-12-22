<?php
declare(strict_types=1);

// php tests/reservation_list.php — db/schema.sql을 적용한 테스트용 MariaDB와 PDO MySQL 필요.
require_once __DIR__ . '/../was/api/reservations.php';
require_once __DIR__ . '/../was/api/auth.php';

function check_result(bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function get_json(string $path, array $params = [], int $status = 200): array {
    $_GET = $params;
    ob_start();
    hb_dispatch('GET', $path);
    $json = json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    check_result(http_response_code() === $status, "HTTP status: $path");
    return $json['data'] ?? [];
}

function statement_count(): int {
    return (int) hb_db()->query("SHOW SESSION STATUS LIKE 'Com_stmt_execute'")->fetchColumn(1);
}

function measure_list(): array {
    $before = statement_count();
    $rows = get_json('/ticket/reservations')['reservations'];
    // PDO MySQL은 위 SHOW도 서버에서 prepare / execute 하므로 마지막 측정 한 번을 뺀다.
    return [$rows, statement_count() - $before - 1];
}

// 같은 연결에서만 보이는 빈 임시 테이블로 원본을 가린다. 만료 처리 UPDATE도 임시 테이블에만 적용된다.
$db = hb_db();
foreach (['hb_members', 'hb_reservations', 'hb_reservation_legs', 'hb_reservation_seats', 'hb_cart_items'] as $table) {
    $db->exec("CREATE TEMPORARY TABLE tmp_$table LIKE $table");
    $db->exec("CREATE TEMPORARY TABLE $table LIKE tmp_$table");
}
$db->exec("INSERT INTO hb_members (member_id, name, password_hash, phone, email)
    VALUES ('alice', 'A', '', '', ''), ('bob', 'B', '', '', '')");
$_SESSION = ['member_id' => 'alice'];
$path = '/ticket/reservations';
[$empty, $executions] = measure_list();
check_result($empty === [] && $executions === 4, 'Empty list must skip leg and seat queries');

// 다른 회원의 예약 한 건과 본인 예약 534건. 결제기한 경과, 왕복, 좌석 없는 구간을 포함한다.
$db->exec("INSERT INTO hb_reservations
    (reservation_id, member_id, trip_type, pax_adult, total_amount, status, deadline_at, created_at)
    SELECT CONCAT('HB', LPAD(seq,10,'0')), IF(seq=535,'bob','alice'), IF(seq=534,'round','one'), 1, 1200,
           IF(seq IN (1,2),'결제대기','발권완료'), IF(seq=1,'2000-01-01','2099-01-01'),
           '2020-01-01' + INTERVAL seq SECOND FROM seq_1_to_535");
$db->exec("INSERT INTO hb_reservation_legs
    (leg_id,reservation_id,leg_no,train_id,train_type,train_no,dep_station,arr_station,run_date,
     dep_minute,duration_min,seat_class,unit_fare)
    SELECT seq, CONCAT('HB', LPAD(IF(seq=536,534,seq),10,'0')), IF(seq=536,2,1),
           CONCAT('HX',seq),'HX','101','서울','부산',IF(seq=3,'2000-01-01','2099-01-01'),10,60,'일반',1200
    FROM seq_1_to_536");
$db->exec("INSERT INTO hb_reservation_seats (leg_id,train_id,car_no,seat_no)
    VALUES (536,'HX536',3,'2A'),(535,'HX535',1,'8C'),(534,'HX534',2,'4D'),
           (533,'HX533',1,'6A'),(534,'HX534',2,'1A')");
[$all, $executions] = measure_list();
check_result(count($all) === 534 && $executions === 6, "534 reservations, $executions executions");
check_result(array_unique(array_column($all, 'owner')) === ['alice'], 'Member scope');
check_result($all[0]['id'] === 'HB0000000534' && $all[533]['status'] === '취소', 'Order / expiry');
check_result(array_column($all[0]['legs'][0]['seats'], 'seat') === ['4D','1A'], 'Seat order');
check_result($all[0]['legs'][1]['seats'] === [['car'=>3, 'seat'=>'2A']], 'Return trip');
check_result($all[1]['legs'][0]['seats'][0]['seat'] === '6A' && $all[2]['legs'][0]['seats'] === [], 'Grouping');
check_result(get_json($path . '/HB0000000534')['reservation'] === $all[0], 'Detail matches list');
get_json($path . '/HB0000000535', [], 403);
check_result(get_json($path, ['view'=>'recent'])['reservations'] === array_slice($all, 0, 3), 'Recent');
$counts = get_json('/member/me')['counts'];
check_result($counts['issued'] === 532 && $counts['holding'] === 1, 'Full member counts');
foreach (['myticket'=>531, 'reserved'=>1, 'refund'=>532, 'history'=>534] as $view => $count) {
    check_result(count(get_json($path, ['view'=>$view])['reservations']) === $count, $view);
}
check_result(get_json($path, ['view'=>'history', 'per'=>'1m'])['reservations'] === [], 'History period');
// 1,000건 경계 너머의 왕복 예약도 올바른 순서로 반환해야 한다.
$db->exec("INSERT INTO hb_reservations
    (reservation_id, member_id, trip_type, pax_adult, total_amount, status, deadline_at, created_at)
    SELECT CONCAT('HB', LPAD(seq+535,10,'0')), 'alice', 'one', 1, 1200, '취소', '2021-01-01',
           '2021-01-01' + INTERVAL seq SECOND FROM seq_1_to_1000");
[$large, $largeExecutions] = measure_list();
check_result(count($large) === 1534 && $largeExecutions === 8, 'Two batches for 1,534 reservations');
check_result($large[0]['legs'] === [] && array_slice($large, 1000) === $all, 'Batch ordering and isolation');
$_SESSION = [];
get_json($path, [], 401);
echo "Reservation list checks passed (534 reservations, $executions prepared executions).\n";
