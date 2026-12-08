<?php
// =====================================================================
// lib/categories.php — 콘텐츠 분류 목록 (공지 분류 / FAQ 분류 / 유실물 종류)
//
// 예전에는 분류가 코드와 DB 제약(CHECK)에 고정돼 있어 개발자만 늘릴 수 있었다.
// 지금은 hb_categories 테이블에 있고, 관리자 페이지의 '분류 관리'에서 추가·이름 변경·삭제한다
// (admin/pages/categories.php). 일반 사이트의 분류 버튼도 이 목록을 받아 그린다(api/content.php).
//
//   kind : notice(공지사항) / faq(자주 묻는 질문) / lost(유실물)
//   글 테이블의 category 컬럼에는 분류 '이름'이 그대로 들어간다(이름을 바꾸면 글도 함께 바꾼다).
//   테이블이 아직 없으면(db/migrations/005_categories.sql 미적용) 아래 기본값으로 동작한다.
// =====================================================================
declare(strict_types=1);

const HB_CATEGORY_NAME_MAX = 10;       // 글 테이블의 category 컬럼이 VARCHAR(10)

const HB_CATEGORY_DEFAULTS = [
    'notice' => ['공지', '이벤트'],
    'faq'    => ['승차권', '반환', '회원', '결제', '기타'],
    'lost'   => ['지갑', '휴대폰', '가방', '우산', '의류', '전자기기', '도서', '기타'],
];

/** 그 종류의 분류 이름들(보이는 순서대로). */
function hb_category_names(string $kind): array {
    if (!array_key_exists($kind, HB_CATEGORY_DEFAULTS)) {
        return [];
    }
    try {
        $rows = execute_query(
            'SELECT name FROM hb_categories WHERE kind=? ORDER BY sort_order, created_at, name', [$kind], true);
        $names = array_column($rows, 'name');
    } catch (Throwable $e) {
        $names = [];          // 테이블 없음 → 기본값
    }
    return $names ?: HB_CATEGORY_DEFAULTS[$kind];
}
