# 한빛철도 MariaDB 전환 — 요청/완료 기록

> **상태: 완료 (2026-12-04).** PostgreSQL → MariaDB 전환이 끝나, 한빛철도 PHP 판이
> MariaDB(10.0.20.10:3306)로 로그인·검색·예매까지 정상 동작합니다.
> 아래는 DB 담당자에게 보냈던 요청과, 실제로 적용된 최종 상태를 함께 남긴 기록입니다.
> 새 요청 문서가 아니라 이력용이므로, 앞으로 스키마를 바꿀 때는 8번("알아 둘 것")만 참고하세요.

작성일 2026-12-03 (요청) / 2026-12-04 (완료 반영). 요청자: was-server 담당.
저장소는 `SK-Layer-7/Hanbit_Rail`, 통합 브랜치는 `dev`입니다. (요청 당시 적었던
`feature/admin-skeleton`은 이미 `dev`에 병합되어 정리됨 — 지금은 `dev`에서 새 브랜치를 땁니다.)

## 1. 요청 요약

db-server(10.0.20.10)에 **MariaDB**를 설치하고, 한빛철도용 DB·계정·테이블을 만든 뒤 접속정보를 알려 주세요.
PostgreSQL의 기존 데이터는 **옮기지 않습니다**(백업도 필요 없음, 팀 결정). 새 DB에 기초 데이터부터 다시 채웁니다.

끝났다고 볼 수 있는 기준은 was-server(10.0.30.10)에서 6번의 접속 확인(`check_db()`)이 통과하는 것입니다.

**→ 완료.** `check_db()`가 `bool(true)`를 반환하고, 체험 계정 `hanbit` / `hanbit1234` 로그인이 됩니다.

## 2. 지금 상태 (전환 후)

| 항목 | 상태 |
| --- | --- |
| was-server(10.0.30.10) | Apache 2.4 + PHP 8.3, 포트 5000. PHP 판 운영 중 |
| PHP 앱의 DB 설정 | `/var/www/hanbit/.env` 에 실제 접속정보 입력 완료 (git 제외) |
| db-server(10.0.20.10) | MariaDB 10.11 설치, 3306 열림(was-server만 허용), `hanbit` DB·`hanbit_app` 계정 생성 |
| Flask 판 | 완전 폐기. PostgreSQL을 쓰는 프로그램은 없음 |

## 3. 적용된 내용 (해야 했던 일 → 결과)

### 3-1. MariaDB 설치 — 완료

- **MariaDB 10.11** 설치(10.5 이상 요구). 앱이 MariaDB 전용 기능을 씁니다:
  `SET max_statement_time`(로그인 질의 시간 제한), `ADD COLUMN IF NOT EXISTS`, `DROP CONSTRAINT IF EXISTS`.
- db-server는 SSH가 닫혀 있어 ESXi 콘솔로 작업.

### 3-2. 네트워크 — 완료

- `bind-address`를 외부에서 받게 변경(기본 `127.0.0.1`이면 was-server가 접속 불가).
- 방화벽은 **10.0.30.10 → 3306만** 허용.
- `skip-name-resolve` 켬(계정을 IP로 제한하므로 역방향 이름 조회가 끼면 접속이 거부될 수 있음).

### 3-3. DB와 계정 — 완료

생성 스크립트는 `php/db/00_setup.sample.sql`입니다. 이 파일을 `00_setup.sql`로 복사해
`CHANGE_ME`를 실제 비밀번호로 바꾼 뒤 root로 실행합니다. 실제 비밀번호가 담긴
`00_setup.sql`은 `.gitignore`로 커밋에서 제외됩니다.

| 항목 | 값 |
| --- | --- |
| DB 이름 | `hanbit` |
| 문자셋 | `utf8mb4` / `utf8mb4_unicode_ci` |
| 계정 | `hanbit_app` |
| 접속 허용 | **`'hanbit_app'@'10.0.30.10'` 하나만** |
| 권한 | `GRANT SELECT, INSERT, UPDATE, DELETE ON hanbit.* TO 'hanbit_app'@'10.0.30.10'` (CRUD만) |
| 주지 않은 것 | DDL(`CREATE/DROP/ALTER`), `FILE`, `GRANT`, `*.*` 전역 권한 |

