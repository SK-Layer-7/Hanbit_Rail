# 관리자 페이지 (`/admin`) — 뼈대

일반 사이트(SPA + `/api` JSON)와 분리된 직원 전용 화면입니다. 서버(PHP)가 HTML을 만들어 내려줍니다.

> **상태: 뼈대만 있습니다.** 로그인·권한 확인·화면 틀·URL은 동작하도록 작성했고, 각 페이지의 조회·저장은 비어 있습니다(`TODO`).
> **아직 한 번도 실행해 보지 않았습니다.** 작성한 PC에 PHP가 없어 문법 검사도 하지 못했습니다. 서버에 올린 뒤 아래 "처음 확인할 것"부터 진행하세요.

## 처음 확인할 것

1. 문법 검사: `find admin api/content.php lib/accesslog.php index.php -name '*.php' -exec php -l {} \;`
2. 직원 계정 만들기(기초 데이터에는 직원이 없습니다):
   `UPDATE hb_members SET role='STAFF' WHERE member_id='아이디';`
3. `/admin/` 접속 → 로그인 화면으로 이동하는지
4. 직원 계정으로 로그인 → 대시보드와 왼쪽 메뉴 5개가 열리는지
5. 일반 회원으로 로그인한 상태에서 `/admin/` → 403 화면이 나오는지
6. `logs/access.log`에서 `/admin/login` 줄의 `pw`가 `***`로 가려졌는지

## URL

| URL | 화면 | 상태 |
| --- | --- | --- |
| `/admin/login`, `/admin/logout` | 로그인 / 로그아웃 | 구현됨 |
| `/admin/` | 대시보드 | 화면만 |
| `/admin/voc`, `/admin/voc/{접수번호}` | 문의 목록 / 상세·답변 | 화면만 |
| `/admin/members`, `/admin/members/{아이디}` | 회원 검색 / 상세·관리 | 화면만 |
| `/admin/notices`, `/admin/notices/new`, `/admin/notices/{번호}` | 공지 목록 / 작성 / 수정·삭제 | 화면만 |
| `/admin/content`, `/admin/content/{faqs\|lost\|travel}` | 콘텐츠 관리(FAQ·유실물·여행상품) | 화면만 |

전체 표는 [`routes.php`](routes.php)에 있습니다. 저장 버튼(POST)은 지금 "아직 구현되지 않았어요" 알림만 띄우고 DB를 건드리지 않습니다.

## 구조

```
admin/
├─ bootstrap.php   진입점: 권한 확인 → CSRF 확인 → 페이지 실행
├─ routes.php      URL 표
├─ lib.php         공통 도구 (admin_url, admin_render, admin_e, admin_csrf_*, admin_audit …)
├─ pages/          페이지별 처리 (DB 조회·저장을 여기에 채운다)
└─ views/          페이지별 화면 (layout.php 가 공통 틀)
static/admin.css   관리자 전용 스타일
```

요청 흐름: `.htaccess` → `index.php` → `admin/bootstrap.php` → `pages/*.php`의 함수 → `views/*.php`.
이 폴더의 파일은 URL로 직접 열리지 않습니다(모든 요청이 `index.php`를 거칩니다).

## 페이지를 채우는 방법

1. `pages/<이름>.php`에서 `TODO` 자리에 DB 조회를 넣고 결과를 `admin_render()`에 넘긴다.
2. `views/<이름>.php`가 그 값을 화면에 찍는다. **값은 반드시 `admin_e()`로 감싼다**(자동 이스케이프가 없습니다).
3. 값을 바꾸는 처리는 POST로만 받고, 폼 안에 `admin_csrf_field()`를 넣고, 끝에 `admin_audit()`을 부른 뒤 `admin_redirect(..., 303)`.
4. 쿼리는 전부 `execute_query()`의 `?` 바인딩으로 쓴다.

권한과 CSRF는 `bootstrap.php`가 모든 요청에 걸어 두었으므로 페이지에서 다시 확인하지 않아도 됩니다.

## 이 뼈대가 기존 파일에서 바꾼 것

- `index.php`: `/admin` 요청을 `admin/bootstrap.php`로 넘기는 분기 추가, `api/content.php` 불러오기 추가
- `lib/accesslog.php`: 관리자 페이지의 폼 전송은 본문을 풀어서 `pw`·`_csrf`를 가리도록 추가(`/api` 쪽 기록 방식은 그대로)

## 남은 일

- [x] 각 페이지의 `TODO` 채우기
- [x] **공지·FAQ·유실물·여행상품을 일반 사이트에 반영**: `api/content.php`가 DB를 읽어 내려주고, SPA가 해당 화면을 열 때 그 API를 부릅니다.
- [x] DB 변경 적용: [`../../db/migrations/002_admin.sql`](../../db/migrations/002_admin.sql) (이용 정지 상태, 작업 기록 테이블 `hb_admin_audit`). 새 DB는 `schema.sql`에 포함
- [x] 공지의 `author_id`(처음 등록한 직원) / `updated_at`(마지막 수정 시각) 기록, 목록·수정 화면에 표시
- [x] 작업 기록(`hb_admin_audit`)을 보는 화면: `/admin/audit` (읽기 전용)
- [x] SPA의 직원 화면 제거: `hanbit_index.html`의 `staff-voc` 화면·`isStaff` 메뉴, `api/staff.php`, `/mypage/staff-voc` 주소
- [ ] WAF / pfSense에서 `/admin` 경로를 내부 관리 대역에서만 열지 결정

## 배포 메모

- `admin/`이 실제 폴더라서 `/admin`(슬래시 없음)은 Apache가 `/admin/`으로 한 번 넘깁니다. 링크는 `/admin/`으로 거세요. WAF가 리버스 프록시일 때는 `ProxyPassReverse`가 있어야 이 이동 주소가 올바르게 나갑니다.
- 관리자 로그인은 일반 사이트와 같은 세션(`member_id`)을 씁니다. 일반 사이트에서 직원으로 로그인해 있으면 `/admin/`도 바로 열립니다.
