# 한빛철도 승차권예매 — APM(PHP + Apache + MariaDB) 버전

SK Shieldus Rookies 보안관제 교육용 **격리 실습망 전용** 표적입니다.
기존 Flask + PostgreSQL 버전을 **Apache + PHP + MariaDB(APM)** 스택으로 이식했고,
2026-12-03부터 was-server에서 이 PHP 판이 운영 중입니다(Flask 판은 내렸습니다).

> ⚠️ **격리 실습망 전용 — 외부 네트워크에 절대 노출하지 마세요.**
> 의도적 취약점(로그인 Blind SQLi, 비회원조회 UNION SQLi, 관리자 문의 상세 저장형 XSS, 고객의 소리 첨부 파일 업로드→웹셸)을 포함합니다.

---

## 1. 필요 환경

| 구성 | 요구사항 |
|------|----------|
| 웹서버 | Apache 2.4+ (mod_rewrite 활성화) |
| PHP | **8.x** + 확장: `pdo_mysql`, `mbstring`, (`curl` 선택) |
| DB | MariaDB 10.5+ 또는 MySQL 8.0+ |

XAMPP를 쓰면 위가 한 번에 설치됩니다. 확장 확인:

```
php -m | findstr /I "pdo_mysql mbstring"
```

---

## 2. 설치 순서

### (1) 소스 배치
`was/` 폴더를 웹 루트에 둡니다. 예) `C:\xampp\htdocs\hanbit\`
- 접속 URL은 배치 위치에 따릅니다: 웹루트 하위 `hanbit/` 이면 `http://localhost:8080/hanbit/`
- `.htaccess` 는 배치 경로와 무관하게 그대로 씁니다(`RewriteBase` 없음).
- 실습 서버(was-server) 배치는 [`deploy/README.md`](deploy/README.md) 를 따르세요.

### (2) DB 계정·스키마 구축
DB 서버에서 저장소 루트의 [`db/`](../db/) 폴더를 준비하고 그 상위 디렉터리에서 아래 명령을 순서대로 실행합니다. 새 DB에만 적용하세요. 기존 DB는 [변경 SQL](../db/migrations/)을 사용합니다.

```
# 1) DB + 앱 계정 생성 (앱 계정은 CRUD 전용, 비밀번호를 먼저 정한다)
cp db/00_setup.sample.sql db/00_setup.sql
#   → db/00_setup.sql 을 열어 'CHANGE_ME' 를 원하는 비밀번호로 수정
#   (서버 배포 시 접속 호스트가 'hanbit_app'@'10.0.30.10' 로 제한됨. 로컬은 파일 하단 주석 참고)
mysql -u root -p < db/00_setup.sql

# 2) 스키마(테이블 17개) 적용
mysql -u root --default-character-set=utf8mb4 hanbit < db/schema.sql

# 3) 기초 데이터(시드) 적용
mysql -u root --default-character-set=utf8mb4 hanbit < db/seed.sql
```

> 적용 순서는 **00_setup → schema → seed** 입니다. 경로에 공백/한글이 있으면 ASCII 경로에서
> 실행하세요. 파일 내 `SET NAMES utf8mb4` 와 `--default-character-set=utf8mb4` 로 한글 시드가 보존됩니다.

검증(테이블 17, 역 20이면 정상):
```
mysql -u root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='hanbit';"
mysql -u root -N -e "SELECT COUNT(*) FROM hanbit.hb_stations;"
```

### (3) 앱 접속정보 설정 (.env)
WAS 서버에서 `.env.sample`이 있는 애플리케이션 디렉터리로 이동합니다.
```
cp .env.sample .env
#   → .env 의 HB_DB_PASSWORD 를 (2)에서 정한 비밀번호와 동일하게 입력
#   → HB_DB_HOST 를 환경에 맞게: 로컬 127.0.0.1 / 실습망 서버 10.0.20.10
```
접속정보는 `config.php` 가 같은 폴더의 `.env` 에서 읽습니다. 코드에는 비밀번호가 없으며,
**로컬↔서버 전환은 `.env` 의 `HB_DB_HOST` 값만** 바꾸면 됩니다. `.env` 는 `.gitignore` 로
커밋에서 제외됩니다(비밀번호 평문·git 금지). `config.php` 자체는 비밀정보가 없어 커밋됩니다.

### (4) Apache 설정
- `httpd.conf` 에서 mod_rewrite 활성화:
  ```
  LoadModule rewrite_module modules/mod_rewrite.so
  ```
- 웹 루트 `<Directory>` 블록에 `AllowOverride All` (.htaccess 적용):
  ```
  <Directory "C:/xampp/htdocs">
      AllowOverride All
      Require all granted
  </Directory>
  ```
- Apache 재시작 후 접속.

### (5) 동작 확인
- 브라우저로 접속 → 메인 페이지 표시
- 체험 계정 **`hanbit` / `hanbit1234`** 로 로그인 → 마이페이지

---

## 3. 구조

