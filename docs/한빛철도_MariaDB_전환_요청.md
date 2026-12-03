# 한빛철도 MariaDB 전환 요청 (DB 담당자용)

작성일 2026-12-03. 요청자: was-server 담당.
이 문서만 읽고 작업할 수 있게 썼습니다. 저장소는 `SK-Layer-7/Hanbit_Rail`, 브랜치 `feature/admin-skeleton`입니다.

## 1. 요청 요약

db-server(10.0.20.10)에 **MariaDB**를 설치하고, 한빛철도용 DB·계정·테이블을 만든 뒤 접속정보를 알려 주세요.
PostgreSQL의 기존 데이터는 **옮기지 않습니다**(백업도 필요 없음, 팀 결정). 새 DB에 기초 데이터부터 다시 채웁니다.

끝났다고 볼 수 있는 기준은 was-server(10.0.30.10)에서 6번의 접속 확인 명령이 통과하는 것입니다.

## 2. 지금 상태

| 항목 | 상태 |
| --- | --- |
| was-server(10.0.30.10) | 2026-12-03에 Flask → Apache 2.4 + PHP 8.3으로 전환 완료. 포트 5000 |
| PHP 앱의 DB 설정 | 아직 샘플 값(`127.0.0.1:3306`). **DB가 없어서 조회·예매·회원가입이 전부 실패 중** |
| db-server(10.0.20.10) | PostgreSQL 16만 있음. 5432 열림, **3306 닫힘** |
| Flask 판 | 내려감(`hanbit.service` 중지·비활성). PostgreSQL을 쓰는 프로그램은 이제 없음 |

사이트가 반쯤 멈춘 상태이므로 이 작업이 끝나야 실습을 다시 할 수 있습니다.

## 3. 해야 할 일

### 3-1. MariaDB 설치

- **MySQL이 아니라 MariaDB여야 합니다.** 버전 10.5 이상(스키마 파일은 10.11 기준으로 작성).
  앱이 MariaDB 전용 기능을 씁니다: `SET max_statement_time`(로그인 질의 시간 제한), `ADD COLUMN IF NOT EXISTS`, `DROP CONSTRAINT IF EXISTS`.
- db-server는 SSH가 닫혀 있으므로 ESXi 콘솔에서 작업합니다.

### 3-2. 네트워크

- `bind-address`를 `10.0.20.10`(또는 `0.0.0.0`)으로 바꿔 3306을 외부에서 받게 합니다. 기본값 `127.0.0.1`이면 was-server가 접속하지 못합니다.
- 방화벽(ufw 등)은 **10.0.30.10 → 3306만** 허용합니다. 지금 PostgreSQL이 was-server 한 곳만 허용하는 것과 같은 수준으로 맞춥니다.
- `skip-name-resolve`를 켜 주세요. 계정을 IP로 제한하는데 역방향 이름 조회가 끼면 접속이 거부될 수 있습니다.

### 3-3. DB와 계정

저장소의 `php/db/00_setup.sample.sql`이 샘플입니다. 다만 **샘플 그대로 쓰지 말고** 계정의 접속 허용 범위를 좁혀 주세요.

| 항목 | 값 |
| --- | --- |
| DB 이름 | `hanbit` |
| 문자셋 | `utf8mb4` / `utf8mb4_unicode_ci` |
| 계정 | `hanbit_app` |
| 접속 허용 | **`'hanbit_app'@'10.0.30.10'` 하나만.** 샘플의 `'%'`는 만들지 않습니다 |
| 권한 | `GRANT ALL PRIVILEGES ON hanbit.* TO 'hanbit_app'@'10.0.30.10'` |
| 주지 말 것 | `*.*` 전역 권한(`FILE`, `SUPER`, `PROCESS` 등) |

