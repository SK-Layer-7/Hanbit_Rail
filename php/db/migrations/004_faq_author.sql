-- =====================================================================
-- 004_faq_author.sql — 자주 묻는 질문에 작성자(author_id) 추가
--
--    관리자 화면의 FAQ 작성·수정 화면이 공지사항처럼 작성자를 보여 준다.
--    작성자는 등록한 직원의 아이디가 자동으로 들어가고, 고칠 수 없다.
--
--    이미 운영 중인 DB 에 한 번 적용한다. 새로 만드는 DB 는 schema.sql 에 들어 있다.
--    대상: MariaDB 10.5+ (IF NOT EXISTS 사용. 여러 번 실행해도 안전)
--    실행: db-server 에서 root 로
--          mysql -u root --default-character-set=utf8mb4 hanbit < db/migrations/004_faq_author.sql
--    ※ 코드보다 먼저 적용한다.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE hb_faqs ADD COLUMN IF NOT EXISTS author_id VARCHAR(16) NULL;

-- 되돌리기:
--   ALTER TABLE hb_faqs DROP COLUMN author_id;
