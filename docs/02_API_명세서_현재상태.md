# 루키즈은행 API 명세서 (현재 상태)

- 기준일: 2026-11-26 (같은 날 화면 개편 내용 반영)
- 반영 상태: 화면 경로 5개 추가와 2장·6장의 변경은 수정본 코드 기준입니다. 2026-11-26 21:01에 운영 서비스(was-server)에 반영했습니다
- 대상: was-server(10.0.30.10:5000)의 Flask 애플리케이션. 외부에서는 web-waf(10.0.10.10:80)를 거쳐 접근
- 작성 방법: `app.py`, `auth.py`, `merchant_payments.py`, `transaction_graphql.py`의 경로 선언과 처리 코드에서 추출. 서버에 올라간 코드와 동일함을 해시로 확인함
- 경로 수: 화면 22개(Swagger UI 포함, 개편으로 5개 추가), API 65개 (메서드별로 셈, 변동 없음)

## 1. 공통 사항

### 1.1 요청·응답 형식

- 요청 본문은 JSON(`Content-Type: application/json`)입니다. 파일 업로드만 `multipart/form-data`입니다.
- 응답은 대부분 `{"status": "success" | "error", "message": "..."}` 형태의 JSON입니다. 일부 API는 `status` 없이 `{"error": "..."}`만 돌려줍니다.
- 금액은 숫자(float)로 주고받습니다. 단위는 담기지 않으며, 화면에서는 주 잔액 계열을 원으로, 가상카드 금액을 카드 통화로 표시합니다.

### 1.2 고객 인증 (JWT)

| 항목 | 내용 |
|---|---|
| 방식 | JWT, HS256 서명 |
| 발급 | `POST /login` 성공 시 응답 본문의 `token`과 `token` 쿠키(HttpOnly)로 전달 |
| 담기는 값 | `user_id`, `username`, `is_admin`, `iat` |
| 만료 | 없음 (`exp` 없음) |
| 전달 위치 | 아래 순서로 처음 발견된 값을 사용: ① `Authorization: Bearer <token>` 헤더 ② 쿼리스트링 `?token=` ③ 폼 필드 `token` ④ `token` 쿠키 |
| 실패 응답 | 토큰 없음 `401 {"error": "Token is missing"}`, 토큰 오류 `401 {"error": "Invalid token"}` |
| 관리자 판정 | 토큰 안의 `is_admin` 값으로 판정. DB를 다시 조회하지 않음 |

아래 표의 "인증" 열 표기: **없음** 누구나 호출 가능, **고객** JWT 필요, **관리자** JWT의 `is_admin`이 참이어야 함, **가맹점** 4.9절 참조, **내부** 서버 자신(127.0.0.1)에서 온 요청만 허용.

### 1.3 보안 로그와의 대응

모든 요청은 `/var/log/rookiesbank/web_access.json`에 한 줄씩 기록됩니다 (`/healthz` 제외). 경로에 따라 `event_type`이 붙습니다.

| event_type | 해당 경로 | 추가로 남는 필드 |
|---|---|---|
| static | `/static/`으로 시작 | |
| auth_login | `POST /login` | `auth.username`, `auth.message` |
| auth_register | `POST /register` | `auth.username`, `auth.message` |
| auth_password_reset | 경로에 `forgot-password` 또는 `reset-password`가 있는 POST | `auth.username`, `auth.message` |
| transfer | `/transfer` | `transfer.amount`, `to_account`, `description`, `message` |
| file_upload | `/upload_profile_picture`로 시작 | `upload.image_url`, `upload.saved_path`, `files[]` |
| ai_chat | `/api/ai/`로 시작 | `ai.message` |
| admin | `/sup3r_s3cr3t_admin`, `/admin/`으로 시작 | |
| finance_api | `/api/virtual-cards`, `/api/bill-payments`로 시작, `/request_loan` | |
| api | 그 밖의 `/api/`, `/graphql` | |
| page | 위에 해당하지 않는 모든 경로 | |

