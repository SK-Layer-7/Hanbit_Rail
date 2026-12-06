<?php
// 공지 작성 / 수정 (같은 화면). 변수: $notice(행, 새 글이면 null), $categories(분류 목록)
$isNew = $notice === null;
$action = $isNew ? admin_url('/notices') : admin_url('/notices/' . rawurlencode((string) $notice['notice_id']));
?>
<p class="crumbs"><a class="back" href="<?= admin_e(admin_url('/notices')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a></p>

<section class="card">
<?php if (!$isNew): ?>
  <p class="muted hint" style="margin-top:0">공지 <?= admin_e($notice['notice_id']) ?>번 · 작성 <?= admin_e($notice['author_id'] ?? '—') ?> · 마지막 수정 <?= admin_e($notice['updated_at'] ?? '—') ?></p>
<?php endif; ?>
  <form method="post" action="<?= admin_e($action) ?>">
    <?= admin_csrf_field() ?>
    <label>분류
      <select name="category">
<?php foreach ($categories as $c): ?>
        <option<?= ($notice['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
      </select>
    </label>
    <label>제목
      <input name="title" value="<?= admin_e($notice['title'] ?? '') ?>" maxlength="200" required>
    </label>
    <label>게시일
      <input name="posted_on" type="date" value="<?= admin_e($notice['posted_on'] ?? '') ?>" required>
    </label>
    <label>내용
      <textarea name="body" rows="12" required><?= admin_e($notice['body'] ?? '') ?></textarea>
    </label>
    <button class="btn"><?= $isNew ? '등록' : '수정' ?></button>
  </form>
</section>

<?php if (!$isNew): ?>
<section class="card">
  <form method="post" action="<?= admin_e($action . '/delete') ?>" onsubmit="return confirm('이 공지를 삭제할까요?');">
    <?= admin_csrf_field() ?>
    <button class="btn danger">이 공지 삭제</button>
  </form>
</section>
<?php endif; ?>

