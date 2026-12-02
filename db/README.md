# db/ — PostgreSQL 스키마 · 시드

db-server(`10.0.20.10`)의 DB `hanbit`에 **실제 적용된 기준 파일**입니다.
db-server는 SSH(22)가 닫혀 있어, 관리 작업은 ESXi 콘솔에서 `sudo -u postgres psql`로 합니다.
테이블 생성/변경은 소유자 `hanbit_app`으로 was-server에서 5432 접속으로 가능합니다.

| 파일 | 내용 |
| --- | --- |
| `schema.sql` | 테이블 16개, 인덱스 8개, 기초 데이터 9종 (`한빛철도_DB스키마.docx` 기준) |
| `seed/hb_seed_lost_items.sql` | 유실물 40건 (기준일 2026-11-30) |

적용 결과·접속 정보·주의사항은 [`../docs/한빛철도_DB_적용결과_인계.md`](../docs/한빛철도_DB_적용결과_인계.md).

## 알려진 정리 과제 (DB 담당)
- `schema.sql`의 `hb_forms` 유형 CHECK에 아직 `group`/`season`(정기·단체승차권)이 남아 있고
  접두사 `S`도 있습니다. 서비스 화면·WAS 코드에서는 이미 제거했으므로, DB 측에서도
  해당 제약·시드를 정리하면 흔적이 완전히 사라집니다. (별도 작업 브랜치 권장)
