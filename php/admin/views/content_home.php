<?php // 콘텐츠 관리 — 종류 고르기. 변수: $kinds = [['label' => 이름, 'path' => 관리자 내부 경로, 'count' => 건수], ...] ?>
<div class="cards">
<?php foreach ($kinds as $k): ?>
  <a class="card stat" href="<?= admin_e(admin_url($k['path'])) ?>">
    <strong class="name"><?= admin_e($k['label']) ?></strong>
    <span class="label"><?= admin_e(number_format($k['count'])) ?>건</span>
  </a>
<?php endforeach; ?>
</div>
