<?php
// 콘텐츠 한 건의 입력칸(종류별). 목록(content_list.php)과 추가 화면(content_new.php)이 함께 쓴다.
//   admin_content_fields('faqs', $row, $cats, $stations);   $row 가 null 이면 추가용 빈 칸.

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
            <label>질문 <input name="question" maxlength="300" required value="<?= admin_e($row['question'] ?? '') ?>"></label>
            <label>답변 <textarea name="answer" rows="3" required><?= admin_e($row['answer'] ?? '') ?></textarea></label>
            <?php
            break;
        case 'lost':
            if ($row === null): ?>
            <label>관리번호 <input name="item_id" maxlength="10" required placeholder="예: L2640"></label>
<?php endif; ?>
            <label>분류
              <select name="category">
<?php foreach ($cats as $c): ?>
                <option<?= ($row['category'] ?? '') === $c ? ' selected' : '' ?>><?= admin_e($c) ?></option>
<?php endforeach; ?>
              </select>
            </label>
            <label>설명 <input name="description" maxlength="100" required value="<?= admin_e($row['description'] ?? '') ?>"></label>
            <label>발견역
              <select name="station">
<?php foreach ($stations as $s): ?>
                <option<?= ($row['station'] ?? '') === $s ? ' selected' : '' ?>><?= admin_e($s) ?></option>
<?php endforeach; ?>
              </select>
            </label>
            <label>습득일 <input name="found_on" type="date" required value="<?= admin_e($row['found_on'] ?? '') ?>"></label>
            <?php
            break;
        case 'travel':
            if ($row === null): ?>
            <label>상품번호 <input name="pkg_no" required placeholder="숫자"></label>
<?php endif; ?>
            <label>제목 <input name="title" maxlength="100" required value="<?= admin_e($row['title'] ?? '') ?>"></label>
            <label>장소 <input name="place" maxlength="50" required value="<?= admin_e($row['place'] ?? '') ?>"></label>
            <label>기간 <input name="duration" maxlength="20" required value="<?= admin_e($row['duration'] ?? '') ?>"></label>
            <label>가격 <input name="price" type="number" min="0" required value="<?= admin_e($row['price'] ?? '') ?>"></label>
            <label>숙박 <input name="has_stay" type="checkbox"<?= !empty($row['has_stay']) ? ' checked' : '' ?>></label>
            <label>일정(JSON) <textarea name="itinerary" rows="3" required><?= admin_e($row['itinerary'] ?? '') ?></textarea></label>
            <?php
            break;
    }
}