```
was/
├─ index.php            단일 진입점(프런트 컨트롤러): 라우팅·세션·접근로그·정적서빙
├─ .htaccess            mod_rewrite — 모든 요청을 index.php 로
├─ config.php           공통 설정 (.env 에서 DB 접속정보 로드, 비밀정보 없음)
├─ .env.sample          DB 접속 환경변수 템플릿 → .env 로 복사해 사용
├─ db.php               PDO 연결 + 쿼리 헬퍼(execute_query/_transaction/_raw_*/check_db)
├─ hanbit_index.html    화면 파일(모든 화면 주소가 이 파일을 내려받는다)
├─ deploy/              was-server 설치 스크립트·Apache 설정
├─ lib/
│  ├─ pages.php         화면 주소 표(화면 이름 → URL) + 예전 API 주소 표
│  ├─ security.php      werkzeug 호환 비밀번호 해시(pbkdf2:sha256)
│  ├─ trains.php        열차 생성 알고리즘(hash32·mulberry32)
│  ├─ accesslog.php     JSON 라인 접근 로그(비밀번호 마스킹)
│  ├─ http.php          공통 헬퍼 + 라우터
│  └─ domain.php        예약 도메인 헬퍼(validate_legs/booked_set/refund 등)
├─ api/                 엔드포인트(auth/search/pay/guest/reservations/cart/forms/mileage/content)
└─ admin/               관리자 페이지(/admin/…). 직원(STAFF) 전용, 서버가 HTML 을 그린다 → admin/README.md

db/  (저장소 루트)
   ├─ 00_setup.sample.sql   DB·계정(CRUD 전용) 생성 샘플 → 00_setup.sql 로 복사해 사용
   ├─ schema.sql            테이블 정의 17개 (MariaDB). 운영 중인 DB 에 다시 실행하면 전부 지워진다
   ├─ seed.sql              기초 데이터(시드)
   └─ migrations/           운영 중인 DB 에 한 번씩 적용하는 변경 SQL (새 DB 는 schema.sql 에 포함)
```

---

## 3-1. URL 구조

화면마다 분류별 주소가 있고, 화면을 옮길 때마다 서버로 GET 요청이 갑니다(접근 로그에 `page` 로 남음).
전체 표는 [`lib/pages.php`](lib/pages.php) 한 곳에 있습니다.

| 분류 | 화면 주소 | API |
|------|-----------|-----|
| 승차권 | `/ticket/book`, `/ticket/search`, `/ticket/seat`, `/ticket/pay`, `/ticket/reserved`, `/ticket/refund` … | `/api/ticket/search`, `/seats`, `/pay`, `/reservations/…` |
| 비회원 | `/guest/ticket`, `/guest/history` … | `/api/guest/ticket` ★ |
| 회원·로그인 | `/member/login`, `/member/signup`, `/member/mileage` … | `/api/auth/login` ★, `/api/auth/signup`, `/api/auth/logout` |
| 마이페이지 | `/mypage`, `/mypage/cart`, `/mypage/edit`, `/mypage/password` … | `/api/member/me`, `/api/member/cart`, `/api/member/mileage` |
| 고객서비스 | `/customer/notice/{번호}`, `/customer/voc`, `/customer/lost/{번호}` … | `/api/customer/forms`, `/api/content/notices`, `/api/content/lost`, `/api/content/view` |
| 이용안내·역·열차 | `/guide/faq/{번호}`, `/station/info/{역}`, `/train/seatmap` … | `/api/content/faqs` |
| 회사·약관 | `/about`, `/travel/{번호}`, `/policy/terms` … | `/api/content/travel` |
| 관리자 | `/admin/voc/{접수번호}` ★, `/admin/members`, `/admin/notices`, `/admin/content/…` (서버가 그리는 별도 화면) | — |

공지·FAQ·유실물·여행상품은 관리자 페이지에서 고치면 `/api/content/*` 를 거쳐 일반 사이트에 바로 보입니다.

★ 의도적 취약점이 있는 곳. 예전 주소(`/api/login`, `/api/guest-ticket` 등)와 `/#book` 같은 해시 주소도
당분간 받아 줍니다(API 는 로그에 `legacy=1`). 표는 `lib/pages.php` 의 `HB_API_LEGACY`.

## 4. 원본(Flask/PostgreSQL) 대비 주요 변경

- **비밀번호 해시**: werkzeug `pbkdf2:sha256` 포맷을 PHP로 이식 → 기존 시드 계정 그대로 사용.
- **DB 이식**: `SERIAL→AUTO_INCREMENT`, `BOOLEAN→TINYINT(1)`, `TIMESTAMPTZ→DATETIME`(KST 고정),
  `JSONB→JSON`, 부분 유니크 인덱스 → 생성컬럼(`live_key`)+UNIQUE,
  `ON CONFLICT→ON DUPLICATE KEY UPDATE`, `RETURNING`→UPDATE 후 SELECT, `ILIKE→LIKE`,
  `data->>'k'`→`JSON_UNQUOTE(JSON_EXTRACT())`.
- **SQL 주입 2곳**만 raw 헬퍼(`execute_raw_login`/`execute_raw_guest`)로 유지, 나머지는 전부 PDO 바인딩.
- **저장형 XSS 1곳**: 관리자 문의 상세(`admin/views/voc_detail.php`)가 고객의 소리 본문을 이스케이프 없이 출력.
  일반 사이트(SPA)에 본문 1차 인코딩(`vocGuard`)이 있으나 프록시·API 직접 호출로 우회된다(프런트 방어는 실제 방어가 아님).
  그 외 화면 출력은 전부 이스케이프(`admin_e`, 일반 사이트의 `esc`).
- **파일 업로드 1곳**: 고객의 소리 첨부(`api/forms.php` 의 `hb_store_upload`)가 확장자 검사 없이 올린 이름 그대로
  `/var/www/hanbit/uploads` 에 저장하고, `.htaccess` 가 `/uploads/` 를 직접 서빙·실행한다 → 웹셸 업로드.

---

## 5. 범위 / 주의

- **파일 업로드(웹셸) 취약점**: 고객의 소리 첨부(`/uploads/`). 그 외 입력은 전부 방어.
- 실제 결제는 이뤄지지 않는 실습용입니다.
- 외부 노출 금지: 필요 시 Apache를 `Listen 127.0.0.1:<port>` 로 제한하거나 방화벽으로 차단하세요.
