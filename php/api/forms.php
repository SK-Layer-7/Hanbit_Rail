<?php
// =====================================================================
// api/forms.php — 신청 양식 제출 / 접수번호 발급 / 본인 조회 (원본 app.py 이식)
//   POST /api/customer/forms           제출 → 접수번호
//   GET  /api/customer/forms/mine     본인(회원/세션) 접수 목록
//   GET  /api/customer/forms/{no}     접수 1건 조회(상태는 공개, 답변 본문은 본인만)
//   전부 PDO 바인딩. 의도된 취약점 없음.
// =====================================================================
declare(strict_types=1);

require_once __DIR__ . '/../lib/http.php';
require_once __DIR__ . '/../lib/domain.php';

const HB_FORM_IDS = ['refund-station', 'refund-cash', 'delay-refund', 'ext-receipt', 'voc', 'idea',
    'macro-report', 'safety-report', 'meeting-room', 'ads', 'deposit-refund', 'biz'];
const HB_FORM_PREFIX = ['voc' => 'V', 'idea' => 'I', 'macro-report' => 'M', 'safety-report' => 'R'];

hb_route('POST', '/customer/forms', function (): void {
    $d = body();
    $formId = $d['formId'] ?? null;
    if (!in_array($formId, HB_FORM_IDS, true)) {
        fail('VALIDATION_ERROR', '알 수 없는 신청 양식이에요.', 'formId');
        return;
    }
    $data = is_array($d['data'] ?? null) ? $d['data'] : [];
    // 요약: title → org → company → rid → tno → place → kind → form_id
    $summary = $formId;
    foreach (['title', 'org', 'company', 'rid', 'tno', 'place', 'kind'] as $k) {
        if (!empty($data[$k])) {
            $summary = (string) $data[$k];
            break;
        }
    }
    $pre = HB_FORM_PREFIX[$formId] ?? 'A';
    $mid = current_member();
    $sid = $mid ? null : ($_SESSION['sid'] ?? null);
    if (!$mid && !$sid) {
        $sid = 's' . sprintf('%012d', random_int(0, 999999999999));
        $_SESSION['sid'] = $sid;
    }
    $no = null;
    for ($i = 0; $i < 5; $i++) {
        $cand = $pre . '-' . sprintf('%05d', random_int(0, 99999));
        try {
            execute_query(
                'INSERT INTO hb_form_submissions (submission_no,form_id,summary,data,member_id,session_key) '
                . 'VALUES (?,?,?,?,?,?)',
                [$cand, $formId, mb_substr($summary, 0, 200), json_encode($data, JSON_UNESCAPED_UNICODE), $mid, $sid]);
            $no = $cand;
            break;
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 && strpos($e->getMessage(), 'PRIMARY') !== false) {
                continue;
            }
            fail('SERVER_ERROR', '접수 처리 중 오류가 발생했어요.', null, 500);
            return;
        }
    }
    if ($no === null) {
        fail('SERVER_ERROR', '접수 처리 중 오류가 발생했어요.', null, 500);
        return;
    }
    ok(['no' => $no, 'formId' => $formId, 'summary' => mb_substr($summary, 0, 200), 'status' => '접수 완료',
        'at' => (new DateTimeImmutable('now'))->format('c')], 201);
});

hb_route('GET', '/customer/forms/mine', function (): void {
    $formId = $_GET['formId'] ?? null;
    if (!in_array($formId, HB_FORM_IDS, true)) {
        fail('VALIDATION_ERROR', '알 수 없는 신청 양식이에요.', 'formId');
        return;
    }
    [$clause, $params] = cart_owner_clause();   // 동일 소유자 판별(member 또는 session)
    $rows = execute_query(
        'SELECT submission_no,summary,data,created_at,status,reply,replied_at FROM hb_form_submissions '
        . 'WHERE form_id=? AND ' . $clause . ' ORDER BY created_at DESC',
        array_merge([$formId], $params), true);
    // kind/body 는 접수한 본인이 쓴 내용이라 본인 목록에는 그대로 돌려준다(고객의 소리 화면이 문의와 답변을 함께 보여 준다).
    $items = array_map(static function ($r) {
        $dd = is_string($r['data']) ? json_decode($r['data'], true) : $r['data'];
        $dd = is_array($dd) ? $dd : [];
        return [
            'no' => $r['submission_no'], 'summary' => $r['summary'],
            'kind' => is_string($dd['kind'] ?? null) ? $dd['kind'] : null,
            'body' => is_string($dd['body'] ?? null) ? $dd['body'] : null,
            'at' => hb_iso($r['created_at']), 'status' => $r['status'],
            'reply' => $r['reply'], 'repliedAt' => hb_iso($r['replied_at']),
        ];
    }, $rows);
    ok(['items' => $items]);
});

hb_route('GET', '/customer/forms/{no}', function (array $p): void {
    $no = strtoupper($p['no']);
    $r = execute_query(
        'SELECT submission_no,summary,created_at,status,reply,replied_at,member_id,session_key '
        . 'FROM hb_form_submissions WHERE submission_no=?', [$no], true, true);
    if (!$r) {
        fail('NOT_FOUND', '해당 접수번호를 찾을 수 없어요.', null, 404);
        return;
    }
    $out = ['no' => $r['submission_no'], 'summary' => $r['summary'],
            'at' => hb_iso($r['created_at']), 'status' => $r['status'], 'mine' => false];
    // 답변 본문은 접수한 본인에게만. 접수번호만 아는 제3자에게는 상태까지만.
    $mid = current_member();
    $sid = $_SESSION['sid'] ?? null;
    $mine = ($mid && $r['member_id'] === $mid)
        || (!$r['member_id'] && $sid && $r['session_key'] === $sid);
    $out['mine'] = (bool) $mine;
    if ($mine && $r['reply']) {
        $out['reply'] = $r['reply'];
        $out['repliedAt'] = hb_iso($r['replied_at']);
    }
    ok($out);
});
