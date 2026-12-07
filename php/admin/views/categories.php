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
<section class="card panel">
  <div class="panel-head">
    <h2><?= admin_e($meta['label']) ?> <?= admin_e($noun) ?> 관리</h2>
    <form class="cat-add frm-inline" method="post" action="<?= admin_e($base) ?>" novalidate>
      <?= admin_csrf_field() ?>
      <input name="name" maxlength="<?= admin_e($max) ?>" placeholder="새 <?= admin_e($noun) ?> 이름" data-need="<?= admin_e($noun) ?> 이름을 입력해 주세요." aria-label="새 <?= admin_e($noun) ?> 이름">
      <button class="btn ic"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>추가</button>
    </form>
  </div>

  <table class="list fixed t-cats">
    <thead><tr><th><?= admin_e($noun) ?> 이름</th><th>사용 중인 글</th><th>삭제</th></tr></thead>
    <tbody>
<?php foreach ($items as $i => $c): ?>
<?php $used = (int) $c['used']; ?>
      <tr>
        <td>
          <form class="frm-inline" method="post" action="<?= admin_e($base . '/rename') ?>" novalidate>
            <?= admin_csrf_field() ?>
            <input type="hidden" name="old" value="<?= admin_e($c['name']) ?>">
            <input name="name" value="<?= admin_e($c['name']) ?>" maxlength="<?= admin_e($max) ?>" data-need="<?= admin_e($noun) ?> 이름을 입력해 주세요." aria-label="<?= admin_e($noun) ?> 이름">
            <button class="btn ghost sm">이름 변경</button>
          </form>
        </td>
        <td><?= $used > 0 ? admin_e(number_format($used)) . '건' : '<span class="muted">없음</span>' ?></td>
        <td>
<?php if ($used > 0): ?>
          <span class="muted">사용 중이라 삭제할 수 없어요</span>
<?php else: ?>
          <form method="post" action="<?= admin_e($base . '/delete') ?>" onsubmit="return confirm('이 <?= admin_e($noun) ?>을(를) 삭제할까요?');">
            <?= admin_csrf_field() ?>
            <input type="hidden" name="name" value="<?= admin_e($c['name']) ?>">
            <button class="btn danger sm">삭제</button>
          </form>
<?php endif; ?>
        </td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
