<?php // 회원 상세 + 관리. 변수: $id(아이디), $member(행), $reservations(행 배열)
$resBadge = ['발권완료' => 'done', '결제대기' => 'wait'];
?>
<p class="crumbs"><a href="<?= admin_e(admin_url('/members')) ?>">← 목록으로</a></p>

<section class="card">
  <div class="voc-head">
    <?= admin_member_status_badge($member['status'] ?? '') ?>
    <?= admin_member_role_badge($member['role'] ?? '') ?>
    <span class="muted"><?= admin_e($id) ?></span>
  </div>
  <h2 class="voc-title"><?= admin_e($member['name'] ?? '—') ?></h2>
  <dl class="meta last">
    <div><dt>휴대폰</dt><dd><?= admin_e($member['phone'] ?? '—') ?></dd></div>
    <div><dt>이메일</dt><dd><?= admin_e($member['email'] ?? '—') ?></dd></div>
    <div><dt>가입일</dt><dd><?= admin_e($member['joined_on'] ?? '—') ?></dd></div>
    <div><dt>기부 포인트</dt><dd><?= admin_e(number_format((int) ($member['donated_points'] ?? 0))) ?>점</dd></div>
  </dl>
</section>

<section class="card">
  <h2>관리</h2>
  <div class="manage">
    <form class="inline" method="post" action="<?= admin_e(admin_url('/members/' . rawurlencode($id) . '/status')) ?>">
      <?= admin_csrf_field() ?>
      <label>상태
        <select name="status">
<?php foreach (ADMIN_MEMBER_STATUS_LABELS as $v => $l): ?>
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
<?php foreach (ADMIN_MEMBER_ROLE_LABELS as $v => $l): ?>
          <option value="<?= admin_e($v) ?>"<?= ($member['role'] ?? '') === $v ? ' selected' : '' ?>><?= admin_e($l) ?></option>
<?php endforeach; ?>
        </select>
      </label>
      <button class="btn">권한 변경</button>
    </form>
  </div>
  <p class="muted hint" style="margin:12px 0 0">이용 정지나 탈퇴로 바꾸면 그 회원은 바로 로그인할 수 없어요. 직원은 이 관리자 페이지에 들어올 수 있어요.</p>
</section>

<section class="card">
  <h2>최근 예약 <small>최근 10건</small></h2>
  <table class="list fixed">
    <thead>
      <tr><th>예약번호</th><th>상태</th><th>결제 금액</th><th>예약일시</th></tr>
    </thead>
    <tbody>
<?php if (!$reservations): ?>
      <tr><td colspan="4" class="empty">표시할 예약이 없어요.</td></tr>
<?php endif; ?>
<?php foreach ($reservations as $r): ?>
      <tr>
        <td><?= admin_e($r['reservation_id']) ?></td>
        <td><span class="badge <?= $resBadge[$r['status']] ?? '' ?>"><?= admin_e($r['status']) ?></span></td>
        <td><?= admin_e(number_format((int) $r['total_amount'])) ?>원</td>
        <td><?= admin_e($r['created_at']) ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</section>
