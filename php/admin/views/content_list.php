<?php // 페이지 내용 — 한 종류의 목록. 변수: $type(faqs/lost/travel), $meta(label/table/key), $items(행 배열) ?>
<p><a href="<?= admin_e(admin_url('/content')) ?>">← 종류 선택으로</a></p>

<section class="card">
  <h2><?= admin_e($meta['label']) ?> <small><?= admin_e($meta['table']) ?></small></h2>
<?php if (!$items): ?>
  <p class="empty">표시할 내용이 없어요.</p>
<?php endif; ?>
<?php foreach ($items as $row): ?>
  <form class="row-edit" method="post" action="<?= admin_e(admin_url('/content/' . rawurlencode($type) . '/' . rawurlencode((string) $row[$meta['key']]))) ?>">
    <?= admin_csrf_field() ?>
    <code><?= admin_e($row[$meta['key']]) ?></code>
    <!-- TODO: 종류별 입력칸 (faqs: 분류·질문·답변 / lost: 분류·설명·역·습득일 / travel: 제목·장소·기간·가격·일정) -->
    <button class="btn">저장</button>
  </form>
<?php endforeach; ?>
</section>

<?php admin_todo([
    '목록 조회 (pages/content.php)',
    '종류별 입력칸과 저장 — 추가는 /content/' . $type . '/new 로 POST',
]); ?>
