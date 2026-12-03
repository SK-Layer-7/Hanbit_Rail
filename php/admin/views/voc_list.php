<?php
// 문의 목록. 변수: $filter(status/kind/q/page), $items(행 배열), $counts(wait/done/all), $pages
$statusLabels = ['wait' => '답변 대기', 'done' => '답변 완료', 'all' => '전체'];
$pages = $pages ?? 1;
$pageUrl = static fn(int $n): string => admin_url('/voc') . '?' . http_build_query(
    ['status' => $filter['status'], 'kind' => $filter['kind'], 'q' => $filter['q'], 'page' => $n]);
?>
<form class="filters" method="get" action="<?= admin_e(admin_url('/voc')) ?>">
  <select name="status">
<?php foreach ($statusLabels as $value => $label): ?>
    <option value="<?= admin_e($value) ?>"<?= $filter['status'] === $value ? ' selected' : '' ?>><?= admin_e($label) ?><?= $counts[$value] !== null ? ' (' . admin_e($counts[$value]) . ')' : '' ?></option>
<?php endforeach; ?>
  </select>
  <select name="kind">
    <option value="">유형 전체</option>
<?php foreach (['칭찬', '불편', '건의', '문의'] as $kind): ?>
    <option<?= $filter['kind'] === $kind ? ' selected' : '' ?>><?= admin_e($kind) ?></option>
<?php endforeach; ?>
  </select>
  <input name="q" value="<?= admin_e($filter['q']) ?>" placeholder="접수번호, 제목, 내용, 작성자" maxlength="50">
  <button class="btn">검색</button>
</form>

<table class="list">
  <thead>
    <tr><th>접수번호</th><th>유형</th><th>제목</th><th>작성자</th><th>상태</th><th>접수일</th></tr>
  </thead>
  <tbody>
<?php if (!$items): ?>
    <tr><td colspan="6" class="empty">표시할 문의가 없어요.</td></tr>
<?php endif; ?>
<?php foreach ($items as $x): ?>
    <tr>
      <td><a href="<?= admin_e(admin_url('/voc/' . rawurlencode($x['no']))) ?>"><?= admin_e($x['no']) ?></a></td>
      <td><?= admin_e($x['kind']) ?></td>
      <td><?= admin_e($x['title']) ?></td>
      <td><?= admin_e($x['name']) ?></td>
      <td><?= admin_e($x['status']) ?></td>
      <td><?= admin_e($x['at']) ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>

<?php if ($pages > 1): ?>
<nav class="pager">
<?php if ($filter['page'] > 1): ?>
  <a class="btn" href="<?= admin_e($pageUrl($filter['page'] - 1)) ?>">← 이전</a>
<?php endif; ?>
  <span><?= admin_e($filter['page']) ?> / <?= admin_e($pages) ?></span>
<?php if ($filter['page'] < $pages): ?>
  <a class="btn" href="<?= admin_e($pageUrl($filter['page'] + 1)) ?>">다음 →</a>
<?php endif; ?>
</nav>
<?php endif; ?>
