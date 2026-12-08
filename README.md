# 한빛철도 (Hanbit Rail)

SK Shieldus 루키즈 34기 1조(**Team LAYER 7**) 보안관제 최종 프로젝트의 가상 철도 예매 서비스와
관제 인프라 설정을 모아 둔 저장소입니다. 실제 코레일과 무관한 **가상 브랜드**입니다.

> **지금 운영 중인 것은 PHP 판(`php/`)입니다.** Apache + PHP + MariaDB(APM) 구성이며,
> 예전 Flask + PostgreSQL 판은 2026-12-03에 서버에서 내렸습니다. `was/`와 루트의 `db/`는
> 그 Flask 판의 기록으로만 남아 있고 어디에도 배포되어 있지 않습니다.

---

## 저장소 구조 (모노레포)

컴포넌트는 **브랜치가 아니라 폴더**로 나눕니다. 브랜치는 작업 흐름(main/dev)에만 씁니다.

```
Hanbit_Rail/
├─ php/        애플리케이션 (PHP 판) — 운영 중. 자세한 내용은 php/README.md
│  ├─ index.php             단일 진입점(라우팅·세션·접근 로그)
│  ├─ hanbit_index.html     일반 사이트 화면 파일
│  ├─ api/                  JSON API (/api/<분류>/…)
│  ├─ admin/                관리자 페이지 (/admin/…, 서버가 그리는 화면)
│  ├─ lib/                  공통 코드, 화면 주소 표(pages.php)
│  ├─ db/                   MariaDB 스키마·기초 데이터·변경 SQL
│  └─ deploy/               was-server 설치 스크립트, Apache 설정, 기능 점검 스크립트
├─ docs/       인계·세션 문서, 로그 예시, 명세서 원본(docx)
├─ waf/        ModSecurity(Apache) 설정·룰   ← 담당자 작성 예정
├─ ids/        Snort/Suricata·Security Onion ← 담당자 작성 예정
├─ network/    pfSense 방화벽·라우팅 설정     ← 담당자 작성 예정
├─ splunk/     inputs/props/transforms       ← 담당자 작성 예정
├─ was/        [기록용] Flask 판 애플리케이션. 운영하지 않음
└─ db/         [기록용] PostgreSQL 판 스키마·시드. MariaDB에는 적용하지 않음
```

---

## 브랜치 전략 / 작업 흐름

| 브랜치 | 용도 |
| --- | --- |
| `main` | 안정판. 데모·제출 기준. 직접 push 금지, PR로만 병합 |
| `dev`  | 통합 브랜치. 평소 작업은 여기에서 분기 |
| `feat/<요약>` · `fix/<요약>` · `docs/<요약>` · `chore/<요약>` | 작업 단위 단기 브랜치 |

1. `dev`에서 작업 브랜치를 딴다 → 2. 작업·커밋 → 3. `dev`로 **PR** → 4. 리뷰 후 병합 →
5. 안정화되면 `dev` → `main` PR.

`dev`에 합쳐진 작업 브랜치에는 더 커밋하지 않습니다. 이어서 할 일이 생기면 `dev`에서 새로 땁니다.

---

## 시스템 구성 (요약)

```
Kali(공격) → pfSense(방화벽+Snort IPS) → web-waf(Apache+ModSecurity+CRS)
           → was-server(Apache+PHP :5000) → db-server(MariaDB :3306)
관제: Security Onion(Suricata IDS) · Splunk(수집/분석)
```

| 구분 | 호스트 | 비고 |
| --- | --- | --- |
| WAF | web-waf `10.0.10.10` | Apache + ModSecurity + OWASP CRS 3.3.5 + 팀 커스텀 `RAIL` 룰. `10.0.30.10:5000`으로 넘김 |
| WAS | was-server `10.0.30.10` | Apache 2.4 + PHP 8.3, 포트 `5000`. 소스 `/var/www/hanbit`, 로그 `/var/log/hanbit/` |
| DB | db-server `10.0.20.10` | MariaDB 10.11, DB `hanbit` / 계정 `hanbit_app`(was-server에서만 접속, CRUD 권한만) |
| IDS | Security Onion `10.0.200.200` | Suricata |
| 수집 | Splunk `10.0.200.201` | app/db/ids/network/web 인덱스 |

관련 문서:

- [`php/README.md`](php/README.md) — PHP 판 설치, 구조, URL 표
- [`php/deploy/README.md`](php/deploy/README.md) — was-server에 올리는 방법
- [`php/admin/README.md`](php/admin/README.md) — 관리자 페이지
- [`docs/한빛철도_MariaDB_전환_요청.md`](docs/한빛철도_MariaDB_전환_요청.md) — MariaDB 전환 기록, DB 접속 확인 방법

`docs/한빛철도_세션시작_문서.md`와 `docs/한빛철도_DB_적용결과_인계.md`는 Flask + PostgreSQL 판 시절의
문서입니다. 배경을 볼 때만 참고하세요.

---

## 실행과 배포

was-server에 올리는 방법은 [`php/deploy/README.md`](php/deploy/README.md)에 있습니다. 요약하면:

```bash
# was-server 에서, php/ 폴더를 올려 둔 곳에서
sudo bash deploy/install_was.sh 5000
php deploy/flow_check.php http://127.0.0.1:5000        # 기능 점검(점검용 예약·접수가 DB에 남음)
(cd /var/www/hanbit && php -r 'require "db.php"; var_dump(check_db());')   # bool(true) 면 DB 연결 성공
```

DB 접속정보는 `/var/www/hanbit/.env`에만 있고 저장소에는 올리지 않습니다.
DB를 새로 만들 때는 `php/db/`의 `00_setup.sql → schema.sql → seed.sql` 순서로 적용합니다.
**운영 중인 DB에 `schema.sql`을 다시 실행하면 모든 테이블이 지워집니다.**

---

## 보안 주의

- **격리 실습망 전용입니다.** 외부 네트워크에 노출하지 마세요.
- **의도된 취약점은 4곳**입니다. 그 외 입력은 모두 방어되어 있어야 합니다(파라미터 바인딩·출력 이스케이프).

  | 취약점 | 위치 |
  | --- | --- |
  | Blind SQL 주입 | 로그인 `POST /api/auth/login` |
  | UNION SQL 주입 | 비회원 승차권 조회 `POST /api/guest/ticket` |
  | 저장형 XSS | 관리자 문의 상세 `/admin/voc/{접수번호}` (SPA에 본문 1차 인코딩만 있고, 프록시·API 직접 호출로 우회 시 그대로 실행) |
  | 파일 업로드(웹셸) | 고객의 소리 첨부 `POST /api/customer/forms` → `/uploads/<파일명>` (확장자 검사 없이 저장·실행) |
  공격 시나리오·페이로드 문서는 이 저장소에 올리지 않습니다(`.gitignore`로 제외).
- **비밀번호·DB 접속정보 등 실제 비밀값은 커밋 금지.** `.env`와 `php/db/00_setup.sql`은 `.gitignore` 처리됨.
- 화면에 노출되는 체험 계정(`hanbit`)만 예외적으로 문서에 적혀 있습니다.

---

**Team LAYER 7** · SK Shieldus 루키즈 34기 1조
