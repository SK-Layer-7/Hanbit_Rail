<?php
// 콘텐츠 한 건 추가 / 수정 (같은 화면).
// 변수: $type(faqs/lost/travel), $meta(label/table/key), $row(행, 새로 추가면 null), $extra(cats/stations)
require_once __DIR__ . '/content_fields.php';
$isNew = $row === null;
$listUrl = admin_url('/content/' . rawurlencode($type));
$action = $isNew ? $listUrl . '/new' : $listUrl . '/' . rawurlencode((string) $row[$meta['key']]);
$nameCol = ['faqs' => 'question', 'lost' => 'description', 'travel' => 'title'][$type];
// 수정 화면의 제목: 유실물은 관리번호(물품 이름은 아래 입력칸에서만 본다), 나머지는 글 이름.
$headText = $isNew ? '' : (string) ($type === 'lost' ? $row[$meta['key']] : $row[$nameCol]);
$keyText = $isNew ? '저장하면 자동으로 붙어요' : (string) $row[$meta['key']];
// 작성자(자주 묻는 질문): 새 글은 지금 로그인한 직원, 기존 글은 처음 등록한 직원. 고치는 값이 아니다.
$author = $isNew ? (string) ($staff['member_id'] ?? '') : (string) ($row['author_id'] ?? '—');
?>
<p class="crumbs"><a class="back" href="<?= admin_e($listUrl) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a></p>

<section class="card panel">
  <div class="panel-head">
    <h2><?= $isNew ? admin_e($meta['label']) . ' 추가' : admin_e($headText) ?></h2>
    <div class="acts">
<?php if (!$isNew): ?>
      <button class="btn danger ic" form="content-delete"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.5 4.5h11M6 4.5V3h4v1.5M4 4.5l.6 8.5h6.8l.6-8.5M6.6 7v4M9.4 7v4" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>삭제</button>
<?php endif; ?>
      <button class="btn ic" form="content-form"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8.5l3.2 3.2L13 5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg><?= $isNew ? '등록' : '저장' ?></button>
    </div>
  </div>
  <form id="content-form" class="frm" method="post" novalidate action="<?= admin_e($action) ?>">
    <?= admin_csrf_field() ?>
<?php admin_content_fields($type, $row, $extra['cats'] ?? [], $extra['stations'] ?? [], $keyText, $author); ?>
  </form>
<?php if (!$isNew): ?>
  <form id="content-delete" method="post" action="<?= admin_e($action . '/delete') ?>" onsubmit="return confirm('이 항목을 삭제할까요? 일반 사이트에서도 바로 사라져요.');">
    <?= admin_csrf_field() ?>
  </form>
<?php endif; ?>
</section>
