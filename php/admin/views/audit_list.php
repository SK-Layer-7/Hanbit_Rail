<?php
// 작업 기록. 변수: $filter(action/q/page), $items(행 배열), $total, $pages, $actions(작업 이름 → 표시), $missing(테이블 없음)
$pageUrl = static fn(int $n): string => admin_url('/audit') . '?' . http_build_query(
    ['action' => $filter['action'], 'q' => $filter['q'], 'page' => $n]);
?>
<?php if ($missing): ?>
<p class="flash">작업 기록 테이블(hb_admin_audit)이 없어요. db-server 에서 db/migrations/002_admin.sql 을 적용하면 기록이 쌓이기 시작해요.</p>
<?php endif; ?>

<form class="filters" method="get" action="<?= admin_e(admin_url('/audit')) ?>">
  <select name="action" aria-label="작업 종류">
    <option value="">작업 전체</option>
<?php foreach ($actions as $value => $label): ?>
    <option value="<?= admin_e($value) ?>"<?= $filter['action'] === $value ? ' selected' : '' ?>><?= admin_e($label) ?></option>
<?php endforeach; ?>
  </select>
  <input name="q" value="<?= admin_e($filter['q']) ?>" placeholder="직원 아이디, 대상 번호, IP" maxlength="40" aria-label="검색어">
  <button class="btn">검색</button>
<?php if ($filter['action'] !== '' || $filter['q'] !== ''): ?>
  <a class="btn ghost" href="<?= admin_e(admin_url('/audit')) ?>">조건 지우기</a>
<?php endif; ?>
</form>

<p class="muted count">전체 <?= admin_e($total) ?>건 · 최신순</p>

<table class="list">
  <thead>
    <tr><th>시각</th><th>직원</th><th>작업</th><th>대상</th><th>바꾼 값</th><th>접속 IP</th></tr>
  </thead>
  <tbody>
<?php if (!$items): ?>
    <tr><td colspan="6" class="empty">표시할 작업 기록이 없어요.</td></tr>
<?php endif; ?>
<?php foreach ($items as $x): ?>
    <tr>
      <td><?= admin_e($x['at']) ?></td>
      <td><?= admin_e($x['staff']) ?></td>
      <td><?= admin_e($x['label']) ?><small><?= admin_e($x['action']) ?></small></td>
      <td><?php if ($x['path'] !== null): ?><a href="<?= admin_e(admin_url($x['path'])) ?>"><?= admin_e($x['target']) ?></a><?php else: ?><?= admin_e($x['target']) ?><?php endif; ?><small><?= admin_e($x['type']) ?></small></td>
      <td><?php if ($x['detail'] !== ''): ?><code class="detail"><?= admin_e($x['detail']) ?></code><?php else: ?><span class="muted">—</span><?php endif; ?></td>
      <td><?= admin_e($x['ip'] ?? '—') ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>

<?php if ($pages > 1): ?>
<nav class="pager">
<?php if ($filter['page'] > 1): ?>
  <a class="btn ghost" href="<?= admin_e($pageUrl($filter['page'] - 1)) ?>">← 이전</a>
<?php endif; ?>
  <span><?= admin_e($filter['page']) ?> / <?= admin_e($pages) ?></span>
<?php if ($filter['page'] < $pages): ?>
  <a class="btn ghost" href="<?= admin_e($pageUrl($filter['page'] + 1)) ?>">다음 →</a>
<?php endif; ?>
</nav>
<?php endif; ?>

<p class="muted">※ 기록은 읽기 전용이에요. 같은 내용이 접근 로그(Splunk)에도 <code>admin_action</code> · <code>admin_target</code> 필드로 남아요.</p>
