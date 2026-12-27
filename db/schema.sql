-- =====================================================================
-- schema.sql — 한빛철도(Hanbit Rail) MariaDB 스키마 (테이블 정의)
--   대상 DB : hanbit (utf8mb4, InnoDB). 모든 객체는 hb_ 접두사.
--   적용   : mysql -u root --default-character-set=utf8mb4 hanbit < db/schema.sql
--            (또는 source db/schema.sql)  →  이어서 seed.sql 적용
--   ※ 기초 데이터(INSERT)는 seed.sql 에 분리되어 있습니다.
-- =====================================================================
SET NAMES utf8mb4;
USE hanbit;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS
  hb_admin_audit, hb_categories,
  hb_reservation_seats, hb_reservation_legs, hb_reservations,
  hb_member_coupons, hb_cart_items, hb_form_submissions, hb_page_views,
  hb_members, hb_coupons, hb_train_cars, hb_train_types, hb_stations,
  hb_notices, hb_faqs, hb_lost_items, hb_travel_packages;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. 기준 데이터 ------------------------------------------------------
CREATE TABLE hb_stations (
    station_name  VARCHAR(20)  PRIMARY KEY,
    lat           DECIMAL(8,5) NOT NULL,
    lng           DECIMAL(8,5) NOT NULL,
    sort_order    SMALLINT     NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_train_types (
    type_code     CHAR(2)      PRIMARY KEY,
    name          VARCHAR(30)  NOT NULL,
    short_name    VARCHAR(10)  NOT NULL,
    speed_kmh     SMALLINT     NOT NULL,
    rate_per_km   SMALLINT     NOT NULL,
    base_fare     INT          NOT NULL,
    color         CHAR(7)      NOT NULL,
    description   VARCHAR(200) NOT NULL,
    CONSTRAINT hb_tt_code_chk CHECK (type_code IN ('HX','SB','DS'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_train_cars (
    type_code     CHAR(2)      NOT NULL,
    car_no        SMALLINT     NOT NULL,
    seat_class    VARCHAR(4)   NOT NULL,
    PRIMARY KEY (type_code, car_no),
    CONSTRAINT hb_tc_car_chk  CHECK (car_no BETWEEN 1 AND 20),
    CONSTRAINT hb_tc_cls_chk  CHECK (seat_class IN ('일반','특실')),
    CONSTRAINT hb_tc_type_fk  FOREIGN KEY (type_code) REFERENCES hb_train_types(type_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. 회원 / 쿠폰 ------------------------------------------------------
CREATE TABLE hb_members (
    member_id      VARCHAR(16)  PRIMARY KEY,
    password_hash  VARCHAR(255) NOT NULL,
    name           VARCHAR(20)  NOT NULL,
    phone          VARCHAR(11)  NOT NULL,
    email          VARCHAR(254) NOT NULL,
    joined_on      DATE         NOT NULL DEFAULT (CURDATE()),
    donated_points INT          NOT NULL DEFAULT 0,
    status         VARCHAR(10)  NOT NULL DEFAULT 'ACTIVE',
    withdrawn_at   DATETIME     NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    role           VARCHAR(10)  NOT NULL DEFAULT 'MEMBER',
    CONSTRAINT hb_mem_pts_chk    CHECK (donated_points >= 0),
    CONSTRAINT hb_mem_status_chk CHECK (status IN ('ACTIVE','WITHDRAWN','SUSPENDED')),
    CONSTRAINT hb_mem_role_chk   CHECK (role IN ('MEMBER','STAFF'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_coupons (
    coupon_id     VARCHAR(20)  PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    rate          DECIMAL(4,3) NOT NULL,
    CONSTRAINT hb_cpn_rate_chk CHECK (rate > 0 AND rate < 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_member_coupons (
    member_coupon_id INT         AUTO_INCREMENT PRIMARY KEY,
    member_id        VARCHAR(16) NOT NULL,
    coupon_id        VARCHAR(20) NOT NULL,
    used             TINYINT(1)  NOT NULL DEFAULT 0,
    issued_at        DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    used_at          DATETIME    NULL,
    UNIQUE KEY hb_mc_uq (member_id, coupon_id),
    CONSTRAINT hb_mc_member_fk FOREIGN KEY (member_id) REFERENCES hb_members(member_id),
    CONSTRAINT hb_mc_coupon_fk FOREIGN KEY (coupon_id) REFERENCES hb_coupons(coupon_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. 예약 / 구간 / 좌석 ------------------------------------------------
CREATE TABLE hb_reservations (
    reservation_id VARCHAR(12)  PRIMARY KEY,
    member_id      VARCHAR(16)  NULL,
    guest_name     VARCHAR(20)  NULL,
    guest_phone    VARCHAR(11)  NULL,
    guest_pw_hash  VARCHAR(255) NULL,
    trip_type      VARCHAR(5)   NOT NULL,
    pax_adult      SMALLINT     NOT NULL DEFAULT 0,
    pax_child      SMALLINT     NOT NULL DEFAULT 0,
    pax_senior     SMALLINT     NOT NULL DEFAULT 0,
    total_amount   INT          NOT NULL,
    coupon_id      VARCHAR(20)  NULL,
    coupon_off     INT          NOT NULL DEFAULT 0,
    pay_method     VARCHAR(20)  NULL,
    card_last4     CHAR(4)      NULL,
    status         VARCHAR(10)  NOT NULL,
    checkout_pending TINYINT(1) NOT NULL DEFAULT 0,
    checkout_key  CHAR(32)     NULL,
    cancel_reason  VARCHAR(50)  NULL,
    deadline_at    DATETIME     NOT NULL,
    paid_at        DATETIME     NULL,
    refund_amount  INT          NULL,
    refunded_at    DATETIME     NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT hb_res_trip_chk   CHECK (trip_type IN ('one','round')),
    CONSTRAINT hb_res_adult_chk  CHECK (pax_adult  >= 0),
    CONSTRAINT hb_res_child_chk  CHECK (pax_child  >= 0),
    CONSTRAINT hb_res_senior_chk CHECK (pax_senior >= 0),
    CONSTRAINT hb_res_total_chk  CHECK (total_amount >= 0),
    CONSTRAINT hb_res_pay_chk    CHECK (pay_method IS NULL OR pay_method IN ('신용·체크카드','간편결제','계좌이체')),
    CONSTRAINT hb_res_status_chk CHECK (status IN ('결제대기','발권완료','반환완료','취소')),
    CONSTRAINT hb_res_owner_chk  CHECK (
        checkout_pending = 1 OR member_id IS NOT NULL
        OR (guest_name IS NOT NULL AND guest_phone IS NOT NULL AND guest_pw_hash IS NOT NULL)),
    CONSTRAINT hb_res_pax_chk    CHECK (
        pax_adult + pax_senior >= 1 AND pax_adult + pax_child + pax_senior <= 9),
    CONSTRAINT hb_res_member_fk  FOREIGN KEY (member_id) REFERENCES hb_members(member_id),
    CONSTRAINT hb_res_coupon_fk  FOREIGN KEY (coupon_id) REFERENCES hb_coupons(coupon_id),
    INDEX hb_res_member_idx (member_id, status),
    INDEX hb_res_guest_idx  (guest_name, guest_phone),
    INDEX hb_res_hold_idx   (status, deadline_at),
    UNIQUE KEY hb_checkout_key_uq (checkout_key),
    INDEX hb_checkout_expire_idx (checkout_pending, deadline_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_reservation_legs (
    leg_id          INT          AUTO_INCREMENT PRIMARY KEY,
    reservation_id  VARCHAR(12)  NOT NULL,
    leg_no          SMALLINT     NOT NULL,
    train_id        VARCHAR(80)  NOT NULL,
    train_type      CHAR(2)      NOT NULL,
    train_no        VARCHAR(6)   NOT NULL,
    dep_station     VARCHAR(20)  NOT NULL,
    arr_station     VARCHAR(20)  NOT NULL,
    run_date        DATE         NOT NULL,
    dep_minute      SMALLINT     NOT NULL,
    duration_min    SMALLINT     NOT NULL,
    seat_class      VARCHAR(4)   NOT NULL,
    unit_fare       INT          NOT NULL,
    UNIQUE KEY hb_leg_uq (reservation_id, leg_no),
    CONSTRAINT hb_leg_no_chk    CHECK (leg_no IN (1,2)),
    CONSTRAINT hb_leg_dm_chk    CHECK (dep_minute BETWEEN 0 AND 1439),
    CONSTRAINT hb_leg_dur_chk   CHECK (duration_min > 0),
    CONSTRAINT hb_leg_cls_chk   CHECK (seat_class IN ('일반','특실')),
    CONSTRAINT hb_leg_fare_chk  CHECK (unit_fare > 0),
    CONSTRAINT hb_leg_stat_chk  CHECK (dep_station <> arr_station),
    CONSTRAINT hb_leg_res_fk    FOREIGN KEY (reservation_id) REFERENCES hb_reservations(reservation_id) ON DELETE CASCADE,
    CONSTRAINT hb_leg_type_fk   FOREIGN KEY (train_type) REFERENCES hb_train_types(type_code),
    CONSTRAINT hb_leg_dep_fk    FOREIGN KEY (dep_station) REFERENCES hb_stations(station_name),
    CONSTRAINT hb_leg_arr_fk    FOREIGN KEY (arr_station) REFERENCES hb_stations(station_name),
    INDEX hb_leg_train_idx (train_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 부분 유니크 인덱스(released=FALSE 인 좌석만 유일) 를 MariaDB 에서 재현:
--   live_key 는 released=0 일 때만 'train|car|seat', 반환되면 NULL(유니크 대상 제외).
--   원본 인덱스명 hb_seat_live_uq 유지 → 앱(PHP)의 중복키 예외 판별과 호환.
CREATE TABLE hb_reservation_seats (
    seat_id   INT         AUTO_INCREMENT PRIMARY KEY,
    leg_id    INT         NOT NULL,
    train_id  VARCHAR(80) NOT NULL,
    car_no    SMALLINT    NOT NULL,
    seat_no   VARCHAR(3)  NOT NULL,
    released  TINYINT(1)  NOT NULL DEFAULT 0,
    live_key  VARCHAR(90) AS (IF(released = 0, CONCAT(train_id, '|', car_no, '|', seat_no), NULL)) VIRTUAL,
    CONSTRAINT hb_seat_car_chk CHECK (car_no BETWEEN 1 AND 20),
    CONSTRAINT hb_seat_leg_fk  FOREIGN KEY (leg_id) REFERENCES hb_reservation_legs(leg_id) ON DELETE CASCADE,
    UNIQUE KEY hb_seat_live_uq (live_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. 장바구니 / 신청 양식 / 조회수 ---------------------------------------
CREATE TABLE hb_cart_items (
    cart_id      VARCHAR(20)  PRIMARY KEY,
    member_id    VARCHAR(16)  NULL,
    session_key  VARCHAR(64)  NULL,
    `query`      JSON         NOT NULL,
    legs         JSON         NOT NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT hb_cart_owner_chk CHECK (member_id IS NOT NULL OR session_key IS NOT NULL),
    CONSTRAINT hb_cart_member_fk FOREIGN KEY (member_id) REFERENCES hb_members(member_id),
    INDEX hb_cart_owner_idx (member_id, session_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_form_submissions (
    submission_no VARCHAR(8)   PRIMARY KEY,
    form_id       VARCHAR(20)  NOT NULL,
    summary       VARCHAR(200) NOT NULL,
    data          JSON         NOT NULL,
    member_id     VARCHAR(16)  NULL,
    session_key   VARCHAR(64)  NULL,
    status        VARCHAR(10)  NOT NULL DEFAULT '접수 완료',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reply         TEXT         NULL,
    replied_at    DATETIME     NULL,
    replied_by    VARCHAR(16)  NULL,
    CONSTRAINT hb_form_id_chk CHECK (form_id IN (
        'group','refund-station','refund-cash','delay-refund','ext-receipt',
        'voc','idea','macro-report','safety-report','meeting-room','ads',
        'deposit-refund','biz','season')),
    CONSTRAINT hb_form_member_fk  FOREIGN KEY (member_id)  REFERENCES hb_members(member_id),
    CONSTRAINT hb_form_replier_fk FOREIGN KEY (replied_by) REFERENCES hb_members(member_id),
    INDEX hb_form_member_idx (member_id, form_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_page_views (
    view_type   VARCHAR(10) NOT NULL,
    target_id   VARCHAR(40) NOT NULL,
    view_count  INT         NOT NULL DEFAULT 0,
    updated_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (view_type, target_id),
    CONSTRAINT hb_pv_type_chk CHECK (view_type IN ('notice','faq','stations','lost','travel'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. 게시 콘텐츠 ------------------------------------------------------
CREATE TABLE hb_notices (
    notice_id   INT          AUTO_INCREMENT PRIMARY KEY,
    category    VARCHAR(10)  NOT NULL,
    title       VARCHAR(200) NOT NULL,
    body        TEXT         NOT NULL,
    posted_on   DATE         NOT NULL,
    author_id   VARCHAR(16)  NULL,
    updated_at  DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_faqs (
    faq_no      INT          AUTO_INCREMENT PRIMARY KEY,
    category    VARCHAR(10)  NOT NULL,
    question    VARCHAR(300) NOT NULL,
    answer      TEXT         NOT NULL,
    author_id   VARCHAR(16)  NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_lost_items (
    item_id     VARCHAR(10)  PRIMARY KEY,
    category    VARCHAR(10)  NOT NULL,
    description VARCHAR(100) NOT NULL,
    station     VARCHAR(20)  NOT NULL,
    found_on    DATE         NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT hb_lost_station_fk FOREIGN KEY (station) REFERENCES hb_stations(station_name),
    INDEX hb_lost_search_idx (found_on, station, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_travel_packages (
    pkg_no      SMALLINT     PRIMARY KEY,
    title       VARCHAR(100) NOT NULL,
    place       VARCHAR(50)  NOT NULL,
    duration    VARCHAR(20)  NOT NULL,
    price       INT          NOT NULL,
    itinerary   JSON         NOT NULL,
    has_stay    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. 관리자 작업 기록 ---------------------------------------------------
--    누가 언제 무엇을 바꿨는지 남긴다(admin/lib.php 의 admin_audit 이 INSERT 한다).
CREATE TABLE hb_admin_audit (
    audit_id     BIGINT       AUTO_INCREMENT PRIMARY KEY,
    staff_id     VARCHAR(16)  NOT NULL,
    action       VARCHAR(40)  NOT NULL,          -- 예: voc.reply, member.status, notice.create
    target_type  VARCHAR(20)  NOT NULL,          -- 예: voc, member, notice, faqs
    target_id    VARCHAR(40)  NOT NULL,
    detail       JSON         NULL,              -- 바꾼 값(비밀번호 등 민감값은 넣지 않는다)
    ip           VARCHAR(45)  NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT hb_audit_staff_fk FOREIGN KEY (staff_id) REFERENCES hb_members(member_id),
    INDEX hb_audit_time_idx   (created_at),
    INDEX hb_audit_target_idx (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. 콘텐츠 분류 --------------------------------------------------------
--    공지 분류 / FAQ 분류 / 유실물 종류. 관리자 페이지의 '분류 관리'에서 추가·이름 변경·삭제한다.
--    글 테이블의 category 컬럼에는 여기의 name 이 그대로 들어간다(고정 목록 CHECK 는 두지 않는다).
CREATE TABLE hb_categories (
    kind        VARCHAR(10)  NOT NULL,           -- notice / faq / lost
    name        VARCHAR(10)  NOT NULL,
    sort_order  SMALLINT     NOT NULL DEFAULT 0, -- 보이는 순서(작은 것부터)
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (kind, name),
    CONSTRAINT hb_cat_kind_chk CHECK (kind IN ('notice','faq','lost'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
