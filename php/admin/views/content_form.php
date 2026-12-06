<?php
// 콘텐츠 한 건 추가 / 수정 (같은 화면).
// 변수: $type(faqs/lost/travel), $meta(label/table/key), $row(행, 새로 추가면 null), $extra(cats/stations)
require_once __DIR__ . '/content_fields.php';
$isNew = $row === null;
$listUrl = admin_url('/content/' . rawurlencode($type));
$action = $isNew ? $listUrl . '/new' : $listUrl . '/' . rawurlencode((string) $row[$meta['key']]);
$keyLabel = ['faqs' => '질문 번호', 'lost' => '관리번호', 'travel' => '상품 번호'][$type];
?>
<p class="crumbs"><a class="back" href="<?= admin_e($listUrl) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a></p>

<section class="card narrow">
  <h2 class="voc-title"><?= $isNew ? admin_e($meta['label']) . ' 추가' : admin_e($keyLabel . ' ' . $row[$meta['key']]) ?></h2>
  <form method="post" action="<?= admin_e($action) ?>">
    <?= admin_csrf_field() ?>
<?php admin_content_fields($type, $row, $extra['cats'] ?? [], $extra['stations'] ?? []); ?>
    <div class="form-foot">
      <button class="btn"><?= $isNew ? '추가' : '저장' ?></button>
<?php if (!$isNew): ?>
      <button class="btn danger" form="content-delete">삭제</button>
<?php endif; ?>
    </div>
  </form>
<?php if (!$isNew): ?>
  <form id="content-delete" method="post" action="<?= admin_e($action . '/delete') ?>" onsubmit="return confirm('이 항목을 삭제할까요? 일반 사이트에서도 바로 사라져요.');">
    <?= admin_csrf_field() ?>
  </form>
<?php endif; ?>
</section>
