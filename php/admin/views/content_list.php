<?php
// 콘텐츠 관리 — 한 종류의 목록/편집.
// 변수: $type(faqs/lost/travel), $meta(label/table/key), $items(행 배열), $extra(cats/stations 등)
$cats = $extra['cats'] ?? [];
$stations = $extra['stations'] ?? [];

// 한 행(또는 새 행)의 입력칸을 종류별로 그린다. $row 가 null 이면 추가용 빈 폼.
$fields = static function (string $type, ?array $row) use ($cats, $stations): void {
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
};
?>
<p class="crumbs"><a class="back" href="<?= admin_e(admin_url('/content')) ?>"><svg class="ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>목록으로</a></p>

<section class="card">
  <h2><?= admin_e($meta['label']) ?> <small><?= admin_e($meta['table']) ?></small></h2>
<?php if (!$items): ?>
  <p class="empty">표시할 내용이 없어요.</p>
<?php endif; ?>
<?php foreach ($items as $row): ?>
  <form class="row-edit" method="post" action="<?= admin_e(admin_url('/content/' . rawurlencode($type) . '/' . rawurlencode((string) $row[$meta['key']]))) ?>">
    <?= admin_csrf_field() ?>
    <code><?= admin_e($row[$meta['key']]) ?></code>
    <?php $fields($type, $row); ?>
    <button class="btn">저장</button>
  </form>
<?php endforeach; ?>
</section>

<section class="card">
  <h2>새로 추가</h2>
  <form class="row-edit" method="post" action="<?= admin_e(admin_url('/content/' . rawurlencode($type) . '/new')) ?>">
    <?= admin_csrf_field() ?>
    <?php $fields($type, null); ?>
    <button class="btn">추가</button>
  </form>
</section>
