<?php // 오류 화면. 변수: $status(숫자), $message ?>
<section class="card login">
  <h1><?= admin_e($status) ?></h1>
  <p><?= admin_e($message) ?></p>
  <p>
    <a class="btn" href="<?= admin_e(admin_url('/')) ?>">관리자 홈</a>
    <a class="btn ghost" href="<?= admin_e(admin_site_url()) ?>">일반 사이트</a>
  </p>
<?php if ($status === 403): ?>
  <form method="post" action="<?= admin_e(admin_url('/logout')) ?>">
    <?= admin_csrf_field() ?>
    <button class="btn ghost">다른 계정으로 로그인</button>
  </form>
<?php endif; ?>
</section>