전역 권한을 주지 않는 이유: 이 사이트에는 실습용 SQL 주입 취약점이 일부러 들어 있습니다(로그인, 비회원 조회). `FILE` 권한이 있으면 주입으로 서버 파일을 읽거나 쓸 수 있게 되어 실습 범위를 넘습니다.

### 3-4. 테이블과 기초 데이터

`php/db/hb_schema_mysql.sql`을 적용합니다. 테이블 16개와 기초 데이터가 한 파일에 들어 있습니다.

```bash
mysql -u root --default-character-set=utf8mb4 hanbit < hb_schema_mysql.sql
```

- **이 파일은 맨 앞에서 `hb_` 테이블 16개를 전부 지우고 다시 만듭니다.** 처음 한 번만 실행하세요. 운영 중에 다시 실행하면 회원·예약이 사라집니다.
- `--default-character-set=utf8mb4`를 빼면 한글 기초 데이터가 깨집니다.
- 파일 경로에 한글이나 공백이 있으면 `source`가 실패할 수 있으니 위처럼 `<`로 넣으세요.

### 3-5. 유실물 40건 (스키마 파일에 빠져 있음)

`hb_schema_mysql.sql`은 `hb_lost_items` 테이블만 만들고 데이터는 넣지 않습니다.
데이터는 `db/seed/hb_seed_lost_items.sql`(PostgreSQL용으로 작성)에 있습니다. `BEGIN; INSERT …; COMMIT;` 형태라 MariaDB에도 그대로 들어갈 것으로 보이지만 **MariaDB에서 실행해 본 적은 없습니다.** 3-4 다음에 적용하고 40건인지 확인해 주세요.

```bash
mysql -u root --default-character-set=utf8mb4 hanbit < hb_seed_lost_items.sql
```

### 3-6. 적용하지 말 것

- `php/db/migrations/002_admin_draft.sql`: 관리자 페이지용 변경 **초안**입니다. 팀에서 확정하기 전까지 적용하지 않습니다.
- `db/schema.sql`, `db/migrations/001_voc_reply.sql`: PostgreSQL용입니다. 001의 내용(답변 컬럼 3개)은 MariaDB 스키마 파일에 이미 들어 있습니다.

## 4. 확인 (db-server에서)

```sql
SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='hanbit';   -- 16
SELECT COUNT(*) FROM hanbit.hb_stations;      -- 20
SELECT COUNT(*) FROM hanbit.hb_train_types;   -- 3
SELECT COUNT(*) FROM hanbit.hb_train_cars;    -- 19
SELECT COUNT(*) FROM hanbit.hb_notices;       -- 8
SELECT COUNT(*) FROM hanbit.hb_faqs;          -- 10
SELECT COUNT(*) FROM hanbit.hb_lost_items;    -- 40
SELECT member_id, name, role FROM hanbit.hb_members;   -- hanbit / 김한빛 / MEMBER 1건
SELECT user, host FROM mysql.user WHERE user='hanbit_app';   -- 10.0.30.10 한 줄만
SELECT station_name FROM hanbit.hb_stations LIMIT 3;   -- 한글이 깨지지 않아야 함
```

위 숫자는 PostgreSQL에 적용했던 결과(`docs/한빛철도_DB_적용결과_인계.md`)를 기준으로 적었습니다. MariaDB 파일에서 다르게 나오면 알려 주세요.

## 5. 넘겨줄 것

아래 다섯 가지를 was-server 담당에게 알려 주세요.

| 항목 | 예상 값 |
| --- | --- |
| 호스트 | 10.0.20.10 |
| 포트 | 3306 |
| DB 이름 | hanbit |
| 계정 | hanbit_app |
| 비밀번호 | **문서·채팅·git에 적지 않습니다** |

비밀번호 전달 방법: was-server에 접속할 수 있으면 `/var/www/hanbit/config.php`의 `HB_DB_PASSWORD` 기본값 자리(`CHANGE_ME`)에 직접 넣어 주세요. 이 파일은 `was` 계정과 웹 서버만 읽을 수 있고 git에 올라가지 않습니다. 접속할 수 없으면 was-server 담당에게 따로 전달합니다.