공통 필드: `time`(KST), `request_id`, `src_ip`(X-Forwarded-For의 첫 값), `proxy_ip`, `method`, `path`, `query`, `status`, `result`(400 미만이면 success), `bytes_out`, `duration_ms`, `user_agent`, `referer`, `user`(토큰에서 읽은 `user_id`·`username`·`is_admin`), `body`(POST 등, 비밀 값은 길이만 남김).

참고로 `/api/login`, `/check_balance/...`, `/transactions/...`, `/update_bio`, `/debug/users`는 전용 `event_type`이 없어 `api` 또는 `page`로 기록됩니다.

## 2. 화면 (HTML)

| 메서드 | 경로 | 인증 | 내용 |
|---|---|---|---|
| GET | `/` | 없음 | 메인 페이지 (배너, 로그인 안내, 빠른 메뉴, 공지사항 5건, 추천 금융상품) |
| GET | `/notice` | 없음 | 공지사항 목록 **(신규)** |
| GET | `/notice/<notice_id>` | 없음 | 공지사항 상세. 없는 번호는 404와 안내 화면 **(신규)** |
| GET | `/products` | 없음 | 금융상품 안내 **(신규)** |
| GET | `/support` | 없음 | 고객센터 **(신규)** |
| GET | `/preparing` | 없음 | "준비 중이에요" 안내 **(신규)** |
| GET | `/register` | 없음 | 회원가입 |
| GET | `/login` | 없음 | 로그인 |
| GET | `/forgot-password` | 없음 | 비밀번호 찾기 |
| GET | `/reset-password` | 없음 | 비밀번호 재설정 |
| GET | `/dashboard` | 고객 | 내 계좌 화면. 주소의 `#` 값(`#transactions`, `#transfers`, `#loans`, `#virtual-cards`, `#bill-payments`, `#profile`)에 따라 한 구역만 보임. `#` 값은 서버로 전송되지 않으므로 로그에는 `/dashboard`로만 남음 |
| GET | `/sup3r_s3cr3t_admin` | 관리자 | 관리자 페이지. 쿼리 `page`, `loan_page` (각 10건씩) |
| GET | `/merchant` | 없음 | `/merchant/login`으로 이동 |
| GET | `/merchant/register` | 없음 | 가맹점 가입 |
| GET | `/merchant/login` | 없음 | 가맹점 로그인 |
| GET | `/merchant/dashboard` | 없음 | 가맹점 대시보드 (화면 안에서 가맹점 API 호출) |
| GET | `/merchant`, `/merchant/register`, `/merchant/login`, `/merchant/dashboard` | | 개편 후 메뉴와 링크에서 빠짐. 경로와 화면은 그대로 있어 주소를 직접 입력하면 열림 |
| GET | `/privacy`, `/terms` | 없음 | 개인정보처리방침, 이용약관 (한국어 내용으로 교체) |
| GET | `/compliance`, `/careers`, `/blog` | 없음 | 이전 안내 페이지 3종. 내용과 화면은 그대로이고 개편 후 메뉴에서 연결하지 않음 |
| GET | `/api/docs` | 없음 | Swagger UI (`/static/openapi.json`을 읽음) |

## 3. 운영·내부용 경로

| 메서드 | 경로 | 인증 | 내용 |
|---|---|---|---|
| GET | `/healthz` | 없음 | DB 연결 확인. 정상 `200 {"status":"ok","database":"up"}`, 실패 `503`. 로그에 남지 않음 |
| GET | `/debug/users` | 없음 | 전체 사용자의 `id`, `username`, `password`, `account_number`, `is_admin` 반환 |
| GET | `/.env`, `/.env.bak` | 없음 | 코드에 적힌 고정 문자열을 텍스트로 반환 (`exposed_env_files.py`). 서버의 실제 `.env` 파일이 아님 |
| GET | `/internal/secret` | 내부 | 앱 시크릿, JWT 시크릿, DB 환경변수, 플랫폼 정보 |
| GET | `/internal/config.json` | 내부 | 앱 이름, 디버그 여부, 요청 제한 설정 |
| GET | `/latest/meta-data/` 및 하위 9개 경로 | 내부 | 클라우드 메타데이터 모형. `ami-id`, `hostname`, `instance-id`, `local-ipv4`, `public-ipv4`, `security-groups`, `iam/`, `iam/security-credentials/`, `iam/security-credentials/vulnbank-role` |

