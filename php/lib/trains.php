<?php
// =====================================================================
// lib/trains.php — 열차 생성 알고리즘 (hanbit_index.html JS / app.py 이식)
//
// ★★★ 비트 단위 호환이 절대조건 ★★★
//  - 모든 정수연산은 32비트 unsigned(& 0xFFFFFFFF). 시프트는 부호없는 값에만.
//  - 32비트 곱셈은 PHP 64비트 int 오버플로(2^32 * 2^32 > 2^63)를 피하려고
//    Math.imul 폴리필(16비트 분할 곱)로 구현한다. → Python (a*b)&MASK 와 일치.
//  - rng 는 (정수)/4294967296.0 더블을 반환. Python/PHP 모두 IEEE754 double 이고
//    연산 순서를 동일하게 맞추면 비교(<)·floor·round 결과가 bit-identical 하다.
//    (float 을 직접 허용오차 비교하지 않는다. 최종 정수 산출물로만 대조한다.)
// =====================================================================
declare(strict_types=1);

const HB_MASK = 0xFFFFFFFF;

/** 역 좌표 (database.py SEED_STATIONS 와 동일한 float 리터럴). [lat, lng] */
const HB_ST = [
    '서울' => [37.556, 126.972], '용산' => [37.530, 126.965], '광명' => [37.416, 126.885],
    '수원' => [37.266, 127.000], '천안아산' => [36.794, 127.104], '오송' => [36.620, 127.327],
    '대전' => [36.332, 127.434], '김천구미' => [36.114, 128.181], '동대구' => [35.879, 128.628],
    '신경주' => [35.798, 129.139], '울산' => [35.552, 129.139], '부산' => [35.115, 129.042],
    '익산' => [35.940, 126.946], '전주' => [35.850, 127.162], '광주송정' => [35.138, 126.791],
    '목포' => [34.791, 126.386], '여수엑스포' => [34.753, 127.749], '청량리' => [37.580, 127.047],
    '강릉' => [37.764, 128.900], '포항' => [36.072, 129.343],
];

/** 열차종 (database.py SEED_TYPES). [spd, rate, base] */
const HB_TT = [
    'HX' => ['spd' => 190, 'rate' => 118, 'base' => 2400],
    'SB' => ['spd' => 120, 'rate' => 84,  'base' => 1800],
    'DS' => ['spd' => 88,  'rate' => 58,  'base' => 1200],
];

/** 호차 구성 (database.py SEED_CARS). [car_no => seat_class] */
const HB_CARS = [
    'HX' => [1 => '일반', 2 => '일반', 3 => '특실', 4 => '일반', 5 => '일반', 6 => '일반', 7 => '일반', 8 => '일반'],
    'SB' => [1 => '일반', 2 => '특실', 3 => '일반', 4 => '일반', 5 => '일반', 6 => '일반'],
    'DS' => [1 => '일반', 2 => '일반', 3 => '일반', 4 => '일반', 5 => '일반'],
];

/** 32비트 unsigned 곱셈 (Python _imul / JS Math.imul 와 동일). */
function hb_imul(int $a, int $b): int {
    $a &= HB_MASK;
    $b &= HB_MASK;
    $ah = ($a >> 16) & 0xffff;
    $al = $a & 0xffff;
    $bh = ($b >> 16) & 0xffff;
    $bl = $b & 0xffff;
    $low = $al * $bl;                                   // < 2^32
    $midShift = (($ah * $bl + $al * $bh) << 16) & HB_MASK;
    return ($low + $midShift) & HB_MASK;                // = (a*b) mod 2^32
}

/** 문자열 해시 (app.py hash32). 코드포인트 단위로 순회(한글 보존). */
function hb_hash32(string $s): int {
    $chars = mb_str_split($s, 1, 'UTF-8');
    $h = (1779033703 ^ count($chars)) & HB_MASK;        // len(s) = 코드포인트 개수
    foreach ($chars as $ch) {
        $cp = mb_ord($ch, 'UTF-8') & HB_MASK;
        $h = hb_imul($h ^ $cp, 3432918353);
        $h = (($h << 13) & HB_MASK) | ($h >> 19);
    }
    return $h & HB_MASK;
}

/** mulberry32 난수 생성기 (app.py rng). [0,1) 더블을 반환하는 클로저. */
function hb_rng(int $seed): callable {
    $a = $seed & HB_MASK;
    return function () use (&$a): float {
        $a = ($a + 0x6D2B79F5) & HB_MASK;
        $t = hb_imul($a ^ ($a >> 15), 1 | $a);
        $t = ((($t + hb_imul($t ^ ($t >> 7), 61 | $t)) & HB_MASK) ^ $t) & HB_MASK;
        return (($t ^ ($t >> 14)) & HB_MASK) / 4294967296.0;
    };
}

/** JS Math.round(n/100)*100 (0.5 올림) — app.py r100. */
function hb_r100(float $n): int {
    return (int) floor($n / 100.0 + 0.5) * 100;
}

