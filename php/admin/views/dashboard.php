<?php // 대시보드. 변수: $stats = ['voc_wait' => ?int, 'members' => ?int, 'notices' => ?int] ?>
<div class="cards">
  <a class="card stat" href="<?= admin_e(admin_url('/voc')) ?>">
    <span class="label">답변 대기 문의</span>
    <strong><?= admin_e($stats['voc_wait'] ?? '—') ?></strong>
  </a>
  <a class="card stat" href="<?= admin_e(admin_url('/members')) ?>">
    <span class="label">이용 중인 회원</span>
    <strong><?= admin_e($stats['members'] ?? '—') ?></strong>
  </a>
  <a class="card stat" href="<?= admin_e(admin_url('/notices')) ?>">
    <span class="label">등록된 공지</span>
    <strong><?= admin_e($stats['notices'] ?? '—') ?></strong>
  </a>
</div>

<?php admin_todo([
    '위 세 숫자를 DB 에서 읽기 (pages/dashboard.php)',
    '최근 답변 대기 문의 5건 목록',
    '최근 관리자 작업 기록 (hb_admin_audit 적용 후)',
]); ?>
