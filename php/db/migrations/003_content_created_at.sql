-- =====================================================================
-- 003_content_created_at.sql — 콘텐츠 4종에 등록 시각(created_at) 추가
--
--    공지·FAQ·유실물·여행상품의 번호는 이제 '비어 있는 가장 작은 번호'를 다시 쓴다
--    (지운 번호를 채워서 번호가 끝없이 커지지 않게). 그러면 번호가 더는 등록 순서를
--    뜻하지 않으므로, 최근 등록순으로 보여 주기 위한 등록 시각을 따로 둔다.
--
--    이미 운영 중인 DB 에 한 번 적용한다. 새로 만드는 DB 는 schema.sql 에 들어 있다.
--    대상: MariaDB 10.5+ (IF NOT EXISTS 사용. 여러 번 실행해도 안전)
--    실행: db-server 에서 root 로
--          mysql -u root --default-character-set=utf8mb4 hanbit < db/migrations/003_content_created_at.sql
--    기존 행에는 적용한 순간의 시각이 똑같이 들어간다(기존 글끼리의 순서는 예전 그대로 유지된다).
--    ※ 코드보다 먼저 적용한다. 이 컬럼이 없으면 콘텐츠 목록과 공개 조회가 오류가 난다.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE hb_notices         ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE hb_faqs            ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE hb_lost_items      ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE hb_travel_packages ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 되돌리기:
--   ALTER TABLE hb_notices DROP COLUMN created_at;
--   ALTER TABLE hb_faqs DROP COLUMN created_at;
--   ALTER TABLE hb_lost_items DROP COLUMN created_at;
--   ALTER TABLE hb_travel_packages DROP COLUMN created_at;