최소 권한으로 둔 이유: 이 사이트에는 실습용 SQL 주입 취약점이 일부러 들어 있습니다(로그인, 비회원 조회).
`FILE` 권한이 있으면 주입으로 `LOAD_FILE()`/`INTO OUTFILE`(서버 파일 읽기·쓰기, SQL 기반 웹셸 작성)이
가능해져 실습 범위를 넘고, DDL이 있으면 주입으로 테이블을 지울 수 있습니다. 앱은 CRUD만 하면 되므로
나머지는 주지 않아 **DB 권한으로도 주입 피해범위를 제한**합니다.

### 3-4. 테이블과 기초 데이터 — 완료

적용 순서는 `00_setup.sql → schema.sql → seed.sql` 이며, 세 파일 모두 `php/db/`에 있습니다.

```bash
mysql -u root -p < php/db/00_setup.sql                                   # DB·계정
mysql -u root --default-character-set=utf8mb4 hanbit < php/db/schema.sql # 테이블 17개 (DDL)
mysql -u root --default-character-set=utf8mb4 hanbit < php/db/seed.sql   # 기초 데이터
```

- `schema.sql`은 맨 앞에서 `hb_` 테이블 17개를 전부 지우고 다시 만듭니다(DDL만, 데이터 없음).
  **처음 한 번만.** 운영 중 다시 실행하면 회원·예약이 사라집니다.
