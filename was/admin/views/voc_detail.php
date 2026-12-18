<?php
// 문의 상세 + 답변. 변수: $no(접수번호), $voc(행), $waitCount(이 건 외 대기 건수), $nextNo(다음 대기 건 또는 null), $replyMax
$answered = ($voc['reply'] ?? null) !== null && $voc['reply'] !== '';
$replyUrl = admin_url('/voc/' . rawurlencode($no) . '/reply');
?>
<p class="crumbs">
  <a class="back" href="<?= admin_e(admin_url('/voc')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a>
<?php if (!empty($nextNo)): ?>
  <a href="<?= admin_e(admin_url('/voc/' . rawurlencode($nextNo))) ?>">다음 대기 문의 → <span class="muted">(남은 <?= admin_e($waitCount) ?>건)</span></a>
<?php endif; ?>
</p>

<section class="card">
  <div class="voc-head">
    <span class="badge <?= $answered ? 'done' : 'wait' ?>"><?= $answered ? '답변 완료' : '답변 대기' ?></span>
    <span class="badge kind"><?= admin_e($voc['kind'] ?? '—') ?></span>
    <span class="muted"><?= admin_e($no) ?></span>
  </div>
  <h2 class="voc-title"><?= admin_e($voc['title'] ?? '—') ?></h2>
  <dl class="meta">
    <div><dt>작성자</dt><dd><?= admin_e($voc['name'] ?? '—') ?>
<?php if (!empty($voc['member'])): ?>
      <a href="<?= admin_e(admin_url('/members/' . rawurlencode($voc['member']))) ?>">(<?= admin_e($voc['member']) ?>)</a>
<?php else: ?>
      <span class="muted">(비회원)</span>
<?php endif; ?>
    </dd></div>
    <div><dt>이메일</dt><dd><?= admin_e($voc['email'] ?? '—') ?></dd></div>
    <div><dt>휴대폰</dt><dd><?= admin_e(($voc['phone'] ?? '') !== '' ? $voc['phone'] : '—') ?></dd></div>
    <div><dt>접수일시</dt><dd><?= admin_e($voc['at'] ?? '—') ?></dd></div>
  </dl>

  <div class="msg customer">
    <div class="who">고객 문의</div>
    <?php
    // ★★★ [의도적 취약점: 저장형 XSS - 훈련용] ★★★
    //   고객이 고객의 소리 본문(POST /api/customer/forms 의 data.body)에 심은 스크립트를,
    //   직원(관리자)이 이 상세 화면을 열 때 admin_e 없이 그대로 출력한다 → 관리자 브라우저에서 실행.
    //   서버 렌더 페이지라 <script> 와 <img onerror=...> 둘 다 동작한다.
    //   일반 사이트(SPA)에는 본문 1차 인코딩(hanbit_index.html 의 vocGuard)이 있지만,
    //   프록시(Burp)·API 직접 호출로 우회되면 원문이 그대로 저장돼 여기서 실행된다.
    //   이 한 곳만 의도적으로 연다. 같은 파일의 제목·작성자·답변 등 나머지 출력은 전부 admin_e 로 막는다.
    //   방어 복원: 아래 줄을 nl2br(admin_e($voc['body'] ?? '')) 로 되돌리면 된다.
    ?>
    <div class="body"><?= nl2br($voc['body'] ?? '') ?></div>
<?php if (!empty($voc['fileSaved'])): ?>
    <?php // 첨부 파일: 고객이 올린 파일을 /uploads/ 에서 그대로 연다(의도적 업로드 취약점). ?>
    <p class="attach">첨부: <a href="<?= admin_e(($GLOBALS['__admin_base'] ?? '') . '/uploads/' . rawurlencode($voc['fileSaved'])) ?>" target="_blank" rel="noopener noreferrer"><?= admin_e($voc['file'] ?? $voc['fileSaved']) ?></a></p>
<?php endif; ?>
  </div>

<?php if ($answered): ?>
  <div class="msg staff">
    <div class="who">한빛철도 답변 <span class="muted">· <?= admin_e($voc['repliedAt'] ?? '') ?><?= !empty($voc['repliedBy']) ? ' · ' . admin_e($voc['repliedBy']) : '' ?></span></div>
    <?php // 답변은 마크다운 원문이다. 글자로(이스케이프해서) 내보내고, layout.php 의 스크립트가 그 글자를 변환해 그린다. ?>
    <div class="body md" data-md-src><?= admin_e($voc['reply']) ?></div>
  </div>
<?php endif; ?>
</section>

<section class="card">
  <h2><?= $answered ? '답변 수정' : '답변 작성' ?></h2>
  <p class="muted hint"><?= $answered
      ? '수정하면 고객이 보는 답변이 바로 바뀌어요.'
      : '등록하면 고객의 "내 접수 내역"에 답변이 표시되고 상태가 답변 완료로 바뀌어요.' ?></p>
  <form method="post" action="<?= admin_e($replyUrl) ?>">
    <?= admin_csrf_field() ?>
    <div class="md-edit"><div class="md-tabs"><button type="button" class="on" data-md-tab="raw">Markdown</button><button type="button" data-md-tab="view">미리보기</button></div>
    <textarea name="reply" id="reply" data-md rows="8" maxlength="<?= admin_e($replyMax) ?>" data-need="답변 내용을 입력해 주세요."
      placeholder="고객에게 전달할 답변을 입력하세요."
      oninput="document.getElementById('reply-n').textContent=this.value.length"><?= admin_e($voc['reply'] ?? '') ?></textarea>
    <div class="md-view md" hidden></div></div>
    <div class="form-foot">
      <span class="muted"><span id="reply-n"><?= admin_e(mb_strlen((string) ($voc['reply'] ?? ''))) ?></span> / <?= admin_e($replyMax) ?>자</span>
      <button class="btn"><?= $answered ? '답변 수정' : '답변 등록' ?></button>
    </div>
  </form>
</section>
