<?php // 페이지 내용 — 종류 고르기. 변수: $types(ADMIN_CONTENT_TYPES) ?>
<div class="cards">
<?php foreach ($types as $key => $meta): ?>
  <a class="card stat" href="<?= admin_e(admin_url('/content/' . rawurlencode($key))) ?>">
    <span class="label"><?= admin_e($meta['table']) ?></span>
    <strong><?= admin_e($meta['label']) ?></strong>
  </a>
<?php endforeach; ?>
</div>

<p class="muted">※ 일반 사이트는 아직 이 내용을 DB 가 아니라 hanbit_index.html 안의 배열에서 읽습니다. 관리자에서 고친 내용이 공개 화면에 보이려면 공개 조회 API + SPA 수정이 필요합니다.</p>