- `seed.sql`에 기초 데이터가 모여 있습니다(역/열차종/호차/쿠폰/체험계정/공지/FAQ/여행상품/**유실물 40건**).
- `--default-character-set=utf8mb4`를 빼면 한글 기초 데이터가 깨집니다.

> 요청 당시에는 스키마+데이터가 한 파일(`hb_schema_mysql.sql`)이고 유실물 40건이 PostgreSQL용
> 별도 시드로 빠져 있었으나, 지금은 위처럼 **DDL(`schema.sql`)과 데이터(`seed.sql`)가 분리**되고
> **유실물 40건도 `seed.sql`에 통합**되었습니다. 별도 유실물 시드 적용 단계는 필요 없습니다.

### 3-5. 적용하지 말 것

- 저장소 루트의 `db/`(`db/schema.sql`, `db/seed/…`, `db/migrations/…`)는 **PostgreSQL 판 잔여물**입니다.
  MariaDB에는 적용하지 않습니다(혼동 방지용으로만 남겨 둠).

## 4. 확인 (db-server에서) — 통과

```sql
SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='hanbit';   -- 17 (002_admin.sql 적용 전의 운영 DB는 16)
SELECT COUNT(*) FROM hanbit.hb_stations;      -- 20
SELECT COUNT(*) FROM hanbit.hb_train_types;   -- 3
SELECT COUNT(*) FROM hanbit.hb_train_cars;    -- 19
SELECT COUNT(*) FROM hanbit.hb_notices;       -- 8
SELECT COUNT(*) FROM hanbit.hb_faqs;          -- 10
SELECT COUNT(*) FROM hanbit.hb_lost_items;    -- 40
SELECT user, host FROM mysql.user WHERE user='hanbit_app';   -- 10.0.30.10 한 줄만
SELECT station_name FROM hanbit.hb_stations LIMIT 3;   -- 한글이 깨지지 않아야 함
```

> 관리자 계정: 기초 데이터에는 직원이 없었고, 전환 후 `admin` 계정을 직원(STAFF)으로 추가했습니다.

## 5. 접속정보 (최종)

| 항목 | 값 |
| --- | --- |
| 호스트 | 10.0.20.10 |
| 포트 | 3306 |
| DB 이름 | hanbit |
| 계정 | hanbit_app |
| 비밀번호 | **문서·채팅·git에 적지 않음.** `/var/www/hanbit/.env`의 `HB_DB_PASSWORD`에만 존재 |

`.env`는 `was` 계정과 웹 서버만 읽을 수 있고 git에 올라가지 않습니다(`HB_DB_HOST`도 `10.0.20.10`).

## 6. 접속 확인 (was-server에서)

was-server에는 `mysql` 명령이 없어서 PHP로 확인합니다.

```bash
cd /var/www/hanbit && php -r 'require "db.php"; var_dump(check_db());'
```

`bool(true)`면 접속·테이블·기초 데이터까지 정상. 실패 시 원인이 메시지로 나옵니다.

| 메시지 | 원인 |
| --- | --- |
| `Connection refused` | `bind-address`가 127.0.0.1이거나 MariaDB가 꺼져 있음 |
| 응답 없이 멈춤 | 방화벽이 3306을 막고 있음 |
| `Access denied` | 비밀번호가 다르거나 계정의 허용 주소가 10.0.30.10이 아님 |
| `필요한 테이블이 없습니다` | 스키마 파일 미적용 |

화면 확인: 체험 계정 `hanbit` / `hanbit1234`로 로그인되면 됩니다. 비밀번호 해시는 PostgreSQL 때와 같은 형식이라 그대로 통합니다.

참고: DB 연결이 안 된 상태에서 로그인하면 서버 오류가 아니라 "아이디 또는 비밀번호를 확인해 주세요"가 나옵니다(로그인 질의가 오류를 숨김). 연결 여부는 위 `check_db()`로 판단하세요.

## 7. PostgreSQL 정리

**→ 완료 (2026-12-06).** db-server에서 PostgreSQL 16 패키지와 데이터·설정 폴더를 백업 없이 지웠고(팀 결정),
방화벽의 5432 허용 규칙도 삭제했습니다. 방화벽에는 22(점프 호스트)와 3306(was-server)만 남아 있습니다.
부속 라이브러리(`libpq5` 등)는 해가 없어 그대로 두었습니다.

## 8. 알아 둘 것 (앞으로 스키마 변경 시)

- **시간대**: 앱이 접속할 때마다 `SET time_zone='+09:00'`을 실행합니다. 서버 시간대 설정은 바꾸지 않아도 됩니다.
- **직원 계정 추가**: `UPDATE hb_members SET role='STAFF' WHERE member_id='아이디';`
- **스키마를 바꿀 때**: `php/db/migrations/`에 번호를 붙인 파일로 남기고, PHP 코드가 컬럼 이름을 직접 쓰므로 was-server 담당과 맞춥니다.
- **정리 과제(급하지 않음)**: `hb_form_submissions`의 `form_id` 제약에 화면에서 이미 없앤 `group`, `season`이 남아 있습니다.

## 9. 관련 파일

| 파일 | 내용 |
| --- | --- |
| `php/db/00_setup.sample.sql` | DB·계정 생성 샘플 (`00_setup.sql`로 복사 후 비밀번호 입력) |
| `php/db/schema.sql` | MariaDB 스키마 (테이블 17개, DDL) |
| `php/db/seed.sql` | 기초 데이터 (유실물 40건 포함) |
| `php/db/migrations/002_admin.sql` | 관리자 페이지용 변경(이용 정지 상태, 작업 기록 테이블). 운영 DB에 한 번 적용, 새 DB는 `schema.sql`에 포함 |
| `php/db.php` | 앱의 DB 연결 방식, `check_db()` |
| `php/.env.sample` | 접속 설정 샘플. `.env`로 복사해 채움(실제 `.env`는 git 제외) |
| `php/config.php` | `.env`를 읽어 `HB_DB_*` 등으로 넘기는 설정 로더 |
| `db/` (저장소 루트) | PostgreSQL 판 잔여물 — MariaDB에는 적용 안 함 |