같은 파일에서 `HB_DB_HOST`의 기본값 `127.0.0.1`도 `10.0.20.10`으로 바꿔야 합니다.

## 6. 접속 확인 (was-server에서)

was-server에는 `mysql` 명령이 없어서 PHP로 확인합니다. `config.php`를 채운 뒤 실행합니다.

```bash
cd /var/www/hanbit && php -r 'require "db.php"; var_dump(check_db());'
```

`bool(true)`가 나오면 접속·테이블·기초 데이터까지 정상입니다. 실패하면 원인이 메시지로 나옵니다.

| 메시지 | 원인 |
| --- | --- |
| `Connection refused` | `bind-address`가 127.0.0.1이거나 MariaDB가 꺼져 있음 |
| 응답 없이 멈춤 | 방화벽이 3306을 막고 있음 |
| `Access denied` | 비밀번호가 다르거나 계정의 허용 주소가 10.0.30.10이 아님 |
| `필요한 테이블이 없습니다` | 스키마 파일 미적용 |

화면에서 확인: 체험 계정 `hanbit` / `hanbit1234`로 로그인되면 됩니다. 비밀번호 해시는 PostgreSQL 때와 같은 형식이라 그대로 통합니다.

참고: DB 연결이 안 된 상태에서 로그인하면 서버 오류가 아니라 "아이디 또는 비밀번호를 확인해 주세요"가 나옵니다. 로그인 질의가 오류를 숨기도록 되어 있어서 그렇습니다. 연결 여부는 위 `check_db()`로 판단하세요.

## 7. PostgreSQL 정리 (PHP 판 확인 후)

MariaDB로 로그인·예매까지 확인되면 PostgreSQL은 더 쓰지 않습니다. 그때 정리합니다.

- PostgreSQL 서비스 중지·비활성화, 5432 방화벽 허용 삭제
- DB `hanbit`와 계정 `hanbit_app`(PostgreSQL 쪽)은 백업 없이 삭제해도 됩니다(팀 결정)

**확인 전에는 지우지 마세요.** 문제가 생기면 Flask 판으로 되돌릴 수 있어야 합니다.

## 8. 알아 둘 것

- **시간대**: 앱이 접속할 때마다 `SET time_zone='+09:00'`을 실행합니다. 서버 시간대 설정은 바꾸지 않아도 됩니다.
- **직원 계정**: 기초 데이터에는 직원이 없습니다. 관리자 페이지(`/admin`)를 쓰려면 누군가를 직원으로 올려야 합니다. 누구를 올릴지는 팀에서 정한 뒤 실행합니다.
  `UPDATE hb_members SET role='STAFF' WHERE member_id='아이디';`
- **스키마를 바꿀 때**: `php/db/migrations/`에 번호를 붙인 파일로 남겨 주세요. PHP 코드가 컬럼 이름을 직접 쓰기 때문에 was-server 담당과 맞춰야 합니다.
- **정리 과제(급하지 않음)**: `hb_form_submissions`의 `form_id` 제약에 화면에서 이미 없앤 `group`, `season`이 남아 있습니다.

## 9. 관련 파일

| 파일 | 내용 |
| --- | --- |
| `php/db/00_setup.sample.sql` | DB·계정 생성 샘플 (허용 주소는 3-3대로 좁혀서 사용) |
| `php/db/hb_schema_mysql.sql` | MariaDB 스키마 + 기초 데이터 |
| `db/seed/hb_seed_lost_items.sql` | 유실물 40건 |
| `php/db.php` | 앱의 DB 연결 방식, `check_db()` |
| `php/config.sample.php` | 앱이 읽는 접속 설정 항목 |
| `docs/한빛철도_DB_적용결과_인계.md` | PostgreSQL에 적용했던 결과 (비교용) |
