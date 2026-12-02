# 한빛철도 DB 적용 결과 (백엔드 작업자 인계용)

작성일 2026-11-30. db-server를 한빛철도 전용으로 바꾼 결과와, was-server 백엔드를 붙일 때 알아야 할 내용입니다.
테이블 정의의 근거는 `한빛철도_DB스키마.docx`이고, 이 문서는 "실제 서버에 무엇이 적용되어 있는가"만 다룹니다.

## 1. 현재 상태 요약

- db-server(10.0.20.10)의 PostgreSQL 16.15에 한빛철도 전용 DB와 전용 계정을 만들었습니다.
- 명세서의 테이블 16개, 인덱스, 기초 데이터를 모두 적용했습니다.
- 루키즈은행 DB(`vulnerable_bank`)와 계정(`bankapp`)은 삭제했습니다. 백업은 없습니다(의도한 것).
- was-server의 코드와 `/opt/rookiesbank/.env`는 건드리지 않았습니다. **아직 삭제된 은행 DB를 가리키고 있습니다.**

## 2. 접속 정보

| 항목 | 값 |
| --- | --- |
| 호스트 / 포트 | 10.0.20.10 / 5432 |
| DB 이름 | `hanbit` (UTF8, en_US.UTF-8) |
| 계정 | `hanbit_app` (DB 소유자, 슈퍼유저 아님, DB·계정 생성 권한 없음) |
| 비밀번호 | 문서에 적지 않음. was-server의 `/home/was/hanbit_db.env`에 있음 |
| 인증 방식 | scram-sha-256 |
| 허용 출발지 | 10.0.30.10/32 (was-server)만 |

`/home/was/hanbit_db.env`(권한 600, 소유자 was)의 형식은 기존 `.env`와 같은 키입니다.

```
DB_HOST=10.0.20.10
DB_PORT=5432
DB_NAME=hanbit
DB_USER=hanbit_app
DB_PASSWORD=...
```

db-server의 `pg_hba.conf`에서 was-server를 허용하는 줄은 아래 하나입니다. DB 이름이나 계정 이름을 바꾸면 이 줄도 바꿔야 접속됩니다.

```
host    hanbit  hanbit_app      10.0.30.10/32           scram-sha-256
```

db-server는 SSH(22번)가 닫혀 있습니다. `pg_hba.conf` 수정이나 계정·DB 생성처럼 관리자 권한이 필요한 작업은 ESXi 콘솔에서 `sudo -u postgres psql`로 해야 합니다. 테이블 생성·변경은 `hanbit_app`이 소유자라서 was-server에서 5432번으로 할 수 있습니다.

## 3. 적용된 내용

적용에 쓴 파일(이 폴더에 있음):

| 파일 | 내용 |
| --- | --- |
| `hb_schema.sql` | `한빛철도_DB스키마.docx`의 SQL 그대로. 테이블 16개, 인덱스 8개, 기초 데이터 9종 |
| `hb_seed_lost_items.sql` | 유실물 40건. 화면의 `LOST` 생성 로직을 기준일 2026-11-30로 실행한 결과 |

적용 후 행 수:

| 테이블 | 행 수 | 테이블 | 행 수 |
| --- | --- | --- | --- |
| hb_stations | 20 | hb_members | 1 (체험 계정 `hanbit`) |
| hb_train_types | 3 | hb_member_coupons | 1 (NEW10, 미사용) |
| hb_train_cars | 19 | hb_reservations | 0 |
| hb_coupons | 1 | hb_reservation_legs | 0 |
| hb_notices | 8 | hb_reservation_seats | 0 |
| hb_faqs | 10 | hb_cart_items | 0 |
| hb_lost_items | 40 | hb_form_submissions | 0 |
| hb_travel_packages | 4 | hb_page_views | 0 |

확인한 것:

- 한글 값(역 이름, 상태값)이 깨지지 않고 저장됨.
- 체험 계정 `hanbit`의 `password_hash`가 werkzeug `check_password_hash`로 `hanbit1234`와 일치함(was-server의 venv에서 확인).
- 같은 열차·호차·좌석을 두 번 넣으면 `hb_seat_live_uq` 위반으로 거부되고, 앞 좌석을 `released = true`로 바꾸면 다시 들어감. 시험 데이터는 롤백해서 남아 있지 않음.

## 4. 삭제된 것과 이름이 달라진 것

은행 DB 안에는 은행 테이블 10개 외에 `hb_`로 시작하는 테이블 13개가 먼저 만들어져 있었습니다. 명세서와 이름이 달랐고, DB를 지우면서 함께 사라졌습니다. 예전 이름을 쓰는 코드가 있다면 명세서 이름으로 바꿔야 합니다.

| 예전에 있던 이름 | 지금(명세서) |
| --- | --- |
| `hb_users` | `hb_members` |
| `hb_user_coupons` | `hb_member_coupons` |
| `hb_forms` | `hb_form_submissions` |
| `hb_views` | `hb_page_views` |
| `hb_withdrawn_ids` | 테이블 없음. `hb_members.status = 'WITHDRAWN'` |

위 대응은 이름과 명세서의 매핑 표를 보고 추정한 것입니다. 예전 테이블의 컬럼 구조는 확인하지 않고 삭제했습니다.
예전에 없던 테이블: `hb_notices`, `hb_faqs`, `hb_lost_items`, `hb_travel_packages`.

## 5. 백엔드를 붙일 때 할 일과 주의점

