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

<section class="card">
  <h2>최근 답변 대기 문의</h2>
  <table class="list">
    <thead>
      <tr><th>접수번호</th><th>유형</th><th>제목</th><th>접수일</th></tr>
    </thead>
    <tbody>
<?php if (empty($recent)): ?>
      <tr><td colspan="4" class="empty">답변 대기 중인 문의가 없어요.</td></tr>
<?php endif; ?>
<?php foreach (($recent ?? []) as $x): ?>
      <tr>
        <td><a href="<?= admin_e(admin_url('/voc/' . rawurlencode($x['no']))) ?>"><?= admin_e($x['no']) ?></a></td>
        <td><?= admin_e($x['kind']) ?></td>
        <td><?= admin_e($x['title']) ?></td>
        <td><?= admin_e($x['at']) ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</section>
