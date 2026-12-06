<?php
// 콘텐츠 관리 — 한 종류의 목록/편집.
// 변수: $type(faqs/lost/travel), $meta(label/table/key), $items(행 배열), $extra(cats/stations 등)
$cats = $extra['cats'] ?? [];
$stations = $extra['stations'] ?? [];

require_once __DIR__ . '/content_fields.php';
$fields = static function (string $type, ?array $row) use ($cats, $stations): void {
    admin_content_fields($type, $row, $cats, $stations);
};
?>
<p class="crumbs"><a class="back" href="<?= admin_e(admin_url('/content')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a>
  <a class="btn add" href="<?= admin_e(admin_url('/content/' . rawurlencode($type) . '/new')) ?>"><?php if ($type === 'faqs'): ?><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg><?= admin_e($meta['label']) ?><?php else: ?><?= admin_e($meta['label']) ?> 추가<?php endif; ?></a>
</p>

<section class="card">
  <h2><?= admin_e($meta['label']) ?> <small><?= admin_e($meta['table']) ?></small></h2>
<?php if (!$items): ?>
  <p class="empty">표시할 내용이 없어요.</p>
<?php endif; ?>
<?php foreach ($items as $row): ?>
  <form class="row-edit" method="post" action="<?= admin_e(admin_url('/content/' . rawurlencode($type) . '/' . rawurlencode((string) $row[$meta['key']]))) ?>">
    <?= admin_csrf_field() ?>
    <code><?= admin_e($row[$meta['key']]) ?></code>
    <?php $fields($type, $row); ?>
    <button class="btn">저장</button>
  </form>
<?php endforeach; ?>
</section>