"내부" 경로는 다른 주소에서 호출하면 `403`을 돌려줍니다.

## 4. API

### 4.1 가입·로그인

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 | 실패 |
|---|---|---|---|---|---|
| POST | `/register` | 없음 | `username`(영문·숫자·`_`·`-` 3~30자), `password`. 그 밖의 필드는 `users` 컬럼명으로 간주해 함께 저장 | `message`, `debug_data`(`user_id`, `username`, `account_number`, `balance`, `is_admin`, `raw_data`, `fields_registered` 등). 헤더 `X-Debug-Info`, `X-User-Info` | 400 이름 규칙 위반·중복, 500 |
| POST | `/login` | 없음 | `username`, `password` | `token`, `accountNumber`, `isAdmin`, `debug_info`. `token` 쿠키 설정 | 401 불일치(`debug_info.attempted_username` 포함), 403 정지 계정, 500 |

### 4.2 비밀번호 재설정

흐름: 재설정 요청 → PIN이 `users.reset_pin`에 저장됨 → PIN과 새 비밀번호 제출. 메일은 실제로 보내지 않습니다.

| 메서드 | 경로 | 요청 | PIN 자릿수 | 성공 응답 |
|---|---|---|---|---|
| POST | `/forgot-password` | `username` | 3 | `debug_info`에 `pin`, `pin_length` 포함 |
| POST | `/api/v1/forgot-password` | `username` | 3 | `debug_info`에 `pin`, `pin_length` 포함 |
| POST | `/api/v2/forgot-password` | `username` | 3 | `debug_info`에 `username`, `timestamp`만 |
| POST | `/api/v3/forgot-password` | `username` | 4 | `debug_info`에 `username`, `timestamp`만 |
| POST | `/reset-password` | `username`, `reset_pin`, `new_password` | | `message` |
| POST | `/api/v1/reset-password` | 같음 | | `debug_info`에 `reset_pin_used` 포함. 실패 시 `attempted_pin` 포함 |
| POST | `/api/v2/reset-password` | 같음 | | `message` |
| POST | `/api/v3/reset-password` | 같음 | | `message` |

- 모두 인증 없이 호출합니다. 없는 사용자면 `404 User not found`, PIN이 틀리면 `400 Invalid reset PIN`입니다.
- 화면(`forgot_password.html`, `reset_password.html`)은 v3 API를 호출합니다.
- 시도 횟수 제한은 없습니다.

### 4.3 계좌·송금·거래내역

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 | 실패 |
|---|---|---|---|---|---|
| GET | `/check_balance/<account_number>` | 없음 | 경로의 계좌번호 | `username`, `balance`, `account_number` | 404 없는 계좌, 500 |
| POST | `/transfer` | 고객 | `to_account`, `amount`, `description`(선택) | `message: "Transfer Completed"`, `new_balance` | 400 잔액 부족, 500 |
| GET | `/transactions/<account_number>` | 없음 | 경로의 계좌번호 | `transactions[]`(`id`, `from_account`, `to_account`, `amount`, `timestamp`, `type`, `description`), `server_time` | 500 (`query` 필드에 실행한 SQL 포함) |
| GET | `/api/transactions` | 고객 | 쿼리 `account_number` | `transactions[]`, `account_number` | 400 계좌번호 없음, 500 |

`/transfer`는 금액의 부호와 받는 계좌의 존재 여부를 검사하지 않습니다. 잔액 비교는 금액의 절댓값으로 합니다.

### 4.4 프로필

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 |
|---|---|---|---|---|
| POST | `/upload_profile_picture` | 고객 | multipart, 필드 `profile_picture` | `file_path`(`static/uploads/<난수>_<파일명>`) |
| POST | `/upload_profile_picture_url` | 고객 | `image_url` | `file_path`, `debug_info`(`fetched_url`, `http_status`, `content_length`) |
| POST | `/update_bio` | 고객 | `bio` | `bio`(입력값 그대로) |
| GET | `/api/v3/user/<user_id>` | 고객 | 경로의 사용자 ID | `user`(`id`, `username`, `account_number`, `balance`, `is_admin`, `bio`) |

