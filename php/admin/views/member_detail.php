<?php // 회원 상세 + 관리. 변수: $id(아이디), $member(행 또는 null), $reservations(행 배열) ?>
<p><a href="<?= admin_e(admin_url('/members')) ?>">← 목록으로</a></p>

<section class="card">
  <h2>회원 정보 <small><?= admin_e($id) ?></small></h2>
  <dl class="kv">
    <dt>이름</dt><dd><?= admin_e($member['name'] ?? '—') ?></dd>
    <dt>휴대폰</dt><dd><?= admin_e($member['phone'] ?? '—') ?></dd>
    <dt>이메일</dt><dd><?= admin_e($member['email'] ?? '—') ?></dd>
    <dt>가입일</dt><dd><?= admin_e($member['joined_on'] ?? '—') ?></dd>
    <dt>상태</dt><dd><?= admin_e($member['status'] ?? '—') ?></dd>
    <dt>권한</dt><dd><?= admin_e($member['role'] ?? '—') ?></dd>
  </dl>
</section>

<section class="card">
  <h2>관리</h2>
  <form class="inline" method="post" action="<?= admin_e(admin_url('/members/' . rawurlencode($id) . '/status')) ?>">
    <?= admin_csrf_field() ?>
    <label>상태
      <select name="status">
<?php foreach (['ACTIVE' => '이용 중', 'SUSPENDED' => '이용 정지', 'WITHDRAWN' => '탈퇴'] as $v => $l): ?>
        <option value="<?= admin_e($v) ?>"<?= ($member['status'] ?? '') === $v ? ' selected' : '' ?>><?= admin_e($l) ?></option>
<?php endforeach; ?>
      </select>
    </label>
    <button class="btn">상태 변경</button>
  </form>
  <form class="inline" method="post" action="<?= admin_e(admin_url('/members/' . rawurlencode($id) . '/role')) ?>">
    <?= admin_csrf_field() ?>
    <label>권한
      <select name="role">
<?php foreach (['MEMBER' => '일반 회원', 'STAFF' => '직원'] as $v => $l): ?>
        <option value="<?= admin_e($v) ?>"<?= ($member['role'] ?? '') === $v ? ' selected' : '' ?>><?= admin_e($l) ?></option>
<?php endforeach; ?>
      </select>
    </label>
    <button class="btn">권한 변경</button>
  </form>
</section>

<section class="card">
  <h2>최근 예약</h2>
  <table class="list">
    <thead>
      <tr><th>예약번호</th><th>상태</th><th>결제 금액</th><th>예약일</th></tr>
    </thead>
    <tbody>
<?php if (!$reservations): ?>
      <tr><td colspan="4" class="empty">표시할 예약이 없어요.</td></tr>
<?php endif; ?>
<?php foreach ($reservations as $r): ?>
      <tr>
        <td><?= admin_e($r['reservation_id']) ?></td>
        <td><?= admin_e($r['status']) ?></td>
        <td><?= admin_e($r['total_amount']) ?></td>
        <td><?= admin_e($r['created_at']) ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</section>

