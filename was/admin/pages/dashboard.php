<?php
// =====================================================================
// admin/pages/dashboard.php — 대시보드
//   상단 숫자 3개 + 최근 답변 대기 문의 5건.
// =====================================================================
declare(strict_types=1);

function admin_page_dashboard(array $p, ?array $staff): void {
    $stats = [
        'voc_wait' => (int) execute_query(
            "SELECT COUNT(*) c FROM hb_form_submissions WHERE form_id='voc' AND reply IS NULL",
            [], true, true)['c'],
        'members' => (int) execute_query(
            "SELECT COUNT(*) c FROM hb_members WHERE status='ACTIVE'", [], true, true)['c'],
        'notices' => (int) execute_query(
            'SELECT COUNT(*) c FROM hb_notices', [], true, true)['c'],
    ];

    // 최근 답변 대기 문의 5건.
    $rows = execute_query(
        "SELECT submission_no, summary, data, created_at FROM hb_form_submissions "
        . "WHERE form_id='voc' AND reply IS NULL ORDER BY created_at DESC, submission_no LIMIT 5",
        [], true);
    $recent = [];
    foreach ($rows as $r) {
        $dd = is_string($r['data']) ? (json_decode($r['data'], true) ?: []) : (is_array($r['data']) ? $r['data'] : []);
        $recent[] = [
            'no' => $r['submission_no'],
            'kind' => $dd['kind'] ?? null,
            'title' => ($dd['title'] ?? null) ?: $r['summary'],
            'at' => admin_dt($r['created_at']),
        ];
    }

    admin_render('dashboard', [
        'title' => '대시보드', 'active' => 'dashboard', 'staff' => $staff,
        'stats' => $stats, 'recent' => $recent,
    ]);
}
