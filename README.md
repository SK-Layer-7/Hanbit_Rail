# 한빛철도 (Hanbit Rail)

SK Shieldus 루키즈 34기 1조(**Team LAYER 7**) 보안관제 최종 프로젝트의 가상 철도 예매 서비스와
관제 인프라 설정을 모아 둔 저장소입니다. 실제 코레일과 무관한 **가상 브랜드**입니다.

> 이 저장소는 "현재 서버에 실제로 올라가 있는 것"을 기준으로 정리합니다.
> WAS 코드는 운영 서버(`was-server:/opt/hanbit`)의 배포본을 그대로 담았습니다.

---

## 저장소 구조 (모노레포)

컴포넌트는 **브랜치가 아니라 폴더**로 나눕니다. WAF/DB가 서로 머지될 일이 없으므로 폴더로 두어야
한 번 체크아웃으로 전체 시스템을 볼 수 있습니다. 브랜치는 작업 흐름(main/dev)에만 씁니다.

```
Hanbit_Rail/
├─ was/        애플리케이션 (Flask) — 운영 배포본
│  ├─ app.py                메인 서버 (라우팅·API·세션)
│  ├─ database.py           DB 접속/쿼리 레이어
│  ├─ hanbit_index.html     SPA 단일 페이지 (해시 라우팅)
│  ├─ static/               폰트·favicon·로고
│  └─ deploy/               systemd 유닛(hanbit.service), 컷오버 런북
├─ db/         PostgreSQL 스키마·시드 (적용 기준 파일)
│  ├─ schema.sql            테이블 16 / 인덱스 / 기초 데이터
│  ├─ migrations/           적용 순서대로 번호를 붙인 변경 SQL
│  └─ seed/                 유실물 등 시드 데이터
├─ docs/       인계·세션 문서·로그 예시, 명세서 원본(docx)
├─ waf/         ModSecurity(Apache) 설정·룰   ← 담당자 작성 예정
├─ ids/         Snort/Suricata·Security Onion ← 담당자 작성 예정
├─ network/     pfSense 방화벽·라우팅 설정     ← 담당자 작성 예정
└─ splunk/      inputs/props/transforms       ← 담당자 작성 예정
```

현재 올라간 것은 **애플리케이션 + DB + 문서**입니다.
`waf/ids/network/splunk`는 각 담당자가 서버 설정을 추출해 채워 주세요(각 폴더 README 참고).

---

## 브랜치 전략 / 작업 흐름

| 브랜치 | 용도 |
| --- | --- |
| `main` | 안정판. 데모·제출 기준. 직접 push 금지, PR로만 병합 |
| `dev`  | 통합 브랜치. 평소 작업은 여기에서 분기 |
| `feat/<요약>` · `fix/<요약>` · `docs/<요약>` · `chore/<요약>` | 작업 단위 단기 브랜치 |

1. `dev`에서 작업 브랜치를 딴다 → 2. 작업·커밋 → 3. `dev`로 **PR** → 4. 리뷰 후 병합 →
5. 안정화되면 `dev` → `main` PR. (팀의 `Backend` 저장소와 동일한 방식)

---

## 시스템 구성 (요약)

```
Kali(공격) → pfSense(방화벽+Snort IPS) → web-waf(Apache+ModSecurity+CRS)
           → was-server(Flask :5000) → db-server(PostgreSQL)
관제: Security Onion(Suricata IDS) · Splunk(수집/분석)
```

| 구분 | 호스트 | 비고 |
| --- | --- | --- |
| WAF | web-waf `10.0.10.10` | Apache + ModSecurity + OWASP CRS 3.3.5 + 팀 커스텀 `RAIL` 룰 |
| WAS | was-server `10.0.30.10` | Flask(Werkzeug) `:5000` |
| DB | db-server `10.0.20.10` | PostgreSQL 16, DB `hanbit` / 계정 `hanbit_app`. SSH 닫힘(ESXi 콘솔) |
| IDS | Security Onion `10.0.200.200` | Suricata |
| 수집 | Splunk `10.0.200.201` | app/db/ids/network/web 인덱스 |

자세한 내용은 [`docs/한빛철도_세션시작_문서.md`](docs/한빛철도_세션시작_문서.md),
[`docs/한빛철도_DB_적용결과_인계.md`](docs/한빛철도_DB_적용결과_인계.md) 참고.

---

## WAS 실행 (참고)

운영 서버에서는 `systemd`(`was/deploy/hanbit.service`)로 구동합니다.

```bash
cd was
python3 -m venv venv && . venv/bin/activate
pip install flask psycopg2-binary   # requirements는 추후 정리
# 환경변수는 .env 로 주입 (저장소에 커밋하지 않음)
#   HB_SECRET_KEY, DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD, HB_ACCESS_LOG ...
python app.py        # 0.0.0.0:5000
```

DB 스키마는 [`db/schema.sql`](db/schema.sql)로 적용합니다.

---

## 보안 주의

- **의도된 취약점은 `/api/login`의 Boolean 기반 Blind SQLi 하나**입니다. 그 외 입력은 모두 방어되어
  있어야 합니다(파라미터 바인딩·출력 이스케이프). 공격 시나리오/페이로드는 별도 문서로 관리합니다.
- **비밀번호·SECRET_KEY·DB 접속정보 등 실제 비밀값은 커밋 금지.** `.env`는 `.gitignore` 처리됨.
  `app.secret_key` 기본값은 실습용 placeholder이며 운영에서는 `HB_SECRET_KEY`로 주입합니다.
- 화면에 노출되는 체험 계정(`hanbit`)만 예외적으로 문서에 적혀 있습니다.

---

**Team LAYER 7** · SK Shieldus 루키즈 34기 1조
