<?php // 회원 검색. 변수: $filter(q/status/role/page), $items(행 배열), $total, $pages
$pages = $pages ?? 1;
$pageUrl = static fn(int $n): string => admin_url('/members') . '?' . http_build_query(
    ['q' => $filter['q'], 'status' => $filter['status'], 'role' => $filter['role'], 'page' => $n]);
?>
<form class="filters" method="get" action="<?= admin_e(admin_url('/members')) ?>">
  <input name="q" value="<?= admin_e($filter['q']) ?>" placeholder="아이디, 이름, 휴대폰, 이메일" maxlength="50">
  <select name="status">
    <option value="">상태 전체</option>
<?php foreach (['ACTIVE' => '이용 중', 'SUSPENDED' => '이용 정지', 'WITHDRAWN' => '탈퇴'] as $value => $label): ?>
    <option value="<?= admin_e($value) ?>"<?= $filter['status'] === $value ? ' selected' : '' ?>><?= admin_e($label) ?></option>
<?php endforeach; ?>
  </select>
  <select name="role">
    <option value="">권한 전체</option>
<?php foreach (['MEMBER' => '일반 회원', 'STAFF' => '직원'] as $value => $label): ?>
    <option value="<?= admin_e($value) ?>"<?= $filter['role'] === $value ? ' selected' : '' ?>><?= admin_e($label) ?></option>
<?php endforeach; ?>
  </select>
  <button class="btn">검색</button>
</form>

<table class="list">
  <thead>
    <tr><th>아이디</th><th>이름</th><th>휴대폰</th><th>이메일</th><th>가입일</th><th>상태</th><th>권한</th></tr>
  </thead>
  <tbody>
<?php if (!$items): ?>
    <tr><td colspan="7" class="empty">표시할 회원이 없어요.</td></tr>
<?php endif; ?>
<?php foreach ($items as $m): ?>
    <tr>
      <td><a href="<?= admin_e(admin_url('/members/' . rawurlencode($m['member_id']))) ?>"><?= admin_e($m['member_id']) ?></a></td>
      <td><?= admin_e($m['name']) ?></td>
      <td><?= admin_e($m['phone']) ?></td>
      <td><?= admin_e($m['email']) ?></td>
      <td><?= admin_e($m['joined_on']) ?></td>
      <td><span class="badge <?= ['ACTIVE' => 'done', 'SUSPENDED' => 'off'][$m['status']] ?? '' ?>"><?= admin_e(['ACTIVE' => '이용 중', 'SUSPENDED' => '이용 정지', 'WITHDRAWN' => '탈퇴'][$m['status']] ?? $m['status']) ?></span></td>
      <td><?= admin_e($m['role']) ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>

<?php if (($total ?? 0) > 0): ?>
<p class="muted">전체 <?= admin_e($total) ?>명</p>
<?php endif; ?>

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
