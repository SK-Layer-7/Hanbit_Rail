-- =====================================================================
-- 005_categories.sql — 콘텐츠 분류를 테이블로 (관리자 페이지에서 추가·변경·삭제)
--
--    공지 분류 / FAQ 분류 / 유실물 종류가 코드와 CHECK 제약에 고정돼 있던 것을
--    hb_categories 테이블로 옮긴다. 지금 쓰는 분류를 그대로 넣고, 글 테이블의 CHECK 제약을 없앤다.
--
--    이미 운영 중인 DB 에 한 번 적용한다. 새로 만드는 DB 는 schema.sql / seed.sql 에 들어 있다.
--    대상: MariaDB 10.5+ (IF EXISTS / IF NOT EXISTS / INSERT IGNORE. 여러 번 실행해도 안전)
--    실행: db-server 에서 root 로
--          mysql -u root --default-character-set=utf8mb4 hanbit < db/migrations/005_categories.sql
--    기존 글은 건드리지 않는다. 이 파일 없이도 코드는 기본 분류로 동작하지만, 분류 관리는 쓸 수 없다.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS hb_categories (
    kind        VARCHAR(10)  NOT NULL,           -- notice / faq / lost
    name        VARCHAR(10)  NOT NULL,           -- 글 테이블의 category 컬럼에 그대로 들어가는 이름
    sort_order  SMALLINT     NOT NULL DEFAULT 0, -- 보이는 순서(작은 것부터)
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (kind, name),
    CONSTRAINT hb_cat_kind_chk CHECK (kind IN ('notice','faq','lost'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hb_categories (kind, name, sort_order) VALUES
 ('notice','공지',1), ('notice','이벤트',2),
 ('faq','승차권',1), ('faq','반환',2), ('faq','회원',3), ('faq','결제',4), ('faq','기타',5),
 ('lost','지갑',1), ('lost','휴대폰',2), ('lost','가방',3), ('lost','우산',4),
 ('lost','의류',5), ('lost','전자기기',6), ('lost','도서',7), ('lost','기타',8);

-- 분류를 늘릴 수 있게 고정 목록 제약을 없앤다.
ALTER TABLE hb_notices    DROP CONSTRAINT IF EXISTS hb_notice_cat_chk;
ALTER TABLE hb_faqs       DROP CONSTRAINT IF EXISTS hb_faq_cat_chk;
ALTER TABLE hb_lost_items DROP CONSTRAINT IF EXISTS hb_lost_cat_chk;

-- 되돌리기(새로 만든 분류를 쓰는 글이 없을 때만 제약을 다시 걸 수 있다):
--   DROP TABLE hb_categories;
--   ALTER TABLE hb_notices    ADD CONSTRAINT hb_notice_cat_chk CHECK (category IN ('공지','이벤트'));
--   ALTER TABLE hb_faqs       ADD CONSTRAINT hb_faq_cat_chk CHECK (category IN ('승차권','반환','회원','결제','기타'));
--   ALTER TABLE hb_lost_items ADD CONSTRAINT hb_lost_cat_chk CHECK (category IN ('지갑','휴대폰','가방','우산','의류','전자기기','도서','기타'));
