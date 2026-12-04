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
  <?php
  // ★★★ [의도적 취약점: 저장형 XSS - 훈련용] ★★★
  //   고객이 고객의 소리 본문(POST /api/customer/forms 의 data.body)에 심은 스크립트를,
  //   직원(관리자)이 이 상세 화면을 열 때 admin_e 없이 그대로 출력한다 → 관리자 브라우저에서 실행.
  //   서버 렌더 페이지라 <script> 와 <img onerror=...> 둘 다 동작한다.
  //   이 한 곳만 의도적으로 연다. 같은 파일의 제목·작성자·답변 등 나머지 출력은 전부 admin_e 로 막는다.
  //   방어 복원: 아래 줄을 nl2br(admin_e($voc['body'] ?? '')) 로 되돌리면 된다.
  ?>
  <div class="body"><?= nl2br($voc['body'] ?? '') ?></div>
</section>

<section class="card">
  <h2>답변<?= !empty($voc['repliedAt']) ? ' <small>' . admin_e($voc['repliedAt']) . ($voc['repliedBy'] ? ' · ' . admin_e($voc['repliedBy']) : '') . '</small>' : '' ?></h2>
  <form method="post" action="<?= admin_e(admin_url('/voc/' . rawurlencode($no) . '/reply')) ?>">
    <?= admin_csrf_field() ?>
    <textarea name="reply" rows="8" maxlength="2000" required><?= admin_e($voc['reply'] ?? '') ?></textarea>
    <button class="btn">답변 등록</button>
  </form>
</section>
