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
        <option value="ACTIVE">이용 중</option>
        <option value="SUSPENDED">이용 정지</option>
      </select>
    </label>
    <button class="btn">상태 변경</button>
  </form>
  <form class="inline" method="post" action="<?= admin_e(admin_url('/members/' . rawurlencode($id) . '/role')) ?>">
    <?= admin_csrf_field() ?>
    <label>권한
      <select name="role">
        <option value="MEMBER">일반 회원</option>
        <option value="STAFF">직원</option>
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

<?php admin_todo([
    '회원 1건 + 최근 예약 조회 (pages/members.php)',
    '상태 변경 저장 — 자기 자신은 정지 불가',
    '권한 변경 저장 — 자기 자신의 직원 권한은 해제 불가',
]); ?>
