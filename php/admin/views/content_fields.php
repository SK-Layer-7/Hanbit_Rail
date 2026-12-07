<?php
// 콘텐츠 한 건의 입력칸(종류별). 추가·수정 화면(content_form.php)이 쓴다.
//   admin_content_fields('faqs', $row, $cats, $stations, $keyText);   $row 가 null 이면 추가용 빈 칸.
// 줄 구성은 공지 작성 화면(notice_form.php)과 같다: 이름 칸 | 입력 칸 (좁은 항목은 한 줄에 둘).
// 번호는 서버가 자동으로 붙인다(유실물 관리번호는 수정 화면의 제목에만 나온다). 작성자는 읽기 전용.
// 꼭 넣어야 하는 칸에는 data-need="빠졌을 때 띄울 문구" 를 단다(layout.php 의 스크립트가 저장 전에 확인하고,
// 서버(pages/content.php)도 같은 문구로 다시 확인한다). 분류류 선택 상자의 첫 항목은 값이 빈 안내 항목(칸 이름, 흐린 색)이고, 그대로 저장하면 알림이 뜬다.

/** 이름 칸. 글자를 칸 폭에 고르게 편다. (필수 표시는 하지 않는다 — 빠진 입력은 저장할 때 알림으로 알려 준다) */
function admin_flabel(string $text, string $for = ''): string {
    // 글자를 하나씩 나눠 담아 칸 양 끝에 맞춰 편다(제 목, 작 성 자 처럼).
    $chars = '';
    foreach (mb_str_split($text) as $ch) {
        $chars .= '<b>' . admin_e($ch) . '</b>';
    }
    return '<label class="fl"' . ($for !== '' ? ' for="' . admin_e($for) . '"' : '') . ' aria-label="' . admin_e($text) . '"><span>'
        . $chars . '</span></label>';
}

function admin_content_fields(string $type, ?array $row, array $cats, array $stations, string $keyText, string $author): void {
    switch ($type) {
        case 'faqs':
            ?>
    <?= admin_flabel('질문', 'f-question') ?>
    <div class="fv wide"><input id="f-question" name="question" placeholder="질문" data-need="질문을 입력해 주세요." maxlength="300" value="<?= admin_e($row['question'] ?? '') ?>"></div>
    <?= admin_flabel('분류', 'f-category') ?>
    <div class="fv">
      <select id="f-category" name="category" data-need="분류를 선택해 주세요.">
        <option value="">분류</option>
<?php foreach ($cats as $c): ?>
        <option<?= ($row['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <?= admin_flabel('작성자') ?>
    <div class="fv"><input value="<?= admin_e($author) ?>" readonly tabindex="-1"></div>
    <div class="fv full md-edit"><div class="md-tabs"><button type="button" class="on" data-md-tab="raw">원문</button><button type="button" data-md-tab="view">미리보기</button><span class="muted">마크다운으로 작성해요 · **굵게** · - 목록 · # 제목 · [글자](https://주소)</span></div><textarea name="answer" data-md data-need="답변을 입력해 주세요." rows="14" placeholder="답변 내용을 입력하세요."><?= admin_e($row['answer'] ?? '') ?></textarea><div class="md-view md" hidden></div></div>
            <?php
            break;
        case 'lost':
            ?>
    <?= admin_flabel('물품', 'f-description') ?>
    <div class="fv wide"><input id="f-description" name="description" data-need="물품을 입력해 주세요." maxlength="100" placeholder="물품" value="<?= admin_e($row['description'] ?? '') ?>"></div>
    <?= admin_flabel('종류', 'f-category') ?>
    <div class="fv">
      <select id="f-category" name="category" data-need="종류를 선택해 주세요.">
        <option value="">종류</option>
<?php foreach ($cats as $c): ?>
        <option<?= ($row['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <?= admin_flabel('습득역', 'f-station') ?>
    <div class="fv">
      <select id="f-station" name="station" data-need="습득역을 선택해 주세요.">
        <option value="">습득역</option>
<?php foreach ($stations as $s): ?>
        <option<?= ($row['station'] ?? '') === $s ? ' selected' : '' ?>><?= admin_e($s) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <?= admin_flabel('습득일', 'f-found') ?>
    <div class="fv"><input id="f-found" name="found_on" data-need="습득일을 선택해 주세요." type="date" value="<?= admin_e($row['found_on'] ?? date('Y-m-d')) ?>"></div>
            <?php
            break;
        case 'travel':
            ?>
    <?= admin_flabel('상품명', 'f-title') ?>
    <div class="fv wide"><input id="f-title" name="title" placeholder="상품명" data-need="상품명을 입력해 주세요." maxlength="100" value="<?= admin_e($row['title'] ?? '') ?>"></div>
    <?= admin_flabel('여행지', 'f-place') ?>
    <div class="fv"><input id="f-place" name="place" data-need="여행지를 입력해 주세요." maxlength="50" value="<?= admin_e($row['place'] ?? '') ?>"></div>
    <?= admin_flabel('기간', 'f-duration') ?>
    <div class="fv"><input id="f-duration" name="duration" data-need="기간을 입력해 주세요." maxlength="20" value="<?= admin_e($row['duration'] ?? '') ?>"></div>
    <?= admin_flabel('가격', 'f-price') ?>
    <div class="fv"><input id="f-price" name="price" data-need="가격을 입력해 주세요." type="number" min="0" step="1000" placeholder="원" value="<?= admin_e($row['price'] ?? '') ?>"></div>
    <?= admin_flabel('숙박') ?>
    <div class="fv"><label class="check"><input name="has_stay" type="checkbox"<?= !empty($row['has_stay']) ? ' checked' : '' ?>> 숙박 포함</label></div>
    <div class="fv full"><textarea name="itinerary" data-need="일정을 한 줄 이상 입력해 주세요." rows="10" placeholder="일정을 한 줄에 하나씩 입력하세요."><?= admin_e($row['itinerary'] ?? '') ?></textarea></div>
            <?php
            break;
    }
}
