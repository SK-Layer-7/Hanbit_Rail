<?php
// =====================================================================
// api/search.php — 열차 조회 / 좌석 조회 (원본 app.py 이식)
//   POST /api/ticket/search, GET /api/ticket/seats
//   trains.php 알고리즘 + booked_set/expire_holds(DB 반영) 연결.
//   의도된 취약점 없음 — 전부 PDO 바인딩(여기선 쿼리 자체가 없고 계산 위주).
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

// -------------------------------------------------------------------
// 3. 열차 조회
// -------------------------------------------------------------------
hb_route('POST', '/ticket/search', function (): void {
    expire_holds();
    $d = body();
    $dep = $d['dep'] ?? null;
    $arr = $d['arr'] ?? null;
    $date = isset($d['date']) ? (string) $d['date'] : '';
    $pax = (is_array($d['pax'] ?? null)) ? $d['pax'] : ['ad' => 1, 'ch' => 0, 'se' => 0];
    $leg = (int) ($d['leg'] ?? 1);
    $filt = $d['filt'] ?? 'all';

    if (!isset(HB_ST[$dep]) || !isset(HB_ST[$arr])) {
        fail('VALIDATION_ERROR', '역 정보를 확인해 주세요.', 'dep');
        return;
    }
    if ($dep === $arr) {
        fail('VALIDATION_ERROR', '출발역과 도착역이 같아요.', 'arr');
        return;
    }
    $tmin = today();
    $tmax = (new DateTimeImmutable('now'))->add(new DateInterval('P30D'))->format('Y-m-d');
    if ($date === '' || $date < $tmin || $date > $tmax) {
        fail('VALIDATION_ERROR', '가는 날은 오늘부터 30일 이내로 골라 주세요.', 'date');
        return;
    }
    if ($leg === 2) {
        $ret = isset($d['ret']) ? (string) $d['ret'] : '';
        if ($ret === '' || $ret < $date || $ret > $tmax) {
            fail('VALIDATION_ERROR', '오는 날은 가는 날 이후, 30일 이내로 골라 주세요.', 'ret');
            return;
        }
        [$dep, $arr, $date] = [$arr, $dep, $ret];
    }
    $ad = (int) ($pax['ad'] ?? 0);
    $ch = (int) ($pax['ch'] ?? 0);
    $se = (int) ($pax['se'] ?? 0);
    if ($ad + $se < 1) {
        fail('VALIDATION_ERROR', '어른 또는 경로 승객이 1명 이상 있어야 해요.', 'pax');
        return;
    }
    if ($ad + $ch + $se > 9 || $ad + $ch + $se < 1) {
        fail('VALIDATION_ERROR', '한 번에 9명까지 예매할 수 있어요.', 'pax');
        return;
    }

    $paxN = $ad + $ch + $se;
    $bk = booked_set();
    $nowM = ($date === $tmin) ? ((int) date('G') * 60 + (int) date('i')) : -1;
    $out = [];
    foreach (hb_gen_trains($dep, $arr, $date) as $tr) {
        if ($filt !== 'all' && $tr['k'] !== $filt) {
            continue;
        }
        $row = ['id' => $tr['id'], 'k' => $tr['k'], 'no' => $tr['no'],
                't' => $tr['t'], 'dm' => $tr['dm'], 'fares' => new stdClass()];
        $fares = [];
        $gone = $tr['t'] <= $nowM;
        foreach (['일반', '특실'] as $cls) {
            if (empty(hb_cars_of($tr, $cls))) {
                $fares[$cls] = null;
                continue;
            }
            $n = $gone ? 0 : hb_remain($tr, $cls, $bk);
            $unit = hb_fare($tr, $cls);
            $st = $gone ? 'DEPARTED' : ($n === 0 ? 'SOLD_OUT' : ($n < $paxN ? 'INSUFFICIENT' : 'OK'));
            $fares[$cls] = [
                'unit' => $unit,
                'total' => hb_leg_fare($unit, ['ad' => $ad, 'ch' => $ch, 'se' => $se]),
                'remain' => $n, 'status' => $st,
            ];
        }
        $row['fares'] = $fares;              // {"일반":{...}|null, "특실":{...}|null}
        $out[] = $row;
    }
    ok(['leg' => $leg, 'dep' => $dep, 'arr' => $arr, 'date' => $date,
        'km' => hb_km($dep, $arr), 'trains' => $out]);
});

// -------------------------------------------------------------------
// 좌석 조회
// -------------------------------------------------------------------
hb_route('GET', '/ticket/seats', function (): void {
    expire_holds();
    $trainId = (string) ($_GET['train'] ?? '');
    $cls = (string) ($_GET['cls'] ?? '일반');
    $carIn = $_GET['car'] ?? null;

    $tr = hb_find_train($trainId);
    if ($tr === null) {
        fail('NOT_FOUND', '열차를 찾을 수 없어요.', null, 404);
        return;
    }
    if (empty(hb_cars_of($tr, $cls))) {
        fail('VALIDATION_ERROR', '해당 등급이 없는 열차예요.', 'cls');
        return;
    }
    $bk = booked_set();
    $cs = hb_cars_of($tr, $cls);
    $car = ($carIn !== null && $carIn !== '' && in_array((int) $carIn, $cs, true)) ? (int) $carIn : $cs[0];
    $L = hb_layout($cls);
    $taken = [];
    for ($row = 1; $row <= $L['rows']; $row++) {
        foreach ($L['cols'] as $s) {
            $sid = (string) $row . $s;
            if (hb_is_taken($tr, $car, $sid, $bk)) {
                $taken[] = $sid;
            }
        }
    }
    $cars = [];
    foreach ($cs as $c) {
        $cars[] = ['car' => $c, 'remain' => hb_remain_car($tr, $c, $cls, $bk)];
    }
    ok(['train' => $trainId, 'cls' => $cls, 'car' => $car,
        'cars' => $cars, 'layout' => $L, 'taken' => $taken]);
});
