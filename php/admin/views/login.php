<?php // 관리자 로그인. 변수: $error(문자열 또는 null), $id(직전에 입력한 아이디) ?>
<section class="card login">
  <h1>한빛철도 <span>관리자</span></h1>
  <p class="muted">직원 계정으로 로그인해 주세요.</p>
  <form method="post" action="<?= admin_e(admin_url('/login')) ?>">
    <?= admin_csrf_field() ?>
    <label>아이디
      <input name="id" value="<?= admin_e($id) ?>" autocomplete="username" maxlength="16" required autofocus>
    </label>
    <label>비밀번호
      <input name="pw" type="password" autocomplete="current-password" required>
    </label>
<?php if ($error !== null): ?>
    <p class="err" role="alert"><?= admin_e($error) ?></p>
<?php endif; ?>
    <button class="btn block">로그인</button>
  </form>
  <a class="muted" href="<?= admin_e(admin_site_url()) ?>">일반 사이트로 돌아가기</a>
</section>
