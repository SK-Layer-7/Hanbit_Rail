<?php
// 공지 작성 / 수정 (같은 화면). 변수: $notice(행, 새 글이면 null), $categories(분류 목록)
$isNew = $notice === null;
$action = $isNew ? admin_url('/notices') : admin_url('/notices/' . rawurlencode((string) $notice['notice_id']));
?>
<p><a href="<?= admin_e(admin_url('/notices')) ?>">← 목록으로</a></p>

<section class="card">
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
  <form method="post" action="<?= admin_e($action . '/delete') ?>">
    <?= admin_csrf_field() ?>
    <button class="btn danger">이 공지 삭제</button>
  </form>
</section>
<?php endif; ?>

<?php admin_todo([
    $isNew ? '공지 등록 저장 (pages/notices.php 의 admin_page_notice_create)' : '기존 공지 불러오기 + 수정 저장 (pages/notices.php)',
    '삭제 전 확인 단계',
]); ?>
