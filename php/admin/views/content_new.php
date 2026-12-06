<?php
// 콘텐츠 한 건 추가. 변수: $type(faqs/lost/travel), $meta(label/table/key), $extra(cats/stations 등)
require_once __DIR__ . '/content_fields.php';
$listUrl = admin_url('/content/' . rawurlencode($type));
?>
<p class="crumbs"><a class="back" href="<?= admin_e($listUrl) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a></p>

<section class="card narrow">
  <h2><?= admin_e($meta['label']) ?> 추가</h2>
  <form method="post" action="<?= admin_e($listUrl . '/new') ?>">
    <?= admin_csrf_field() ?>
    <?php admin_content_fields($type, null, $extra['cats'] ?? [], $extra['stations'] ?? []); ?>
    <button class="btn">추가</button>
  </form>
</section>
