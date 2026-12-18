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

// 첨부 파일을 저장할 폴더(웹 루트 바로 아래). /uploads/<파일명> 으로 바로 열린다.
// .htaccess 가 /uploads/ 요청은 index.php 로 넘기지 않아서, 올린 파일이 그대로 서빙·실행된다.
const HB_UPLOAD_DIR = __DIR__ . '/../uploads';

/**
 * ★★★ [의도적 취약점: 파일 업로드 - 훈련용] ★★★
 *   고객의 소리 첨부 파일을 '확장자 검사 없이' 올린 이름 그대로 저장한다.
 *   그래서 shell.php 같은 파일을 올리면 /uploads/shell.php 로 바로 실행된다(웹셸 업로드).
 *   디렉터리 이동(../)만 basename() 으로 막고, 파일 종류·확장자·내용은 전혀 검사하지 않는다.
 *   방어 복원: 허용 확장자(jpg/png/pdf 등)만 통과시키고, 저장 이름을 임의값으로 바꾸면 된다.
 *
 * @return array{name:string,saved:string}|null  저장 성공 시 [원본이름, 저장된파일명]
 */
function hb_store_upload(array $file): ?array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !is_uploaded_file($file['tmp_name'] ?? '')) {
        return null;
    }
    if (!is_dir(HB_UPLOAD_DIR)) {
        @mkdir(HB_UPLOAD_DIR, 0775, true);
    }
    $name = basename((string) ($file['name'] ?? ''));
    if ($name === '') {
        $name = 'file';
    }
    // 같은 이름이 이미 있으면 앞에 숫자를 붙여 덮어쓰지 않게만 한다(확장자는 그대로).
    $saved = $name;
    $i = 1;
    while (file_exists(HB_UPLOAD_DIR . '/' . $saved)) {
        $saved = $i . '_' . $name;
        $i++;
    }
    if (!@move_uploaded_file($file['tmp_name'], HB_UPLOAD_DIR . '/' . $saved)) {
        return null;
    }
    return ['name' => $name, 'saved' => $saved];
}

hb_route('POST', '/customer/forms', function (): void {
    // 본문: JSON, 또는 첨부가 있으면 multipart(payload=JSON 문자열 + file=파일).
    if (isset($_POST['payload'])) {
        $d = json_decode((string) $_POST['payload'], true);
        $d = is_array($d) ? $d : [];
    } else {
        $d = body();
    }
    $formId = $d['formId'] ?? null;
    if (!in_array($formId, HB_FORM_IDS, true)) {
        fail('VALIDATION_ERROR', '알 수 없는 신청 양식이에요.', 'formId');
        return;
    }
    $data = is_array($d['data'] ?? null) ? $d['data'] : [];
    // 첨부 파일: 확장자 검사 없이 그대로 저장(웹셸 업로드 실습용). 저장되면 접수 내용에 기록한다.
    if (!empty($_FILES['file'])) {
        $up = hb_store_upload($_FILES['file']);
        if ($up !== null) {
            $data['file'] = $up['name'];      // 올린 원본 이름(화면 표시용)
            $data['file_saved'] = $up['saved']; // 실제 저장된 파일명(/uploads/ 아래)
        }
    }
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