1. **접속 정보 교체**: 서비스가 읽는 `.env`의 `DB_NAME`, `DB_USER`, `DB_PASSWORD`를 `/home/was/hanbit_db.env` 값으로 바꿉니다. 지금 `/opt/rookiesbank/.env`는 `vulnerable_bank` / `bankapp`이라 접속이 거부됩니다.
2. **현재 서비스는 재시작하면 올라오지 않습니다.** `rookiesbank.service`는 지금 떠 있고 첫 화면도 200으로 응답하지만(정적 파일), 이미 끊긴 DB 연결을 쥐고 있을 뿐입니다. 재시작하면 연결 풀 생성 단계에서 실패합니다.
3. **은행 코드의 `init_db()`를 새 DB에 돌리지 않습니다.** `database.py`의 `init_db()`는 `users`, `loans`, `transactions` 등 은행 테이블을 만듭니다. `.env`만 바꾸고 기존 코드를 그대로 재시작하면 `hanbit` DB에 은행 테이블이 생깁니다.
4. **금액 반올림**: `r100`은 `floor(n/100 + 0.5) * 100`으로 구현합니다. Python `round()`는 50원을 짝수 쪽으로 맞춰 화면과 금액이 달라집니다(18,850원 → 화면 18,900원, `round()` 18,800원).
5. **난수 로직 포팅 검증값**: 화면의 `hash`·`rng`를 Python으로 옮겼을 때 아래 값이 나오면 맞게 옮긴 것입니다. 브라우저의 실제 JS 결과와 대조했습니다.
   - `hash('lost-items')` = 2685085725
   - `rng(hash('lost-items'))`의 처음 세 값 = 0.954041, 0.517958, 0.998210
   - 주의: JS의 `Math.imul`, `<<`, `|0`은 32비트 정수 연산입니다. Python에서는 매 단계 `& 0xFFFFFFFF`가 필요합니다.
6. **유실물 날짜는 고정값**입니다. 화면은 매일 "오늘 기준 며칠 전"으로 다시 계산하지만, DB에는 2026-11-30 기준 날짜가 들어 있습니다(2026-11-04 ~ 2026-11-29). 상태("보관 중"/"경찰서 이관")는 조회 시점에 `found_on`으로 계산합니다.
7. **psql로 한글을 넣을 때**는 `PGCLIENTENCODING=UTF8`을 지정합니다.

## 5-1. was-server에 남아 있는 루키즈은행 이름

루키즈은행은 완전히 버리기로 했으므로, 백엔드를 교체할 때 아래 이름도 한빛철도 것으로 바꿉니다. DB 쪽에는 은행 이름이 남아 있지 않습니다.

| 남아 있는 것 | 현재 | 비고 |
| --- | --- | --- |
| 서비스 | `rookiesbank.service` | `EnvironmentFile`과 `ExecStart`가 아래 폴더를 가리킴 |
| 앱 폴더 | `/opt/rookiesbank` | `.env`가 여기 있음(은행 DB 접속값) |
| 예전 폴더 | `/opt/rookiesbank_backup_1128`, `/opt/rookiesbank_hanbit_phase1` | 필요 없으면 삭제 |
| 로그 폴더 | `/var/log/rookiesbank` (`web_access.json`) | 요구사항 정의서의 안은 `/var/log/hanbit/access.log` |

- 폴더를 새로 만든다면(예: `/opt/hanbit`) 5번 1항의 "`.env` 값 교체"는 이렇게 바뀝니다: `/opt/rookiesbank/.env`를 고치지 않고, 새 폴더에 `.env`를 만들어 `DB_HOST`, `DB_PORT`, `DB_NAME=hanbit`, `DB_USER=hanbit_app`, `DB_PASSWORD`(`/home/was/hanbit_db.env`의 값)를 넣습니다. 예전 폴더 `/opt/rookiesbank`는 고쳐 쓰지 않고 **통째로 삭제**합니다(보존·백업하지 않음). 삭제 전에 챙길 것은 한빛철도 화면 파일뿐입니다: `static/hanbit_index.html`, `static/logo_hanbit.png`, `static/logo_hanbit_dark.png`, `static/logo_l7.png`, `static/favicon.png`를 새 폴더로 옮깁니다. 값이 옮겨진 `/home/was/hanbit_db.env`도 지웁니다.
- 서비스 이름과 폴더를 바꾸면 서비스 파일 안의 경로(`WorkingDirectory`, `EnvironmentFile`, `ExecStart`)도 함께 바꿔야 합니다.
- 로그 경로를 바꾸면 Splunk 수집 설정의 경로도 같이 바꿔야 로그가 끊기지 않습니다(6번 담당과 맞출 것).
- web-waf는 10.0.30.10:5000으로 넘기므로, 포트만 그대로면 이름 변경의 영향을 받지 않습니다.

## 6. 처음 상태로 되돌리는 방법

`hb_schema.sql`은 `CREATE TABLE`만 있어서 두 번 실행하면 오류가 납니다. 테이블을 전부 비우고 다시 만들려면 was-server에서 아래 순서로 실행합니다.

```bash
set -a; . ~/hanbit_db.env; set +a; export PGPASSWORD="$DB_PASSWORD" PGCLIENTENCODING=UTF8
psql -h "$DB_HOST" -U "$DB_USER" -d "$DB_NAME" -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"
psql -h "$DB_HOST" -U "$DB_USER" -d "$DB_NAME" -v ON_ERROR_STOP=1 -f hb_schema.sql
psql -h "$DB_HOST" -U "$DB_USER" -d "$DB_NAME" -v ON_ERROR_STOP=1 -f hb_seed_lost_items.sql
```

첫 줄의 `DROP SCHEMA`는 예약·회원 데이터까지 전부 지웁니다. 두 SQL 파일은 was-server에 올려 두지 않았으므로, 실행 전에 이 폴더에서 복사해야 합니다.
