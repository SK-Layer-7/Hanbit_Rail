<?php
// =====================================================================
// api/guest.php — 비회원 승차권 확인 / 이용내역 (원본 app.py 이식)
//   POST /api/guest/ticket
//   ★ by='id' 경로만 의도적 UNION SQLi (execute_raw_guest). 비번 검증은 유지.
//   그 외(이름·휴대폰 조회, 이용내역)는 전부 PDO 바인딩.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

hb_route('POST', '/guest/ticket', function (): void {
    expire_holds();
    $d = body();
    $kind = $d['type'] ?? 'guest';
    $pw = (string) ($d['pw'] ?? '');
    $results = [];

    if ($kind === 'guest' && ($d['by'] ?? 'id') === 'id') {
        // 예약번호. 원본(Flask/PostgreSQL)은 .upper() 로 대문자화했지만, MariaDB 로 이식하며
        // 그 대문자화가 V-4(UNION SQLi)를 무력화했다: 이 서버는 테이블명 대소문자를 구분
        // (lower_case_table_names=0)하고 실제 테이블은 소문자라, 입력 전체를 대문자로 바꾸면
        // UNION 의 hb_members 등 참조가 HB_MEMBERS 로 바뀌어 "테이블 없음"이 된다.
        // (PostgreSQL 은 따옴표 없는 식별자를 소문자로 접어 .upper() 가 무해했다.)
        // 예약번호 비교는 collation(utf8mb4_unicode_ci)이 대소문자를 무시하므로, 대문자화를
        // 하지 않아도 정상 조회에는 영향이 없다 → V-4 유지를 위해 .upper() 제거.
        $rid = (string) ($d['rid'] ?? '');

        // [의도적 취약점 V-4: UNION 기반 SQL Injection — 훈련용]
        // 예약번호(rid)를 바인딩 없이 SQL 에 문자열로 결합. UNION SELECT 로 다른 테이블
        // (hb_members 등) 행을 조회 결과에 끼워 넣을 수 있다. 선택 칼럼 6개 고정.
        // 피해범위 제한(취약점 자체는 유지):
        //   - 세미콜론(;) 차단 → 다중문(DROP 등) 불가
        //   - execute_raw_guest 는 읽기전용 + 실행시간 상한
        //   - 비밀번호(4자리) 검증은 그대로(아래 pw_ok). 조회 쿼리만 취약.
        if (strpos($rid, ';') !== false) {
            fail('NOT_FOUND', '예약번호를 찾을 수 없어요.', 'lid', 404);
            return;
        }
        $vulnerableSql =
            "SELECT reservation_id, member_id, guest_name, guest_phone, guest_pw_hash, status "
            . "FROM hb_reservations WHERE reservation_id = '" . $rid . "'";
        try {
            $rows = execute_raw_guest($vulnerableSql);
        } catch (Throwable $e) {
            // DB/구문 오류는 노출하지 않는다(일반 실패와 동일 응답).
            fail('NOT_FOUND', '예약번호를 찾을 수 없어요.', 'lid', 404);
            return;
        }
        if (!$rows) {
            fail('NOT_FOUND', '예약번호를 찾을 수 없어요.', 'lid', 404);
            return;
        }
        $head = $rows[0];
        if (!empty($head['member_id'])) {
            fail('MEMBER_TICKET', '회원으로 예매한 승차권이에요. 로그인 후 승차권 확인 메뉴를 이용하세요.', 'lid', 403);
            return;
        }
        if (!pw_ok($head['guest_pw_hash'] ?? null, $pw)) {
            fail('WRONG_PASSWORD', '비밀번호가 일치하지 않아요.', 'lpw', 403);
            return;
        }
        // 비번이 맞으면 조회된 행을 그대로 돌려준다. 실제 예약이면 정식 상세(load_res)를,
        // UNION 으로 끼운 행이면 선택한 칼럼을 그대로 노출한다(취약점 실증 지점).
        $out = [];
        $realRids = [];
        foreach ($rows as $row) {
            $rv = $row['reservation_id'] ?? null;
            $full = $rv ? load_res((string) $rv) : null;
            if ($full) {
                $out[] = $full;
                $realRids[] = $rv;
            } else {
                $out[] = [
                    'id' => $rv, 'status' => $row['status'] ?? null,
                    'guest' => !empty($row['guest_name']) ? ['name' => $row['guest_name']] : null,
                    'guestPhone' => $row['guest_phone'] ?? null, 'legs' => [],
                ];
            }
        }
        if ($realRids) {
            $cur = $_SESSION['guest_rids'] ?? [];
            $_SESSION['guest_rids'] = array_values(array_unique(array_merge($cur, $realRids)));
        }
        ok(['reservations' => $out]);
        return;
    }

    // --- 이름·휴대폰(+비번) 조회 / 이용내역 : 전부 바인딩 ---
    $name = trim((string) ($d['name'] ?? ''));
    $phone = digits($d['phone'] ?? '');
    if ($name === '' || !preg_match(RE_PHONE, $phone) || !preg_match(RE_PW4, $pw)) {
        fail('VALIDATION_ERROR', '이름, 휴대폰 번호, 비밀번호 4자리를 확인해 주세요.',
            $kind === 'guest' ? 'lerr' : 'herr');
        return;
    }
    $statuses = $kind === 'guest' ? HB_LIVE : ['결제대기', '발권완료', '반환완료', '취소'];
    $ph = implode(',', array_fill(0, count($statuses), '?'));
    $cands = execute_query(
        "SELECT * FROM hb_reservations WHERE guest_name=? AND guest_phone=? "
        . "AND member_id IS NULL AND status IN ($ph) ORDER BY created_at DESC LIMIT 50",
        array_merge([$name, $phone], $statuses), true);
    foreach ($cands as $r) {
        if (pw_ok($r['guest_pw_hash'], $pw)) {
            $results[] = $r;
        }
    }
    if ($kind === 'guest' && !$results) {
        fail('NOT_FOUND', '일치하는 승차권이 없어요. 입력 정보를 확인해 주세요.', 'lerr', 404);
        return;
    }

    $rids = array_map(static fn($r) => $r['reservation_id'], $results);
    $cur = $_SESSION['guest_rids'] ?? [];
    $_SESSION['guest_rids'] = array_values(array_unique(array_merge($cur, $rids)));
    ok(['reservations' => array_map(static fn($rid) => load_res((string) $rid), $rids)]);
});
