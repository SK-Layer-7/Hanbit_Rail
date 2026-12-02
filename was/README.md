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

## 관리자(직원) 기능 — 고객의 소리 답변
화면은 일반 화면과 **같은 SPA**(목록 `#staff-voc`, 상세 `#staff-voc/<접수번호>`)이고, 직원에게만 메뉴가 보입니다.
메뉴 노출은 편의일 뿐이고 권한은 서버가 `/api/staff/*`에서 DB의 `role`로 매번 확인합니다.

| 메서드 | 경로 | 권한 | 설명 |
| --- | --- | --- | --- |
| GET | `/api/staff/voc?status=&kind=&q=&page=` | STAFF | 목록(본문 제외, 20건씩). `status`=`wait`(기본)·`done`·`all`, 상태별 건수 포함 |
| GET | `/api/staff/voc/<접수번호>` | STAFF | 1건의 본문과 답변 |
| POST | `/api/staff/voc/<접수번호>/reply` | STAFF | 답변 등록/수정. 본문 `{"reply": "..."}`(1~2000자). 상태가 `답변 완료`로 바뀜 |
| GET | `/api/forms/mine?formId=voc` | 본인 | 내 접수 내역 + 답변 |
| GET | `/api/forms/<접수번호>` | 누구나 | 상태 조회. **답변 본문은 접수한 본인에게만** 포함 |

DB 변경: [`../db/migrations/001_voc_reply.sql`](../db/migrations/001_voc_reply.sql) (배포 전에 먼저 적용).
