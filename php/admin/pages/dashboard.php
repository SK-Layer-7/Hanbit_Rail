<?php
// =====================================================================
// admin/pages/dashboard.php — 대시보드 (뼈대)
// =====================================================================
declare(strict_types=1);

function admin_page_dashboard(array $p, ?array $staff): void {
    // TODO: 아래 숫자를 DB 에서 읽어 채운다. null 이면 화면에 '—' 로 나온다.
    //   voc_wait : SELECT COUNT(*) FROM hb_form_submissions WHERE form_id='voc' AND reply IS NULL
    //   members  : SELECT COUNT(*) FROM hb_members WHERE status='ACTIVE'
    //   notices  : SELECT COUNT(*) FROM hb_notices
    $stats = ['voc_wait' => null, 'members' => null, 'notices' => null];

    admin_render('dashboard', [
        'title' => '대시보드', 'active' => 'dashboard', 'staff' => $staff,
        'stats' => $stats,
    ]);
}
