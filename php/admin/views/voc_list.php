<?php
// 문의 목록. 변수: $filter(status/kind/q/page), $items(행 배열), $counts(wait/done/all), $pages, $total
$statusLabels = ['wait' => '답변 대기', 'done' => '답변 완료', 'all' => '전체'];
$pages = $pages ?? 1;
$listUrl = static fn(array $over): string => admin_url('/voc') . '?' . http_build_query(
    $over + ['status' => $filter['status'], 'kind' => $filter['kind'], 'q' => $filter['q']]);
?>
<nav class="tabs" aria-label="처리 상태">
<?php foreach ($statusLabels as $value => $label): ?>
  <a href="<?= admin_e($listUrl(['status' => $value])) ?>"<?= $filter['status'] === $value ? ' class="on" aria-current="page"' : '' ?>><?= admin_e($label) ?> <span class="n"><?= admin_e($counts[$value] ?? 0) ?></span></a>
<?php endforeach; ?>
</nav>

<form class="filters" method="get" action="<?= admin_e(admin_url('/voc')) ?>">
  <input type="hidden" name="status" value="<?= admin_e($filter['status']) ?>">
  <select name="kind" aria-label="유형">
    <option value="">유형 전체</option>
<?php foreach (['칭찬', '불편', '건의', '문의'] as $kind): ?>
    <option<?= $filter['kind'] === $kind ? ' selected' : '' ?>><?= admin_e($kind) ?></option>
<?php endforeach; ?>
  </select>
  <input name="q" value="<?= admin_e($filter['q']) ?>" placeholder="접수번호, 제목, 내용, 작성자" maxlength="50" aria-label="검색어">
  <button class="btn">검색</button>
<?php if ($filter['kind'] !== '' || $filter['q'] !== ''): ?>
  <a class="btn ghost" href="<?= admin_e(admin_url('/voc') . '?' . http_build_query(['status' => $filter['status']])) ?>">조건 지우기</a>
<?php endif; ?>
</form>

<p class="muted count"><?= admin_e($statusLabels[$filter['status']]) ?> <?= admin_e($total ?? count($items)) ?>건</p>

<table class="list">
  <thead>
    <tr><th>상태</th><th>유형</th><th>제목</th><th>작성자</th><th>접수일시</th><th>답변</th></tr>
  </thead>
  <tbody>
<?php if (!$items): ?>
    <tr><td colspan="6" class="empty"><?= $filter['status'] === 'wait' ? '답변을 기다리는 문의가 없어요.' : '표시할 문의가 없어요.' ?></td></tr>
<?php endif; ?>
<?php foreach ($items as $x): ?>
<?php $href = admin_url('/voc/' . rawurlencode($x['no'])); ?>
    <tr>
      <td><span class="badge <?= $x['answered'] ? 'done' : 'wait' ?>"><?= $x['answered'] ? '답변 완료' : '답변 대기' ?></span></td>
      <td><span class="badge kind"><?= admin_e($x['kind'] ?? '—') ?></span></td>
      <td class="main"><a href="<?= admin_e($href) ?>"><?= admin_e($x['title']) ?></a><small><?= admin_e($x['no']) ?></small></td>
      <td><?= admin_e($x['name'] ?? '—') ?><small><?= admin_e($x['member'] ?? '비회원') ?></small></td>
      <td><?= admin_e($x['at']) ?></td>
      <td><?php if ($x['answered']): ?><?= admin_e($x['repliedAt'] ?? '') ?><small><?= admin_e($x['repliedBy'] ?? '') ?></small><?php else: ?><a class="btn sm" href="<?= admin_e($href) ?>">답변하기</a><?php endif; ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>

<?php if ($pages > 1): ?>
<nav class="pager">
<?php if ($filter['page'] > 1): ?>
  <a class="btn ghost" href="<?= admin_e($listUrl(['page' => $filter['page'] - 1])) ?>">← 이전</a>
<?php endif; ?>
  <span><?= admin_e($filter['page']) ?> / <?= admin_e($pages) ?></span>
<?php if ($filter['page'] < $pages): ?>
  <a class="btn ghost" href="<?= admin_e($listUrl(['page' => $filter['page'] + 1])) ?>">다음 →</a>
<?php endif; ?>
</nav>
<?php endif; ?>
