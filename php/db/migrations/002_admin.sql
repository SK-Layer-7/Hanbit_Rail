-- =====================================================================
-- 002_admin.sql — 관리자 페이지(/admin)용 DB 변경
--
--    이미 운영 중인 DB 에 한 번 적용한다. 새로 만드는 DB 는 schema.sql 에
--    같은 내용이 들어 있으므로 이 파일이 필요 없다.
--    대상: MariaDB 10.5+ (IF EXISTS / IF NOT EXISTS 사용. 여러 번 실행해도 안전)
--    실행: db-server 에서 root 로 (앱 계정 hanbit_app 은 테이블 변경 권한이 없다)
--          mysql -u root --default-character-set=utf8mb4 hanbit < db/migrations/002_admin.sql
--    기존 데이터는 지우지 않는다(제약 교체, 테이블·컬럼 추가만).
-- =====================================================================
SET NAMES utf8mb4;

-- 1) 회원 '이용 정지' 상태 추가 ------------------------------------------
--    지금은 ACTIVE / WITHDRAWN 만 허용한다. 로그인·권한 확인 쿼리가 모두
--    status='ACTIVE' 조건이라, 값만 SUSPENDED 로 바꾸면 바로 로그인이 막힌다.
ALTER TABLE hb_members DROP CONSTRAINT IF EXISTS hb_mem_status_chk;
ALTER TABLE hb_members
    ADD CONSTRAINT hb_mem_status_chk CHECK (status IN ('ACTIVE','WITHDRAWN','SUSPENDED'));

-- 2) 관리자 작업 기록 ---------------------------------------------------
--    누가 언제 무엇을 바꿨는지 남긴다(admin/lib.php 의 admin_audit 이 INSERT 한다).
CREATE TABLE IF NOT EXISTS hb_admin_audit (
    audit_id     BIGINT       AUTO_INCREMENT PRIMARY KEY,
    staff_id     VARCHAR(16)  NOT NULL,
    action       VARCHAR(40)  NOT NULL,          -- 예: voc.reply, member.status, notice.create
    target_type  VARCHAR(20)  NOT NULL,          -- 예: voc, member, notice, faqs
    target_id    VARCHAR(40)  NOT NULL,
    detail       JSON         NULL,              -- 바꾼 값(비밀번호 등 민감값은 넣지 않는다)
    ip           VARCHAR(45)  NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT hb_audit_staff_fk FOREIGN KEY (staff_id) REFERENCES hb_members(member_id),
    INDEX hb_audit_time_idx   (created_at),
    INDEX hb_audit_target_idx (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) 공지: 작성자 / 수정 시각 -------------------------------------------
--    author_id = 처음 등록한 직원, updated_at = 마지막 수정 시각(admin/pages/notices.php 가 채운다).
ALTER TABLE hb_notices
    ADD COLUMN IF NOT EXISTS author_id  VARCHAR(16) NULL,
    ADD COLUMN IF NOT EXISTS updated_at DATETIME    NULL;

-- 4) 직원 계정 ----------------------------------------------------------
--    기초 데이터에는 직원이 없다. 관리자 페이지에 들어가려면 직원이 최소 1명 필요하다.
--    기존 회원을 직원으로 올리는 예(아이디는 실제 값으로 바꿔서 실행):
-- UPDATE hb_members SET role='STAFF' WHERE member_id='여기에_아이디';

-- 되돌리기:
--   DROP TABLE hb_admin_audit;
--   ALTER TABLE hb_notices DROP COLUMN author_id, DROP COLUMN updated_at;
--   UPDATE hb_members SET status='ACTIVE' WHERE status='SUSPENDED';
--   ALTER TABLE hb_members DROP CONSTRAINT hb_mem_status_chk;
--   ALTER TABLE hb_members ADD CONSTRAINT hb_mem_status_chk CHECK (status IN ('ACTIVE','WITHDRAWN'));
