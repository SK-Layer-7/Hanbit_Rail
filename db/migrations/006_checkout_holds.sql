-- 결제창 진입 시 5분 좌석 선점. WAS 코드보다 먼저 적용한다.
-- 기존 예약은 checkout_pending=0이며 그대로 유지된다.
SET NAMES utf8mb4;
ALTER TABLE hb_reservations
    ADD COLUMN IF NOT EXISTS checkout_pending TINYINT(1) NOT NULL DEFAULT 0 AFTER status,
    ADD COLUMN IF NOT EXISTS checkout_key CHAR(32) NULL AFTER checkout_pending;
ALTER TABLE hb_reservations DROP CONSTRAINT IF EXISTS hb_res_owner_chk;
ALTER TABLE hb_reservations
    ADD CONSTRAINT hb_res_owner_chk CHECK (
        checkout_pending = 1 OR member_id IS NOT NULL OR
        (guest_name IS NOT NULL AND guest_phone IS NOT NULL AND guest_pw_hash IS NOT NULL)
    );
ALTER TABLE hb_reservations ADD UNIQUE INDEX IF NOT EXISTS hb_checkout_key_uq (checkout_key);
ALTER TABLE hb_reservations ADD INDEX IF NOT EXISTS hb_checkout_expire_idx (checkout_pending, deadline_at);
