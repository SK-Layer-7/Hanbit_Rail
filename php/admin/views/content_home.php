<?php // 페이지 내용 — 종류 고르기. 변수: $types(ADMIN_CONTENT_TYPES) ?>
<div class="cards">
<?php foreach ($types as $key => $meta): ?>
  <a class="card stat" href="<?= admin_e(admin_url('/content/' . rawurlencode($key))) ?>">
    <span class="label"><?= admin_e($meta['table']) ?></span>
    <strong><?= admin_e($meta['label']) ?></strong>
  </a>
<?php endforeach; ?>
</div>

<?php admin_todo([
    '일반 사이트는 지금 이 내용을 DB 가 아니라 hanbit_index.html 안의 배열에서 읽는다 (pages/content.php 머리말 참고)',
]); ?>
