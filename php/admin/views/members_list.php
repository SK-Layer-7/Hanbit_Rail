<?php // 회원 검색. 변수: $filter(q/status/role/page), $items(행 배열), $total, $pages, $summary(all/member/staff)
$pages = $pages ?? 1;
$pageUrl = static fn(int $n): string => admin_url('/members') . '?' . http_build_query(
    ['q' => $filter['q'], 'status' => $filter['status'], 'role' => $filter['role'], 'page' => $n]);
$filtered = $filter['q'] !== '' || $filter['status'] !== '' || $filter['role'] !== '';
// 요약 버튼: 권한만 바꾸고 검색어·상태는 그대로 둔다.
$roleUrl = static function (string $role) use ($filter): string {
    $query = array_filter(['q' => $filter['q'], 'status' => $filter['status'], 'role' => $role],
        static fn($v) => $v !== '');
    return admin_url('/members') . ($query ? '?' . http_build_query($query) : '');
};
?>
<div class="toolbar">
<div class="summary">
  <a href="<?= admin_e($roleUrl('')) ?>"<?= $filter['role'] === '' ? ' class="on"' : '' ?>><span>전체 회원</span><strong><?= admin_e(number_format($summary['all'])) ?></strong>명</a>
  <a href="<?= admin_e($roleUrl('MEMBER')) ?>"<?= $filter['role'] === 'MEMBER' ? ' class="on"' : '' ?>><span>일반 회원</span><strong><?= admin_e(number_format($summary['member'])) ?></strong>명</a>
  <a href="<?= admin_e($roleUrl('STAFF')) ?>"<?= $filter['role'] === 'STAFF' ? ' class="on"' : '' ?>><span>직원</span><strong><?= admin_e(number_format($summary['staff'])) ?></strong>명</a>
</div>

<form class="filters" method="get" action="<?= admin_e(admin_url('/members')) ?>">
  <input name="q" value="<?= admin_e($filter['q']) ?>" placeholder="아이디, 이름, 휴대폰, 이메일" maxlength="50">
  <select name="status">
    <option value="">상태 전체</option>
<?php foreach (['ACTIVE' => '이용 중', 'SUSPENDED' => '이용 정지', 'WITHDRAWN' => '탈퇴'] as $value => $label): ?>
    <option value="<?= admin_e($value) ?>"<?= $filter['status'] === $value ? ' selected' : '' ?>><?= admin_e($label) ?></option>
<?php endforeach; ?>
  </select>
  <?php // 권한은 위의 요약 버튼으로 고른다. 검색해도 고른 권한이 유지되게 숨은 값으로 넘긴다. ?>
  <input type="hidden" name="role" value="<?= admin_e($filter['role']) ?>">
  <button class="btn">검색</button>
</form>
</div>

<?php if ($filtered): ?>
<p class="muted count">검색 결과 <?= admin_e(number_format($total ?? 0)) ?>명</p>
<?php endif; ?>

<table class="list fixed t-members">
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
      <td><?= $m['role'] === 'STAFF' ? '<span class="badge staff">직원</span>' : '일반 회원' ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>

<?= admin_pager($filter['page'], $pages, $pageUrl) ?>
