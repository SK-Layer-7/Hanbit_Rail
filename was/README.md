# was/ — 애플리케이션 (Flask)

`was-server:/opt/hanbit`의 **운영 배포본**을 그대로 담았습니다(비밀값 `.env`, `venv/`,
`__pycache__/`, `*.bak_*` 백업은 제외).

| 파일/폴더 | 설명 |
| --- | --- |
| `app.py` | 라우팅·API·세션. `{ok, data}` 응답 규약, Flask 서명 쿠키 세션(HttpOnly) |
| `database.py` | DB 접속/쿼리. 로그인 외 모든 쿼리는 `%s` 파라미터 바인딩 |
| `hanbit_index.html` | SPA 단일 페이지(해시 라우팅) |
| `static/` | 폰트(NotoSansKR), favicon, 로고 |
| `deploy/hanbit.service` | systemd 유닛 (`ExecStart=venv/bin/python app.py`) |
| `deploy/cutover_runbook.md` | 루키즈은행 → 한빛철도 컷오버 런북 |

## 환경변수(.env, 커밋 금지)
`HB_SECRET_KEY`, `HB_HOST`, `HB_PORT`(기본 5000), `HB_ACCESS_LOG`,
`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.

## 참고
- DB 스키마는 이 폴더가 아니라 [`../db/schema.sql`](../db/schema.sql)에 있습니다.
- 접근 경로·세션 시작 맥락은 [`../docs/`](../docs/) 참고.
