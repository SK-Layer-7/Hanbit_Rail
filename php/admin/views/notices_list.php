<?php // 공지 목록. 변수: $items(행 배열) ?>
<p class="actions"><a class="btn" href="<?= admin_e(admin_url('/notices/new')) ?>">공지 작성</a></p>

<table class="list">
  <thead>
    <tr><th>번호</th><th>분류</th><th>제목</th><th>게시일</th></tr>
  </thead>
  <tbody>
<?php if (!$items): ?>
    <tr><td colspan="4" class="empty">표시할 공지가 없어요.</td></tr>
<?php endif; ?>
<?php foreach ($items as $n): ?>
    <tr>
      <td><?= admin_e($n['notice_id']) ?></td>
      <td><?= admin_e($n['category']) ?></td>
      <td><a href="<?= admin_e(admin_url('/notices/' . rawurlencode((string) $n['notice_id']))) ?>"><?= admin_e($n['title']) ?></a></td>
      <td><?= admin_e($n['posted_on']) ?></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>

<?php admin_todo([
    '공지 목록 조회 (pages/notices.php)',
    '일반 사이트 반영: GET /api/content/notices 구현 + SPA 가 NOTICE 배열 대신 API 사용 (pages/notices.php 머리말 참고)',
]); ?>
