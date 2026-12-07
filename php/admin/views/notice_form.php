<?php
// 공지 작성 / 수정 (같은 화면). 변수: $notice(행, 새 글이면 null), $categories(분류 목록), $staff(로그인한 직원)
require_once __DIR__ . '/content_fields.php';     // admin_flabel
$isNew = $notice === null;
$action = $isNew ? admin_url('/notices') : admin_url('/notices/' . rawurlencode((string) $notice['notice_id']));
// 작성자와 게시일은 고치는 값이 아니다(입력으로 받지 않는다).
//   작성자: 새 글은 지금 로그인한 직원, 기존 글은 처음 등록한 직원.
//   게시일: 등록한 시각(created_at, 분까지). 한 번이라도 수정한 글은 그 자리에 마지막 수정 시각을 '… (수정)' 으로 보여 준다.
$edited = !$isNew && !empty($notice['updated_at']);
$author = $isNew ? ($staff['member_id'] ?? '') : ($notice['author_id'] ?? '—');
?>
<p class="crumbs"><a class="back" href="<?= admin_e(admin_url('/notices')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a></p>

<section class="card panel">
  <div class="panel-head">
    <h2><?= $isNew ? '공지사항 추가' : admin_e($notice['title']) ?></h2>
    <div class="acts">
<?php if (!$isNew): ?>
      <button class="btn danger ic" form="notice-delete"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 4.5h11M6 4.5V3h4v1.5M4 4.5l.6 8.5h6.8l.6-8.5M6.6 7v4M9.4 7v4" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>삭제</button>
<?php endif; ?>
      <button class="btn ic" form="notice-form"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8.5l3.2 3.2L13 5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg><?= $isNew ? '등록' : '저장' ?></button>
    </div>
  </div>
  <form id="notice-form" class="frm" method="post" novalidate action="<?= admin_e($action) ?>">
    <?= admin_csrf_field() ?>
    <?= admin_flabel('제목', 'f-title') ?>
    <div class="fv wide"><input id="f-title" name="title" placeholder="제목" data-need="제목을 입력해 주세요." value="<?= admin_e($notice['title'] ?? '') ?>" maxlength="200"></div>
    <?= admin_flabel('분류', 'f-category') ?>
    <div class="fv">
      <select id="f-category" name="category" data-need="분류를 선택해 주세요.">
        <option value="">분류</option>
<?php foreach ($categories as $c): ?>
        <option<?= ($notice['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <?= admin_flabel('게시일') ?>
    <div class="fv"><input value="<?= admin_e($edited ? $notice['updated_at'] . ' (수정)' : ($notice['created_at'] ?? date('Y-m-d H:i'))) ?>" readonly tabindex="-1"></div>
    <?= admin_flabel('작성자') ?>
    <div class="fv wide"><input value="<?= admin_e($author) ?>" readonly tabindex="-1"></div>
    <?php // 내용은 마크다운 원문 그대로 저장한다. [미리보기]는 일반 사이트에 보일 모습을 그 자리에서 보여 준다. ?>
    <div class="fv full md-edit"><div class="md-tabs"><button type="button" class="on" data-md-tab="raw">원문</button><button type="button" data-md-tab="view">미리보기</button><span class="muted">마크다운으로 작성해요 · **굵게** · - 목록 · # 제목 · [글자](https://주소)</span></div><textarea name="body" rows="14" data-md data-need="내용을 입력해 주세요." placeholder="공지 내용을 입력하세요."><?= admin_e($notice['body'] ?? '') ?></textarea><div class="md-view md" hidden></div></div>
  </form>
<?php if (!$isNew): ?>
  <form id="notice-delete" method="post" action="<?= admin_e($action . '/delete') ?>" data-confirm="이 공지를 삭제할까요? 일반 사이트에서도 바로 사라져요.">
    <?= admin_csrf_field() ?>
  </form>
<?php endif; ?>
</section>
