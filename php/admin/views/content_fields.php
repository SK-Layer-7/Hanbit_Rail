<?php
// 콘텐츠 한 건의 입력칸(종류별). 추가·수정 화면(content_form.php)이 쓴다.
//   admin_content_fields('faqs', $row, $cats, $stations, $keyText);   $row 가 null 이면 추가용 빈 칸.
// 줄 구성은 공지 작성 화면(notice_form.php)과 같다: 이름 칸 | 입력 칸 (좁은 항목은 한 줄에 둘).
// 번호(질문 번호·관리번호·상품 번호)는 서버가 자동으로 붙인다. 화면에는 읽기 전용으로만 보여 준다.

/** 이름 칸. 글자를 칸 폭에 고르게 펴고, 필수 항목이면 * 를 붙인다. */
function admin_flabel(string $text, string $for = '', bool $required = false): string {
    // 글자를 하나씩 나눠 담아 칸 양 끝에 맞춰 편다(제 목, 작 성 자 처럼).
    $chars = '';
    foreach (mb_str_split($text) as $ch) {
        $chars .= '<b>' . admin_e($ch) . '</b>';
    }
    return '<label class="fl"' . ($for !== '' ? ' for="' . admin_e($for) . '"' : '') . ' aria-label="' . admin_e($text) . '"><span>'
        . $chars . '</span>' . ($required ? '<i>*</i>' : '') . '</label>';
}

function admin_content_fields(string $type, ?array $row, array $cats, array $stations, string $keyText): void {
    switch ($type) {
        case 'faqs':
            ?>
    <?= admin_flabel('질문', 'f-question', true) ?>
    <div class="fv wide"><input id="f-question" name="question" maxlength="300" required value="<?= admin_e($row['question'] ?? '') ?>"></div>
    <?= admin_flabel('분류', 'f-category') ?>
    <div class="fv">
      <select id="f-category" name="category">
<?php foreach ($cats as $c): ?>
        <option<?= ($row['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <?= admin_flabel('번호') ?>
    <div class="fv"><input value="<?= admin_e($keyText) ?>" readonly tabindex="-1"></div>
    <div class="fv full"><textarea name="answer" rows="14" required placeholder="답변 내용을 입력하세요."><?= admin_e($row['answer'] ?? '') ?></textarea></div>
            <?php
            break;
        case 'lost':
            ?>
    <?= admin_flabel('물품', 'f-description', true) ?>
    <div class="fv wide"><input id="f-description" name="description" maxlength="100" required placeholder="예: 검정 장우산" value="<?= admin_e($row['description'] ?? '') ?>"></div>
    <?= admin_flabel('종류', 'f-category') ?>
    <div class="fv">
      <select id="f-category" name="category">
<?php foreach ($cats as $c): ?>
        <option<?= ($row['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <?= admin_flabel('습득역', 'f-station') ?>
    <div class="fv">
      <select id="f-station" name="station">
<?php foreach ($stations as $s): ?>
        <option<?= ($row['station'] ?? '') === $s ? ' selected' : '' ?>><?= admin_e($s) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <?= admin_flabel('습득일', 'f-found', true) ?>
    <div class="fv"><input id="f-found" name="found_on" type="date" required value="<?= admin_e($row['found_on'] ?? date('Y-m-d')) ?>"></div>
    <?= admin_flabel('관리번호') ?>
    <div class="fv"><input value="<?= admin_e($keyText) ?>" readonly tabindex="-1"></div>
            <?php
            break;
        case 'travel':
            ?>
    <?= admin_flabel('상품명', 'f-title', true) ?>
    <div class="fv wide"><input id="f-title" name="title" maxlength="100" required value="<?= admin_e($row['title'] ?? '') ?>"></div>
    <?= admin_flabel('여행지', 'f-place', true) ?>
    <div class="fv"><input id="f-place" name="place" maxlength="50" required placeholder="예: 강릉" value="<?= admin_e($row['place'] ?? '') ?>"></div>
    <?= admin_flabel('기간', 'f-duration', true) ?>
    <div class="fv"><input id="f-duration" name="duration" maxlength="20" required placeholder="예: 1박 2일" value="<?= admin_e($row['duration'] ?? '') ?>"></div>
    <?= admin_flabel('가격', 'f-price', true) ?>
    <div class="fv"><input id="f-price" name="price" type="number" min="0" step="1000" required placeholder="원" value="<?= admin_e($row['price'] ?? '') ?>"></div>
    <?= admin_flabel('숙박') ?>
    <div class="fv"><label class="check"><input name="has_stay" type="checkbox"<?= !empty($row['has_stay']) ? ' checked' : '' ?>> 숙박 포함</label></div>
    <div class="fv full"><textarea name="itinerary" rows="10" required placeholder="일정을 한 줄에 하나씩 입력하세요.&#10;서울역 출발 · 강릉 도착&#10;강릉 시내 관광"><?= admin_e($row['itinerary'] ?? '') ?></textarea></div>
            <?php
            break;
    }
}
