<?php
// 콘텐츠 한 건의 입력칸(종류별). 추가·수정 화면(content_form.php)이 쓴다.
//   admin_content_fields('faqs', $row, $cats, $stations);   $row 가 null 이면 추가용 빈 칸.
// 번호(질문 번호·관리번호·상품 번호)는 서버가 자동으로 붙이므로 입력칸이 없다.

function admin_content_fields(string $type, ?array $row, array $cats, array $stations): void {
    switch ($type) {
        case 'faqs':
            ?>
    <label>분류
      <select name="category">
<?php foreach ($cats as $c): ?>
        <option<?= ($row['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
      </select>
    </label>
    <label>질문
      <input name="question" maxlength="300" required value="<?= admin_e($row['question'] ?? '') ?>">
    </label>
    <label>답변
      <textarea name="answer" rows="8" required><?= admin_e($row['answer'] ?? '') ?></textarea>
    </label>
            <?php
            break;
        case 'lost':
            ?>
    <label>물품 종류
      <select name="category">
<?php foreach ($cats as $c): ?>
        <option<?= ($row['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
      </select>
    </label>
    <label>물품 설명
      <input name="description" maxlength="100" required placeholder="예: 검정 장우산" value="<?= admin_e($row['description'] ?? '') ?>">
    </label>
    <label>습득역
      <select name="station">
<?php foreach ($stations as $s): ?>
        <option<?= ($row['station'] ?? '') === $s ? ' selected' : '' ?>><?= admin_e($s) ?></option>
<?php endforeach; ?>
      </select>
    </label>
    <label>습득일
      <input name="found_on" type="date" required value="<?= admin_e($row['found_on'] ?? date('Y-m-d')) ?>">
    </label>
            <?php
            break;
        case 'travel':
            ?>
    <label>상품 이름
      <input name="title" maxlength="100" required value="<?= admin_e($row['title'] ?? '') ?>">
    </label>
    <label>여행지
      <input name="place" maxlength="50" required placeholder="예: 강릉" value="<?= admin_e($row['place'] ?? '') ?>">
    </label>
    <label>기간
      <input name="duration" maxlength="20" required placeholder="예: 1박 2일" value="<?= admin_e($row['duration'] ?? '') ?>">
    </label>
    <label>가격(원)
      <input name="price" type="number" min="0" step="1000" required value="<?= admin_e($row['price'] ?? '') ?>">
    </label>
    <label>일정 <span class="muted">— 한 줄에 하나씩</span>
      <textarea name="itinerary" rows="6" required placeholder="서울역 출발 · 강릉 도착&#10;강릉 시내 관광"><?= admin_e($row['itinerary'] ?? '') ?></textarea>
    </label>
    <label class="check"><input name="has_stay" type="checkbox"<?= !empty($row['has_stay']) ? ' checked' : '' ?>> 숙박 포함</label>
            <?php
            break;
    }
}
