<?php
// 콘텐츠 관리 — 한 종류의 목록. 제목을 누르면 수정 화면으로 간다.
// 변수: $type(faqs/lost/travel), $meta(label/table/key), $items(행 배열), $total, $page, $pages
$base = admin_url('/content/' . rawurlencode($type));
$editUrl = static fn($id): string => $base . '/' . rawurlencode((string) $id);
$pageUrl = static fn(int $n): string => $base . '?' . http_build_query(['page' => $n]);
?>
<p class="crumbs">
  <a class="back" href="<?= admin_e(admin_url('/content')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 2.5h4.5v4.5h-4.5zM9 2.5h4.5v4.5H9zM2.5 9h4.5v4.5h-4.5zM9 9h4.5v4.5H9z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg>콘텐츠 목록</a>
  <span class="acts">
<?php if ($type === 'faqs' || $type === 'lost'): ?>
    <a class="btn ghost add" href="<?= admin_e(admin_url('/categories/' . ($type === 'faqs' ? 'faq' : 'lost'))) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 3.5v4.2l6 6 4.9-4.9-6-6H3.2a.7.7 0 0 0-.7.7z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><circle cx="5.4" cy="5.9" r="1" fill="currentColor"/></svg><?= $type === 'lost' ? '종류 관리' : '분류 관리' ?></a>
<?php endif; ?>
    <a class="btn add" href="<?= admin_e($base . '/new') ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg><?= admin_e($meta['label']) ?></a>
  </span>
</p>

<?php if ($type === 'faqs'): ?>
<table class="list fixed t-faqs">
  <thead><tr><th>번호</th><th>분류</th><th>질문</th></tr></thead>
  <tbody>
<?php foreach ($items as $x): ?>
    <tr>
      <td><?= admin_e($x['faq_no']) ?></td>
      <td><span class="badge kind"><?= admin_e($x['category']) ?></span></td>
      <td class="main"><a href="<?= admin_e($editUrl($x['faq_no'])) ?>"><?= admin_e($x['question']) ?></a></td>
    </tr>
<?php endforeach; ?>
<?php elseif ($type === 'lost'): ?>
<table class="list fixed t-lost">
  <thead><tr><th>관리번호</th><th>종류</th><th>물품</th><th>습득역</th><th>습득일</th></tr></thead>
  <tbody>
<?php foreach ($items as $x): ?>
    <tr>
      <td><?= admin_e($x['item_id']) ?></td>
      <td><span class="badge kind"><?= admin_e($x['category']) ?></span></td>
      <td class="main"><a href="<?= admin_e($editUrl($x['item_id'])) ?>"><?= admin_e($x['description']) ?></a></td>
      <td><?= admin_e($x['station']) ?></td>
      <td><?= admin_e($x['found_on']) ?></td>
    </tr>
<?php endforeach; ?>
<?php else: ?>
<table class="list fixed t-travel">
  <thead><tr><th>번호</th><th>상품 이름</th><th>여행지</th><th>기간</th><th>가격</th><th>숙박</th></tr></thead>
  <tbody>
<?php foreach ($items as $x): ?>
    <tr>
      <td><?= admin_e($x['pkg_no']) ?></td>
      <td class="main"><a href="<?= admin_e($editUrl($x['pkg_no'])) ?>"><?= admin_e($x['title']) ?></a></td>
      <td><?= admin_e($x['place']) ?></td>
      <td><?= admin_e($x['duration']) ?></td>
      <td><?= admin_e(number_format((int) $x['price'])) ?>원</td>
      <td><?= !empty($x['has_stay']) ? '<span class="badge done">포함</span>' : '<span class="muted">—</span>' ?></td>
    </tr>
<?php endforeach; ?>
<?php endif; ?>
<?php if (!$items): ?>
    <tr><td colspan="6" class="empty">등록된 내용이 없어요. 오른쪽 위의 + 버튼으로 추가해 보세요.</td></tr>
<?php endif; ?>
  </tbody>
</table>

<?= admin_pager($page, $pages, $pageUrl) ?>
