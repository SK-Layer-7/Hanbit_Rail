<?php
// 분류 관리. 변수: $kind(notice/faq/lost), $meta(label/noun/table/list), $items([name, used]), $missing(테이블 없음), $max(이름 최대 길이)
$base = admin_url('/categories/' . rawurlencode($kind));
$noun = $meta['noun'];
?>
<p class="crumbs"><a class="back" href="<?= admin_e(admin_url($meta['list'])) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a></p>

<?php if ($missing): ?>
<section class="card panel">
  <p class="empty">분류 테이블(hb_categories)이 아직 없어요. db-server 에서 db/migrations/005_categories.sql 을 적용하면 여기서 <?= admin_e($noun) ?>을(를) 관리할 수 있어요.</p>
</section>
<?php else: ?>
<section class="card panel wide">
  <div class="panel-head">
    <h2><?= admin_e($meta['label']) ?> <?= admin_e($noun) ?> 관리</h2>
    <form class="cat-add frm-inline" method="post" action="<?= admin_e($base) ?>" novalidate>
      <?= admin_csrf_field() ?>
      <input name="name" maxlength="<?= admin_e($max) ?>" placeholder="새 <?= admin_e($noun) ?> 이름" data-need="<?= admin_e($noun) ?> 이름을 입력해 주세요." aria-label="새 <?= admin_e($noun) ?> 이름">
      <button class="btn ic"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>추가</button>
    </form>
  </div>

  <table class="list fixed t-cats">
    <thead><tr><th aria-label="이름 변경"></th><th><?= admin_e($noun) ?> 이름</th><th class="num">사용 중인 글</th><th class="mid">삭제</th></tr></thead>
    <tbody>
<?php foreach ($items as $c): ?>
<?php $used = (int) $c['used']; ?>
      <tr>
        <?php // 이름 변경 버튼은 제목 없는 맨 앞 열에 둔다 → '분류 이름' 제목과 이름이 같은 세로 줄에 선다. ?>
        <td><button type="button" class="btn ghost sm" data-rename="<?= admin_e($c['name']) ?>">이름 변경</button></td>
        <td><strong class="cat-name"><?= admin_e($c['name']) ?></strong></td>
        <td class="num"><?= $used > 0 ? admin_e(number_format($used)) . '건' : '<span class="muted">없음</span>' ?></td>
        <td class="mid">
          <?php // 글이 쓰고 있는 분류는 지울 수 없다 → 버튼은 두되 누를 수 없게 한다(서버도 다시 막는다). ?>
          <form method="post" action="<?= admin_e($base . '/delete') ?>" data-confirm="'<?= admin_e($c['name']) ?>' <?= admin_e($noun) ?>, 삭제할까요?">
            <?= admin_csrf_field() ?>
            <input type="hidden" name="name" value="<?= admin_e($c['name']) ?>">
            <button class="btn danger sm"<?= $used > 0 ? ' disabled' : '' ?>>삭제</button>
          </form>
        </td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>

<?php if (!$missing): ?>
<?php // 이름 변경 창: 표의 '이름 변경' 버튼이 연다. 취소하면 아무것도 바뀌지 않는다. ?>
<dialog id="cat-rename" class="modal">
  <form method="post" action="<?= admin_e($base . '/rename') ?>" novalidate>
    <?= admin_csrf_field() ?>
    <input type="hidden" name="old" value="">
    <h3><?= admin_e($noun) ?> 이름 변경</h3>
    <?php // 알림은 띄우지 않는다: 이름이 비었거나 그대로면 '수정' 버튼이 눌리지 않는다(서버도 다시 확인). ?>
    <input name="name" maxlength="<?= admin_e($max) ?>" aria-label="새 <?= admin_e($noun) ?> 이름">
    <div class="modal-foot">
      <button type="button" class="btn ghost" data-close>취소</button>
      <button class="btn" data-ok>수정</button>
    </div>
  </form>
</dialog>
<script>
(function () {
  var dlg = document.getElementById('cat-rename');
  if (!dlg || !dlg.showModal) return;
  var input = dlg.querySelector('input[name=name]'), old = dlg.querySelector('input[name=old]'), ok = dlg.querySelector('[data-ok]');
  var sync = function () { var v = input.value.trim(); ok.disabled = v === '' || v === old.value; };
  input.addEventListener('input', sync);
  document.addEventListener('click', function (e) {
    var open = e.target.closest ? e.target.closest('[data-rename]') : null;
    if (open) {
      var name = open.getAttribute('data-rename');
      old.value = name;
      input.value = name;
      sync();
      dlg.showModal();
      input.focus();
      input.select();
      return;
    }
    if (e.target.closest && e.target.closest('[data-close]')) dlg.close();
    if (e.target === dlg) dlg.close();            // 창 바깥(어두운 부분)을 눌러도 닫힌다
  });
})();
</script>
<?php endif; ?>
