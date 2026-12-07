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
<?php // 삭제 확인 창: data-confirm="문구" 가 달린 폼을 보내기 전에 띄운다(브라우저 기본 확인 창을 쓰지 않는다). ?>
<dialog id="ask" class="modal">
  <p></p>
  <div class="modal-foot">
    <button type="button" class="btn ghost" data-no>취소</button>
    <button type="button" class="btn danger" data-yes>삭제</button>
  </div>
</dialog>
<?php if ($flash !== null): ?>
<?php // 처리 결과 알림: 화면 가운데에 잠깐 떴다가 사라진다(자리를 차지하지 않는다). ?>
<div class="toast" role="status"><?= admin_e($flash) ?></div>
<?php endif; ?>
<script src="<?= admin_e(admin_asset('md.js')) ?>"></script>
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
// 글 작성·수정 화면: 빠진 입력이 있으면 저장하지 않고 화면 가운데에 알림을 띄운다.
//   입력칸의 data-need 에 적힌 문구가 알림으로 나온다(선택 상자의 첫 안내 항목은 값이 비어 있어 여기에 걸린다).
document.addEventListener('submit', function (e) {
  var f = e.target;
  if (!f.querySelectorAll) return;
  var els = f.querySelectorAll('[data-need]');
  for (var i = 0; i < els.length; i++) {
    if (String(els[i].value).trim() === '') {
      e.preventDefault();
      // 미리보기 중이면 입력칸이 숨어 있다 → Markdown 입력으로 돌려놓고 커서를 준다.
      var ed = els[i].closest('.md-edit');
      if (ed && els[i].hidden) ed.querySelector('[data-md-tab=raw]').click();
      var old = document.querySelector('.toast');
      if (old) old.remove();
      var t = document.createElement('div');
      t.className = 'toast';
      t.setAttribute('role', 'alert');
      t.textContent = els[i].getAttribute('data-need');
      // 창(dialog)이 열려 있으면 그 안에 넣어야 창 위에 보인다.
      (document.querySelector('dialog[open]') || document.body).appendChild(t);
      els[i].focus();
      return;
    }
  }
}, true);
// data-confirm 이 달린 폼(삭제): 확인 창에서 '삭제'를 눌러야 실제로 보낸다.
(function () {
  var ask = document.getElementById('ask');
  if (!ask || !ask.showModal) return;
  var pending = null;
  document.addEventListener('submit', function (e) {
    var f = e.target, msg = f.getAttribute ? f.getAttribute('data-confirm') : null;
    if (!msg || e.defaultPrevented) return;
    e.preventDefault();
    pending = f;
    ask.querySelector('p').textContent = msg;
    ask.showModal();
    ask.querySelector('[data-no]').focus();
  }, true);
  ask.addEventListener('click', function (e) {
    if (e.target.closest('[data-yes]') && pending) { var f = pending; pending = null; ask.close(); f.submit(); return; }
    if (e.target.closest('[data-no]') || e.target === ask) { pending = null; ask.close(); }
  });
})();
// 마크다운: (1) 저장된 글(data-md-src)을 변환해 그리고, (2) 입력칸(.md-edit)의 [미리보기]/[Markdown]을 바꾼다.
(function () {
  if (!window.hbMarkdown) return;
  var srcs = document.querySelectorAll('[data-md-src]');
  for (var i = 0; i < srcs.length; i++) {
    srcs[i].innerHTML = hbMarkdown(srcs[i].textContent);
    srcs[i].removeAttribute('data-md-src');
  }
  document.addEventListener('click', function (e) {
    var tab = e.target.closest ? e.target.closest('[data-md-tab]') : null;
    if (!tab) return;
    var ed = tab.closest('.md-edit'), ta = ed.querySelector('textarea[data-md]'), view = ed.querySelector('.md-view');
    var show = tab.getAttribute('data-md-tab') === 'view';
    if (show) {
      view.style.minHeight = ta.offsetHeight + 'px';
      view.innerHTML = ta.value.trim() === '' ? '<p class="muted">아직 쓴 내용이 없어요.</p>' : hbMarkdown(ta.value);
    }
    ta.hidden = show;
    view.hidden = !show;
    var tabs = ed.querySelectorAll('[data-md-tab]');
    for (var k = 0; k < tabs.length; k++) tabs[k].classList.toggle('on', tabs[k] === tab);
    if (!show && e.isTrusted) ta.focus();
  });
  // 이미 내용이 있는 글은 미리보기로 시작하고, 새 글(빈 칸)은 Markdown 입력으로 시작한다.
  var eds = document.querySelectorAll('.md-edit');
  for (var j = 0; j < eds.length; j++) {
    if (eds[j].querySelector('textarea[data-md]').value.trim() !== '') eds[j].querySelector('[data-md-tab=view]').click();
  }
})();
</script>
</body>
<?php endif; ?>
</html>
