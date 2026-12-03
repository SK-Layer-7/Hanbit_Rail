<?php // 문의 상세 + 답변. 변수: $no(접수번호), $voc(행 또는 null) ?>
<p><a href="<?= admin_e(admin_url('/voc')) ?>">← 목록으로</a></p>

<section class="card">
  <h2>접수 내용 <small><?= admin_e($no) ?></small></h2>
  <dl class="kv">
    <dt>유형</dt><dd><?= admin_e($voc['kind'] ?? '—') ?></dd>
    <dt>제목</dt><dd><?= admin_e($voc['title'] ?? '—') ?></dd>
    <dt>작성자</dt><dd><?= admin_e($voc['name'] ?? '—') ?><?= !empty($voc['member']) ? ' (' . admin_e($voc['member']) . ')' : '' ?></dd>
    <dt>접수일</dt><dd><?= admin_e($voc['at'] ?? '—') ?></dd>
    <dt>상태</dt><dd><?= admin_e($voc['status'] ?? '—') ?></dd>
  </dl>
  <div class="body"><?= nl2br(admin_e($voc['body'] ?? '')) ?></div>
</section>

<section class="card">
  <h2>답변<?= !empty($voc['repliedAt']) ? ' <small>' . admin_e($voc['repliedAt']) . ($voc['repliedBy'] ? ' · ' . admin_e($voc['repliedBy']) : '') . '</small>' : '' ?></h2>
  <form method="post" action="<?= admin_e(admin_url('/voc/' . rawurlencode($no) . '/reply')) ?>">
    <?= admin_csrf_field() ?>
    <textarea name="reply" rows="8" maxlength="2000" required><?= admin_e($voc['reply'] ?? '') ?></textarea>
    <button class="btn">답변 등록</button>
  </form>
</section>
