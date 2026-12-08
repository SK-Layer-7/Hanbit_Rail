<?php // 회원 상세 + 관리. 변수: $id(아이디), $member(행), $reservations(행 배열)
$resBadge = ['발권완료' => 'done', '결제대기' => 'wait'];
?>
<p class="crumbs"><a class="back" href="<?= admin_e(admin_url('/members')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a></p>

<?php // 상태·권한은 아래 '관리'의 선택 상자가 현재 값을 보여 주므로 여기에 다시 적지 않는다. ?>
<section class="card">
  <h2 class="voc-title"><?= admin_e($id) ?></h2>
  <table class="kvt">
    <tbody>
      <tr><th scope="row">이름</th><td><?= admin_e($member['name'] ?? '—') ?></td></tr>
      <tr><th scope="row">휴대폰</th><td><?= admin_e($member['phone'] ?? '—') ?></td></tr>
      <tr><th scope="row">이메일</th><td><?= admin_e($member['email'] ?? '—') ?></td></tr>
      <tr><th scope="row">가입일</th><td><?= admin_e($member['joined_on'] ?? '—') ?></td></tr>
      <tr><th scope="row">기부 포인트</th><td><?= admin_e(number_format((int) ($member['donated_points'] ?? 0))) ?>점</td></tr>
    </tbody>
  </table>
</section>

<section class="card">
  <form method="post" action="<?= admin_e(admin_url('/members/' . rawurlencode($id) . '/manage')) ?>">
    <?= admin_csrf_field() ?>
    <?php // 제목 옆의 저장 버튼은 아래 선택 상자와 왼쪽 끝을 맞춘다(같은 2칸 격자). ?>
    <div class="kv-head"><h2>관리</h2><div><button class="btn">변경 저장</button></div></div>
    <dl class="kv form">
      <dt><label for="m-status">상태</label></dt>
      <dd>
        <select name="status" id="m-status">
<?php foreach (ADMIN_MEMBER_STATUS_LABELS as $v => $l): ?>
          <option value="<?= admin_e($v) ?>"<?= ($member['status'] ?? '') === $v ? ' selected' : '' ?>><?= admin_e($l) ?></option>
<?php endforeach; ?>
        </select>
      </dd>
      <dt><label for="m-role">권한</label></dt>
      <dd>
        <select name="role" id="m-role">
<?php foreach (ADMIN_MEMBER_ROLE_LABELS as $v => $l): ?>
          <option value="<?= admin_e($v) ?>"<?= ($member['role'] ?? '') === $v ? ' selected' : '' ?>><?= admin_e($l) ?></option>
<?php endforeach; ?>
        </select>
      </dd>
    </dl>
  </form>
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