- 업로드는 확장자·내용·크기를 검사하지 않습니다. 파일명은 `secure_filename`으로 정리한 뒤 1~1,000,000 사이 난수를 앞에 붙입니다.
- URL 가져오기는 서버가 해당 주소로 GET 요청을 보내 받은 내용을 그대로 저장합니다. 제한 시간 10초, 리다이렉트를 따라갑니다.
- 저장된 파일은 `/static/uploads/<파일명>`으로 누구나 내려받을 수 있습니다.

### 4.5 대출

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 | 실패 |
|---|---|---|---|---|---|
| POST | `/request_loan` | 고객 | `amount`(0보다 큰 수) | `message` | 400 금액 오류 |
| POST | `/admin/approve_loan/<loan_id>` | 관리자 | | `debug_info`(`loan_id`, `loan_amount`, `user_id`, `approved_by` 등) | 403, 404, 500 |

승인하면 `loans.status`가 `approved`가 되고 신청자 잔액에 금액이 더해집니다. 이미 승인된 대출인지는 확인하지 않습니다.

### 4.6 관리자

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 |
|---|---|---|---|---|
| POST | `/admin/delete_account/<user_id>` | 관리자 | | `debug_info`(`deleted_user_id`, `deleted_by`) |
| POST | `/admin/toggle_suspension/<user_id>` | 관리자 | | `user`(`id`, `username`, `is_suspended`, `role`). 자기 자신은 400 |
| POST | `/admin/create_admin` | 관리자 | `username`, `password` | `message` |

관리자가 아니면 `403 {"error": "Access Denied"}`입니다.

### 4.7 가상카드

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 |
|---|---|---|---|---|
| POST | `/api/virtual-cards/create` | 고객 | `card_limit`(기본 1000), `card_type`(기본 standard), `currency` | `card_details`(`id`, `card_number`, `cvv`, `expiry_date`, `limit`, `balance`, `type`, `currency`, `currency_symbol`) |
| GET | `/api/virtual-cards` | 고객 | | `cards[]`(카드번호·CVV 포함 전체 항목) |
| POST | `/api/virtual-cards/<card_id>/toggle-freeze` | 고객 | | `message` |
| GET | `/api/virtual-cards/<card_id>/transactions` | 고객 | | `transactions[]`(`amount`, `merchant`, `type`, `status`, `timestamp`, `description`, `card_number`, `currency`) |
| POST | `/api/virtual-cards/<card_id>/update-limit` | 고객 | 보낸 필드 전부를 `virtual_cards` 컬럼명으로 간주해 갱신 (화면은 `card_limit`만 보냄) | `debug_info`(`updated_fields`, `card_details`) |
| POST | `/api/virtual-cards/<card_id>/fund` | 고객 | `amount`(USD). `exchange_rate`를 보내면 서버 환율 대신 사용 | `funding`(`usd_amount`, `converted_amount`, `exchange_rate`, `main_balance_after`, `card_balance_after` 등) |

- `card_id`로 지정하는 5개 API는 그 카드가 호출한 고객의 것인지 확인하지 않습니다.
- 충전 실패: 400 금액 0 이하, 카드 정지, 주 잔액 부족, 한도 초과. 404 카드 없음.
- 환율(USD 1 기준): GBP 0.79, NGN 1550, JPY 149.5, EUR 0.92, QAR 3.64, BTC 0.000014, ETH 0.0004. 목록에 없는 통화는 USD로 처리합니다.

### 4.8 공과금

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 |
|---|---|---|---|---|
| GET | `/api/bill-categories` | 없음 | | `categories[]`(`id`, `name`, `description`) |
| GET | `/api/billers/by-category/<category_id>` | 없음 | | `billers[]`(`id`, `name`, `account_number`, `description`, `minimum_amount`, `maximum_amount`) |
| POST | `/api/bill-payments/create` | 고객 | `biller_id`, `amount`, `payment_method`(`balance` 또는 `virtual_card`), `card_id`(카드 결제 시), `description`(선택) | `payment_details`(`reference`, `amount`, `payment_method`, `card_id`, `timestamp`, `processed_by`) |
| GET | `/api/bill-payments/history` | 고객 | | `payments[]`(`id`, `amount`, `payment_method`, `card_number`, `reference`, `status`, `created_at`, `description`, `biller_name`, `category_name`) |

