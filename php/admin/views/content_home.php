<?php // 페이지 내용 — 종류 고르기. 변수: $types(ADMIN_CONTENT_TYPES) ?>
<div class="cards">
<?php foreach ($types as $key => $meta): ?>
  <a class="card stat" href="<?= admin_e(admin_url('/content/' . rawurlencode($key))) ?>">
    <span class="label"><?= admin_e($meta['table']) ?></span>
    <strong><?= admin_e($meta['label']) ?></strong>
  </a>
<?php endforeach; ?>
</div>

<p class="muted">※ 여기서 고친 내용은 일반 사이트의 해당 화면을 다시 열면 바로 보입니다.</p>
