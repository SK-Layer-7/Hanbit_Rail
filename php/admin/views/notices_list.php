<?php // 공지 목록. 변수: $items(행 배열) ?>
<p class="crumbs">
  <a class="back" href="<?= admin_e(admin_url('/content')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 2.5h4.5v4.5h-4.5zM9 2.5h4.5v4.5H9zM2.5 9h4.5v4.5h-4.5zM9 9h4.5v4.5H9z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg>콘텐츠 목록</a>
  <span class="acts">
    <a class="btn ghost add" href="<?= admin_e(admin_url('/categories/notice')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 3.5v4.2l6 6 4.9-4.9-6-6H3.2a.7.7 0 0 0-.7.7z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><circle cx="5.4" cy="5.9" r="1" fill="currentColor"/></svg>분류 관리</a>
    <a class="btn add" href="<?= admin_e(admin_url('/notices/new')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>공지사항</a>
  </span>
</p>

<table class="list fixed t-notices">
  <thead>
    <tr><th>번호</th><th>분류</th><th>제목</th><th>작성자</th><th>게시일</th></tr>
  </thead>
  <tbody>
<?php if (!$items): ?>
    <tr><td colspan="5" class="empty">표시할 공지가 없어요.</td></tr>
<?php endif; ?>
<?php foreach ($items as $n): ?>
    <tr>
      <td><?= admin_e($n['notice_id']) ?></td>
      <td><span class="badge kind"><?= admin_e($n['category']) ?></span></td>
      <td class="main"><a href="<?= admin_e(admin_url('/notices/' . rawurlencode((string) $n['notice_id']))) ?>"><?= admin_e($n['title']) ?></a></td>
      <td><?= admin_e($n['author_id'] ?? '—') ?></td>
      <td><?php if (!empty($n['updated_at'])): ?><?= admin_e($n['updated_at']) ?> <span class="muted">(수정)</span><?php else: ?><?= admin_e($n['created_at']) ?><?php endif; ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>
