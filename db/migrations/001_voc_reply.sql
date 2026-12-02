-- 001_voc_reply.sql — 고객의 소리 답변 기능 (feature/admin-page)
-- 직원이 남긴 답변을 접수 건에 저장한다. 접수 1건에 답변 1개(다시 등록하면 수정).
-- 소유자 hanbit_app 으로 was-server 에서 실행한다. 여러 번 실행해도 안전하다.
BEGIN;
ALTER TABLE hb_form_submissions
    ADD COLUMN IF NOT EXISTS reply      TEXT,
    ADD COLUMN IF NOT EXISTS replied_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS replied_by VARCHAR(16) REFERENCES hb_members(member_id);
COMMIT;
-- 되돌리기:
--   ALTER TABLE hb_form_submissions DROP COLUMN reply, DROP COLUMN replied_at, DROP COLUMN replied_by;
--   UPDATE hb_form_submissions SET status='접수 완료' WHERE status='답변 완료';