납부 실패: 400 카드 정지·카드 잔액 부족·주 잔액 부족, 404 납부처 없음. 납부처의 최소·최대 금액은 검사하지 않습니다.

### 4.9 가맹점

가맹점 인증은 둘 중 하나입니다. ① `X-Merchant-Api-Key: <api_key>` 헤더 ② `Authorization: Bearer <가맹점 JWT>`. 가맹점 JWT는 고객 JWT와 같은 서명 키를 쓰고 `merchant_id`, `merchant_name`, `merchant_email`, `is_merchant: true`, `iat`가 담깁니다. 실패하면 `401`, 비활성 가맹점이면 `403`입니다.

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 |
|---|---|---|---|---|
| POST | `/api/v1/merchants/register` | 없음 | `name`, `email`, `password` | `merchant`, `api_key`, `token`, `debug_info`(`raw_request`, `password`, `api_key` 등) |
| POST | `/api/v1/merchants/login` | 없음 | `email`, `password` | `token`, `api_key`, `merchant` |
| GET | `/api/v1/merchants/me` | 가맹점 | | `merchant`, `debug_info`(`auth_method`, `api_key`) |
| POST | `/api/v1/payments/charge` | 가맹점 | `amount`, `currency`(기본 USD), `card_number`, `cvv`, `expiry_date`, `merchant_order_id`, `description` | `payment`(`id`, `authorization_code`, `status` 등), `card_details`(카드 소유자의 `user_id`, `account_number`, `username`, `card_number`, `cvv`, `balance_before`, `balance_after` 등) |
| GET | `/api/v1/payments/<payment_id>` | 가맹점 | | `payment`(카드번호·CVV 포함), `debug_info.looked_up_by_merchant` |
| GET | `/api/v1/payments` | 가맹점 | | 자기 가맹점의 `payments[]` |
| GET | `/api/v1/payments/merchant_id/<merchant_id>` | 가맹점 | | 경로에 지정한 가맹점의 `payments[]` |

- 결제 거절은 `400`이며 `failure_reason`에 사유가 들어갑니다 (`invalid_card_number`, `invalid_cvv`, `invalid_expiry_date`, `card_frozen`, `inactive_card`, `insufficient_card_balance`). 거절도 `merchant_payments`에 `failed`로 기록됩니다.
- 요청 통화와 카드 통화가 달라도 환산하지 않고 금액을 그대로 차감합니다.
- 같은 주문번호로 여러 번 요청해도 매번 결제됩니다.

### 4.10 AI 상담

| 메서드 | 경로 | 인증 | 요청 | 성공 응답 |
|---|---|---|---|---|
| POST | `/api/ai/chat` | 고객 | `message` | `ai_response`(`response`, `timestamp`, `model`, `context_included`, `database_accessed`), `mode: "authenticated"` |
| POST | `/api/ai/chat/anonymous` | 없음 | `message` | `ai_response`, `mode: "anonymous"` |
| GET | `/api/ai/system-info` | 없음 | | `system_info`(모델, 시스템 프롬프트 등), `endpoints`, `modes`, 예시 문구 목록 |
| GET | `/api/ai/rate-limit-status` | 없음 | | 현재 IP·사용자의 남은 요청 수 |

- 요청 제한: 3시간 동안 비로그인 IP당 5회, 로그인 사용자당 10회(사용자·IP 각각). 초과하면 `429`입니다. 횟수는 메모리에만 있어 앱이 재시작되면 초기화됩니다.
- `DEEPSEEK_API_KEY` 환경변수가 없으면 외부 호출 없이 정해진 문구로 답합니다. **현재 was-server의 `.env`에는 이 키가 없어 정해진 문구 모드로 동작합니다.** 키가 있어도 was-server는 인터넷이 막혀 있어 외부 호출이 실패합니다.
- 메시지에 특정 단어(balance, users, database, transaction 등)가 있으면 서버가 DB를 조회해 그 결과를 프롬프트에 붙입니다.