/** 두 역 사이 거리(km, 정수) — app.py km (haversine * 1.28 + 8, 반올림). */
function hb_km(string $a, string $b): int {
    [$x1, $y1] = HB_ST[$a];
    [$x2, $y2] = HB_ST[$b];
    $r = M_PI / 180;
    $h = sin(($x2 - $x1) * $r / 2) ** 2
        + cos($x1 * $r) * cos($x2 * $r) * sin(($y2 - $y1) * $r / 2) ** 2;
    return (int) floor(2 * 6371 * asin(sqrt($h)) * 1.28 + 8 + 0.5);
}

/**
 * 특정 구간·날짜의 열차 목록 생성 (app.py gen_trains).
 * r() 호출 순서(초기 1회 + 루프당 x/dm/occ/t 4회)를 원본과 정확히 동일하게 유지.
 */
function hb_gen_trains(string $dep, string $arr, string $date): array {
    $d = hb_km($dep, $arr);
    $r = hb_rng(hb_hash32($dep . $arr . $date));
    $out = [];
    $t = 5 * 60 + 10 + (int) floor($r() * 25);
    $n = 0;
    $baseNo = ['HX' => 100, 'SB' => 1100, 'DS' => 1500];
    while ($t < 22 * 60 + 40) {
        $x = $r();
        $k = $x < 0.5 ? 'HX' : ($x < 0.78 ? 'SB' : 'DS');
        $T = HB_TT[$k];
        $dm = (int) floor($d / $T['spd'] * 60 + 8 + $r() * 12 + 0.5);
        $no = (string) ($baseNo[$k] + (hb_hash32($dep . $arr) % 50) * 4 + $n);
        $occ = min(1.0, 0.1 + $r() * 0.98);
        $out[] = [
            'id'  => sprintf('%s|%s%s|%s|%s', $date, $k, $no, $dep, $arr),
            'k'   => $k, 'no' => $no, 'dep' => $dep, 'arr' => $arr, 'date' => $date,
            't'   => $t, 'dm' => $dm, 'km' => $d, 'occ' => $occ,
        ];
        $n++;
        $t += 22 + (int) floor($r() * 40);
    }
    return $out;
}

/** train_id 로 열차 1건을 다시 생성해 찾는다 (app.py find_train). */
function hb_find_train(string $trainId): ?array {
    $parts = explode('|', $trainId);
    if (count($parts) !== 4) {
        return null;
    }
    [$date, $kno, $dep, $arr] = $parts;
    foreach (hb_gen_trains($dep, $arr, $date) as $tr) {
        if ($tr['id'] === $trainId) {
            return $tr;
        }
    }
    return null;
}

/** 좌석등급 운임 (app.py fare). */
function hb_fare(array $tr, string $cls): int {
    $T = HB_TT[$tr['k']];
    return hb_r100(($T['base'] + $tr['km'] * $T['rate']) * ($cls === '특실' ? 1.45 : 1));
}

/** 좌석 배치 (app.py layout). */
function hb_layout(string $cls): array {
    if ($cls === '특실') {
        return ['rows' => 10, 'cols' => ['A', 'B', 'C'], 'aisle' => 1];
    }
    return ['rows' => 15, 'cols' => ['A', 'B', 'C', 'D'], 'aisle' => 2];
}

/** 해당 등급의 호차 번호 목록 (app.py cars_of). */
function hb_cars_of(array $tr, string $cls): array {
    $out = [];
    foreach (HB_CARS[$tr['k']] as $carNo => $carCls) {
        if ($carCls === $cls) {
            $out[] = $carNo;
        }
    }
    return $out;
}

/**
 * 좌석 점유 여부 (app.py is_taken).
 * 시뮬레이션 점유(난수 < occ) 또는 실제 예약($bk 집합).
 * $bk: ["train_id|car|seat" => true] 형태의 예약 좌석 집합.
 */
function hb_is_taken(array $tr, int $car, string $seatId, array $bk): bool {
    $rng = hb_rng(hb_hash32($tr['id'] . (string) $car . $seatId));
    if ($rng() < $tr['occ']) {
        return true;
    }
    return isset($bk[$tr['id'] . '|' . $car . '|' . $seatId]);
}

/** 한 호차의 남은 좌석 수 (app.py remain_car). */
function hb_remain_car(array $tr, int $car, string $cls, array $bk): int {
    $L = hb_layout($cls);
    $n = 0;
    for ($row = 1; $row <= $L['rows']; $row++) {
        foreach ($L['cols'] as $s) {
            if (!hb_is_taken($tr, $car, (string) $row . $s, $bk)) {
                $n++;
            }
        }
    }
    return $n;
}

/** 등급 전체 남은 좌석 수 (app.py remain). */
function hb_remain(array $tr, string $cls, array $bk): int {
    $sum = 0;
    foreach (hb_cars_of($tr, $cls) as $car) {
        $sum += hb_remain_car($tr, $car, $cls, $bk);
    }
    return $sum;
}

/** 구간 운임 합계: 어른 + 어린이(50%) + 경로(70%) — app.py leg_fare. */
function hb_leg_fare(int $unit, array $pax): int {
    return $pax['ad'] * $unit + $pax['ch'] * hb_r100($unit * 0.5) + $pax['se'] * hb_r100($unit * 0.7);
}
