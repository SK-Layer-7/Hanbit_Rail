<?php // 회원 검색. 변수: $filter(q/status/role/page), $items(행 배열), $total(숫자 또는 null) ?>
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
      <td><?= admin_e($m['status']) ?></td>
      <td><?= admin_e($m['role']) ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>

<?php admin_todo([
    '회원 검색 (pages/members.php)',
    '페이지 넘김',
    '이용 정지(SUSPENDED) 값은 db/migrations/002_admin_draft.sql 적용 후 사용 가능',
]); ?>
