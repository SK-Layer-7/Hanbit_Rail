-- =====================================================================
-- 00_setup.sample.sql — DB / 앱 계정 생성 샘플
-- 이 파일을 00_setup.sql 로 복사하고 'CHANGE_ME' 를 실제 비밀번호로 바꾼 뒤 실행하세요.
--   cp 00_setup.sample.sql 00_setup.sql   (그리고 CHANGE_ME 수정)
--   mysql -u root --default-character-set=utf8mb4 -e "source db/00_setup.sql"
-- 실제 비밀번호가 담긴 00_setup.sql 은 .gitignore 로 커밋에서 제외됩니다.
--
-- 격리 실습망 전용. hanbit_app 은 원본(PostgreSQL)에서 DB 소유자였던 점을
-- 재현해 hanbit.* 전체 권한을 준다(의도된 SQLi 의 피해범위는 앱의 읽기전용
-- 트랜잭션 + 다중문 차단 + 실행시간 상한으로 제한한다. 권한으로 막지 않는다).
-- =====================================================================
CREATE DATABASE IF NOT EXISTS hanbit
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 앱 계정 (비밀번호: CHANGE_ME → config.php 의 HB_DB_PASSWORD 와 일치시킬 것)
CREATE USER IF NOT EXISTS 'hanbit_app'@'localhost' IDENTIFIED BY 'CHANGE_ME';
CREATE USER IF NOT EXISTS 'hanbit_app'@'127.0.0.1' IDENTIFIED BY 'CHANGE_ME';
CREATE USER IF NOT EXISTS 'hanbit_app'@'%'         IDENTIFIED BY 'CHANGE_ME';

GRANT ALL PRIVILEGES ON hanbit.* TO 'hanbit_app'@'localhost';
GRANT ALL PRIVILEGES ON hanbit.* TO 'hanbit_app'@'127.0.0.1';
GRANT ALL PRIVILEGES ON hanbit.* TO 'hanbit_app'@'%';
FLUSH PRIVILEGES;
