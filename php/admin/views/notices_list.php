<?php // 공지 목록. 변수: $items(행 배열) ?>
<p class="crumbs">
  <a class="back" href="<?= admin_e(admin_url('/content')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a>
  <a class="btn add" href="<?= admin_e(admin_url('/notices/new')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>공지사항</a>
</p>

<table class="list">
  <thead>
    <tr><th>번호</th><th>분류</th><th>제목</th><th>게시일</th><th>작성</th><th>마지막 수정</th></tr>
  </thead>
  <tbody>
<?php if (!$items): ?>
    <tr><td colspan="6" class="empty">표시할 공지가 없어요.</td></tr>
<?php endif; ?>
<?php foreach ($items as $n): ?>
    <tr>
      <td><?= admin_e($n['notice_id']) ?></td>
      <td><span class="badge kind"><?= admin_e($n['category']) ?></span></td>
      <td class="main"><a href="<?= admin_e(admin_url('/notices/' . rawurlencode((string) $n['notice_id']))) ?>"><?= admin_e($n['title']) ?></a></td>
      <td><?= admin_e($n['posted_on']) ?></td>
      <td><?= admin_e($n['author_id'] ?? '—') ?></td>
      <td><?= admin_e($n['updated_at'] ?? '—') ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>
