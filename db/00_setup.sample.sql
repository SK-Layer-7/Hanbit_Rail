-- =====================================================================
-- 00_setup.sample.sql — DB + 앱 계정 생성 (실습망 서버 기준)
--   이 파일을 00_setup.sql 로 복사하고 'CHANGE_ME' 를 실제 비밀번호로 바꾼 뒤,
--   DB 서버(10.0.20.10)의 관리자(root)로 실행하세요.
--     cp db/00_setup.sample.sql db/00_setup.sql     (그리고 CHANGE_ME 수정)
--     mysql -u root -p < db/00_setup.sql
--   실제 비밀번호가 담긴 00_setup.sql 은 .gitignore 로 커밋에서 제외됩니다.
--
--   적용 순서:  00_setup.sql  →  schema.sql  →  seed.sql
--
-- [최소 권한 — 보안]
--   앱 계정은 CRUD(SELECT/INSERT/UPDATE/DELETE)만. DDL/FILE 권한은 주지 않는다.
--   - DDL(CREATE/DROP/ALTER)은 root 가 schema.sql 로 수행 → 앱엔 불필요.
--   - FILE 권한을 주지 않음 → SQLi 로 LOAD_FILE()/INTO OUTFILE(파일 읽기·쓰기,
--     SQL 기반 웹셸 작성 등)이 불가. 의도된 SQLi 의 피해범위를 DB 권한으로도 제한.
--   - 접속 호스트를 WAS(앱 서버) IP 로 고정 → 다른 호스트에서의 로그인 차단.
-- =====================================================================
CREATE DATABASE IF NOT EXISTS hanbit
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 앱(WAS) 서버에서만 접속 허용. 비밀번호는 .env 의 HB_DB_PASSWORD 와 반드시 일치.
CREATE USER IF NOT EXISTS 'hanbit_app'@'10.0.30.10' IDENTIFIED BY 'CHANGE_ME';

-- CRUD 만. (FILE/CREATE/DROP/ALTER/GRANT 등은 부여하지 않는다)
GRANT SELECT, INSERT, UPDATE, DELETE ON hanbit.* TO 'hanbit_app'@'10.0.30.10';

FLUSH PRIVILEGES;

-- 참고: 로컬 개발용으로 쓸 때는 접속 호스트만 바꿔 같은 권한으로 생성하세요.
--   CREATE USER IF NOT EXISTS 'hanbit_app'@'localhost' IDENTIFIED BY 'CHANGE_ME';
--   GRANT SELECT, INSERT, UPDATE, DELETE ON hanbit.* TO 'hanbit_app'@'localhost';
--   FLUSH PRIVILEGES;