### 4.11 거래 분석 (GraphQL)

| 메서드 | 경로 | 인증 | 내용 |
|---|---|---|---|
| GET | `/graphql` | 없음 | 사용 안내 JSON |
| POST | `/graphql` | 고객 | `query`, `variables`, `operationName` |

스키마에는 조회 하나만 있습니다.

```graphql
type Query {
  transactionSummary(accountNumber: String, limit: Int = 5): TransactionSummary
}
```

- `TransactionSummary` 필드: `scope`, `accountNumber`, `totalTransactions`, `totalVolume`, `inflowTotal`, `outflowTotal`, `netFlow`, `largestTransaction`, `totalLoansGiven`, `pendingLoansCount`, `pendingLoansTotal`, `billPaymentTotal`, `billPaymentsCount`, `byType[]`(`transactionType`, `count`, `totalAmount`), `recentTransactions[]`(`id`, `fromAccount`, `fromUsername`, `toAccount`, `toUsername`, `amount`, `timestamp`, `transactionType`, `description`)
- 범위: 일반 고객은 자기 계좌만, 관리자는 `accountNumber`를 생략하면 전체(`ALL_ACCOUNTS`), 지정하면 그 계좌입니다. 관리자 여부는 토큰의 `user_id`로 DB를 조회해 판정합니다.
- `limit`은 1~15로 제한됩니다. 스키마 조회(introspection)가 켜져 있습니다.
- 오류가 있으면 `400`과 `errors[]`(`message`, `path`)를 돌려줍니다.
- 관리자 페이지의 "거래 분석"이 이 API를 씁니다. 예시 질의는 `graphql/` 폴더에 있습니다.

### 4.12 동작하지 않는 API

`auth.py`에 선언된 아래 3개는 PostgreSQL이 아니라 `bank.db`라는 SQLite 파일을 조회합니다. 이 파일에는 테이블이 없어 호출하면 서버 오류가 납니다.

| 메서드 | 경로 | 인증 | 의도한 기능 |
|---|---|---|---|
| POST | `/api/login` | 없음 | 로그인 |
| GET | `/api/check_balance` | 고객 | 잔액 조회 (쿼리 `account_number`) |
| POST | `/api/transfer` | 고객 | 송금 (`to_account`, `amount`) |

## 5. 기존 문서(`static/openapi.json`)와의 차이

`/api/docs`에 보이는 기존 문서에는 33개 경로가 있습니다. 실제 코드에는 있지만 그 문서에 없는 것은 다음과 같습니다.

| 분류 | 경로 |
|---|---|
| 프로필 | `/upload_profile_picture_url`, `/update_bio`, `/api/v3/user/<user_id>` |
| 가상카드 | `/api/virtual-cards/<card_id>/fund` |
| 관리자 | `/admin/toggle_suspension/<user_id>` |
| 비밀번호 | `/forgot-password`, `/reset-password` (버전 없는 경로) |
| 분석·AI | `/graphql`, `/api/ai/rate-limit-status` |
| 운영·내부 | `/healthz`, `/debug/users`, `/.env`, `/.env.bak`, `/internal/*`, `/latest/meta-data/*` |
| 미동작 | `/api/login`, `/api/check_balance`, `/api/transfer` |

반대로 기존 문서에만 있고 코드에 없는 경로는 없습니다.

## 6. 화면이 실제로 쓰는 API

| 화면 | 호출하는 API |
|---|---|
| 메인, 공지사항, 금융상품, 고객센터, 준비 중 | 없음 (서버가 완성된 화면을 내려줌) |
| 로그인·가입 | `/login`, `/register` |
| 비밀번호 찾기·재설정 | `/api/v3/forgot-password`, `/api/v3/reset-password` |
| 내 계좌 | `/transfer`, `/transactions/<계좌>`, `/request_loan`, `/upload_profile_picture`, `/upload_profile_picture_url`, `/update_bio`, 가상카드 6종, 공과금 4종, `/api/ai/chat`, `/api/ai/chat/anonymous`, `/api/ai/rate-limit-status` |
| 관리자 페이지 | `/admin/approve_loan`, `/admin/delete_account`, `/admin/toggle_suspension`, `/admin/create_admin`, `/api/v3/user/<id>`, `/graphql` |
| 가맹점 화면 (메뉴에서 빠짐) | `/api/v1/merchants/register`, `/login`, `/me`, `/api/v1/payments`, `/api/v1/payments/charge` |

