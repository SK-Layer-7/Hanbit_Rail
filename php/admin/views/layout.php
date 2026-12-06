<?php
// 공통 틀. admin_render() 가 불러 쓴다. 본문은 $viewFile 이 채운다.
// 쓸 수 있는 변수: $title, $active, $staff, $bare, $viewFile + 각 페이지가 넘긴 값.
$flash = admin_flash_take();
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= admin_e($title) ?> · 한빛철도 관리자</title>
<link rel="stylesheet" href="<?= admin_e(admin_asset('admin.css')) ?>">
</head>
<?php if ($bare): ?>
<body class="bare">
<main class="bare-main">
<?php if ($flash !== null): ?>
  <p class="flash"><?= admin_e($flash) ?></p>
<?php endif; ?>
<?php require $viewFile; ?>
</main>
</body>
<?php else: ?>
<body>
<aside class="side">
  <a class="brand" href="<?= admin_e(admin_url('/')) ?>">한빛철도 <span>관리자</span></a>
  <nav>
<?php foreach (ADMIN_MENU as $menuKey => [$menuLabel, $menuPath]): ?>
    <a href="<?= admin_e(admin_url($menuPath)) ?>"<?= $menuKey === $active ? ' class="on"' : '' ?>><?= admin_e($menuLabel) ?></a>
<?php endforeach; ?>
  </nav>
  <a class="to-site" href="<?= admin_e(admin_site_url()) ?>">일반 사이트로 이동</a>
</aside>
<div class="wrap">
  <header class="top">
    <h1><?= admin_e($title) ?></h1>
    <form method="post" action="<?= admin_e(admin_url('/logout')) ?>">
      <?= admin_csrf_field() ?>
      <span class="who"><?= admin_e($staff['name'] ?? '') ?> (<?= admin_e($staff['member_id'] ?? '') ?>)</span>
      <button class="btn ghost">로그아웃</button>
    </form>
  </header>
  <main>
<?php require $viewFile; ?>
  </main>
</div>
<?php if ($flash !== null): ?>
<?php // 처리 결과 알림: 화면 가운데에 잠깐 떴다가 사라진다(자리를 차지하지 않는다). ?>
<div class="toast" role="status"><?= admin_e($flash) ?></div>
<?php endif; ?>
<script>
// 페이지 번호를 눌러 옮겨도 보고 있던 화면 위치를 유지한다.
(function () {
  var KEY = 'admin_scroll';
  try {
    var y = sessionStorage.getItem(KEY);
    if (y !== null) { sessionStorage.removeItem(KEY); window.scrollTo(0, parseInt(y, 10) || 0); }
    document.addEventListener('click', function (e) {
      var a = e.target.closest ? e.target.closest('.pager a') : null;
      if (a) sessionStorage.setItem(KEY, String(window.scrollY));
    });
  } catch (err) {}
})();
</script>
</body>
<?php endif; ?>
</html>