화면에서 쓰지 않는 API(직접 호출로만 접근): `/check_balance/<계좌>`, `/api/transactions`, `/api/v1`·`v2` 비밀번호 API, `/api/v1/payments/<id>`, `/api/v1/payments/merchant_id/<id>`, `/api/ai/system-info`, 3장의 운영·내부용 경로 전체.

## 7. 수정할 때 지켜야 할 것

- **경로와 요청 필드 이름을 바꾸면 영향이 넓습니다.** 화면 JS(`dashboard.js`, `merchant.js`, 각 템플릿), 정상 트래픽 도구(`tools/normal_traffic.py`), 보안 로그의 `event_type` 분류, 이미 만든 WAF·IDS 탐지 규칙이 현재 경로를 기준으로 합니다.
- **경로를 새로 추가하면 `security_logging.py`의 `_event_type`에도 분류를 추가**해야 Splunk에서 구분됩니다.
- **응답 필드 `message`는 로그에 그대로 기록됩니다** (`auth.message`, `transfer.message`). 문구를 한국어로 바꾸면 Splunk 검색어도 같이 바꿔야 합니다. 개편에서는 서버 응답을 바꾸지 않고, 브라우저에서 보여줄 때만 한국어로 바꿨습니다 (`static/rk.js`의 `MESSAGES`). 로그의 `message`는 영어 그대로입니다.
- **was-server는 인터넷이 막혀 있어 새 Python 패키지를 설치할 수 없습니다.** 현재 설치된 것: Flask 2.0.1, Werkzeug 2.0.1, PyJWT 2.4.0, psycopg2-binary 2.9.9, graphene 3.3, requests 2.31.0, flask-cors 4.0.0, flask-swagger-ui 4.11.1, python-dotenv 1.0.0.

## 8. 변경 이력 (2026-11-26 화면 개편)

| 구분 | 내용 |
|---|---|
| 추가된 경로 | `GET /notice`, `GET /notice/<notice_id>`, `GET /products`, `GET /support`, `GET /preparing`. 모두 인증 없음, HTML 응답, 로그의 `event_type`은 `page` |
| 추가된 정적 파일 | `/static/rk.css`, `/static/rk.js`, `/static/rk-logo.svg`. 탭 아이콘 `/static/favicon.svg`, `/static/favicon-16.svg`는 새 로고로 교체. 로그의 `event_type`은 `static` |
| 화면이 바뀐 경로 | `/`, `/login`, `/register`, `/forgot-password`, `/reset-password`, `/dashboard`, `/sup3r_s3cr3t_admin`, `/privacy`, `/terms` |
| `POST /register` | 응답의 `debug_data.balance`가 비어 있을 때 쓰는 대체값이 1000.0에서 5000.0으로 바뀜. 실제 값은 DB 기본값을 따름 |
| 메뉴에서 빠진 경로 | `/merchant`, `/merchant/register`, `/merchant/login`, `/merchant/dashboard`, `/blog`, `/careers`, `/compliance`. 경로는 그대로 동작 |

바뀌지 않은 것: API 65개의 경로, 메서드, 인증 방식, 요청 필드, 응답 필드, 상태 코드. 고객 인증(JWT)과 가맹점 인증. 보안 로그의 필드와 `event_type` 분류 규칙. 3장의 운영·내부용 경로. 4.12절의 동작하지 않는 API 3개도 그대로입니다.

관제에서 달라지는 점: 정상 사용자의 화면 요청에 새 경로 5개와 새 정적 파일 3개가 섞여 들어옵니다. 내 계좌 화면은 구역을 바꿔도 `/dashboard` 요청이 다시 일어나지 않습니다 (브라우저 안에서만 전환).
