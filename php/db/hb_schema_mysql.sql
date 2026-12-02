-- =====================================================================
-- 한빛철도 승차권예매 (Hanbit Rail) — MariaDB 스키마 (APM 전환본)
-- 원본: PostgreSQL schema.sql 을 MariaDB 10.11 용으로 이식
-- 대상 DB : hanbit (utf8mb4). 모든 객체는 hb_ 접두사. 엔진 InnoDB.
-- 실행: mysql -u root --default-character-set=utf8mb4 -e "source db/hb_schema_mysql.sql"
--
-- [PostgreSQL → MariaDB 주요 변경]
--  SERIAL              -> INT AUTO_INCREMENT
--  BOOLEAN             -> TINYINT(1) (true/false -> 1/0)
--  TIMESTAMPTZ         -> DATETIME (타임존 소실: 앱/DB 모두 Asia/Seoul 로 규율)
--  NUMERIC             -> DECIMAL
--  JSONB               -> JSON
--  CURRENT_DATE/now()  -> CURDATE()/CURRENT_TIMESTAMP
--  정규식 CHECK(~)     -> 제거(아이디/휴대폰/예약번호/좌석번호/접수번호는 앱에서 검증)
--  부분 유니크 인덱스  -> 생성컬럼(live_key)+UNIQUE 로 재현 (hb_reservation_seats)
--  setval(시퀀스)      -> 불필요(AUTO_INCREMENT 가 명시 INSERT 후 자동 조정)
-- =====================================================================
SET NAMES utf8mb4;
USE hanbit;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS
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
    CONSTRAINT hb_mem_status_chk CHECK (status IN ('ACTIVE','WITHDRAWN')),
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
        member_id IS NOT NULL
        OR (guest_name IS NOT NULL AND guest_phone IS NOT NULL AND guest_pw_hash IS NOT NULL)),
    CONSTRAINT hb_res_pax_chk    CHECK (
        pax_adult + pax_senior >= 1 AND pax_adult + pax_child + pax_senior <= 9),
    CONSTRAINT hb_res_member_fk  FOREIGN KEY (member_id) REFERENCES hb_members(member_id),
    CONSTRAINT hb_res_coupon_fk  FOREIGN KEY (coupon_id) REFERENCES hb_coupons(coupon_id),
    INDEX hb_res_member_idx (member_id, status),
    INDEX hb_res_guest_idx  (guest_name, guest_phone),
    INDEX hb_res_hold_idx   (status, deadline_at)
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
    CONSTRAINT hb_notice_cat_chk CHECK (category IN ('공지','이벤트'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_faqs (
    faq_no      INT          AUTO_INCREMENT PRIMARY KEY,
    category    VARCHAR(10)  NOT NULL,
    question    VARCHAR(300) NOT NULL,
    answer      TEXT         NOT NULL,
    CONSTRAINT hb_faq_cat_chk CHECK (category IN ('승차권','반환','회원','결제','기타'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hb_lost_items (
    item_id     VARCHAR(10)  PRIMARY KEY,
    category    VARCHAR(10)  NOT NULL,
    description VARCHAR(100) NOT NULL,
    station     VARCHAR(20)  NOT NULL,
    found_on    DATE         NOT NULL,
    CONSTRAINT hb_lost_cat_chk CHECK (category IN ('지갑','휴대폰','가방','우산','의류','전자기기','도서','기타')),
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
    has_stay    TINYINT(1)   NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 기초 데이터
-- =====================================================================
INSERT INTO hb_stations (station_name, lat, lng, sort_order) VALUES
 ('서울',37.556,126.972,1),('용산',37.530,126.965,2),('광명',37.416,126.885,3),('수원',37.266,127.000,4),
 ('천안아산',36.794,127.104,5),('오송',36.620,127.327,6),('대전',36.332,127.434,7),('김천구미',36.114,128.181,8),
 ('동대구',35.879,128.628,9),('신경주',35.798,129.139,10),('울산',35.552,129.139,11),('부산',35.115,129.042,12),
 ('익산',35.940,126.946,13),('전주',35.850,127.162,14),('광주송정',35.138,126.791,15),('목포',34.791,126.386,16),
 ('여수엑스포',34.753,127.749,17),('청량리',37.580,127.047,18),('강릉',37.764,128.900,19),('포항',36.072,129.343,20);

INSERT INTO hb_train_types (type_code,name,short_name,speed_kmh,rate_per_km,base_fare,color,description) VALUES
 ('HX','HX 한빛고속','HX',190,118,2400,'#0b5fb0','최고 시속 300km급 고속열차. 주요 거점역만 정차해 가장 빠르게 이동해요.'),
 ('SB','새빛 준고속','새빛',120,84,1800,'#1a8fd0','중규모 역까지 정차하는 준고속열차. 속도와 운임의 균형이 좋아요.'),
 ('DS','다솜 일반열차','다솜',88,58,1200,'#5a6a80','작은 역까지 촘촘히 서는 일반열차. 가장 저렴한 운임으로 여유롭게 여행해요.');

INSERT INTO hb_train_cars (type_code,car_no,seat_class) VALUES
 ('HX',1,'일반'),('HX',2,'일반'),('HX',3,'특실'),('HX',4,'일반'),('HX',5,'일반'),('HX',6,'일반'),('HX',7,'일반'),('HX',8,'일반'),
 ('SB',1,'일반'),('SB',2,'특실'),('SB',3,'일반'),('SB',4,'일반'),('SB',5,'일반'),('SB',6,'일반'),
 ('DS',1,'일반'),('DS',2,'일반'),('DS',3,'일반'),('DS',4,'일반'),('DS',5,'일반');

INSERT INTO hb_coupons (coupon_id,name,rate) VALUES ('NEW10','신규가입 10% 할인쿠폰',0.100);

-- 체험 계정 hanbit / hanbit1234 (werkzeug pbkdf2 해시. PHP 이식 시 동일 포맷 검증)
INSERT INTO hb_members (member_id, password_hash, name, phone, email) VALUES
 ('hanbit','pbkdf2:sha256:600000$hbSeedSalt2026ab$db93eebdadb42519acb49fd88468654f08c01e2f531f8bab2feab37c6456d98d',
  '김한빛','01012345678','hanbit@example.com');
INSERT INTO hb_member_coupons (member_id, coupon_id) VALUES ('hanbit','NEW10');

INSERT INTO hb_notices (notice_id, category, title, body, posted_on) VALUES
 (1,'공지','연말연시 특별 수송 기간 승차권 예매 안내','12월 20일부터 1월 4일까지 특별 수송 기간에는 HX·새빛 열차가 하루 24회 증편됩니다. 증편 열차는 출발 30일 전 오전 7시부터 예매할 수 있어요.','2026-11-25'),
 (2,'공지','홈페이지 정기 점검 안내 (12월 3일 02:00~05:00)','점검 시간에는 승차권 예매·조회·반환을 포함한 모든 서비스가 일시 중단됩니다.','2026-11-24'),
 (3,'이벤트','첫 예매 고객 마일리지 2배 적립','회원 가입 후 첫 승차권을 결제하시면 운임의 10%를 마일리지로 적립해 드립니다. 12월 31일 결제분까지 적용돼요.','2026-11-20'),
 (4,'공지','비회원 승차권 확인 방법 변경 안내','비회원 승차권은 예약번호와 예매 시 입력한 4자리 비밀번호, 또는 이름·휴대폰 번호·비밀번호로 확인할 수 있습니다.','2026-11-15'),
 (5,'이벤트','겨울 동해 해돋이 여행상품 조기 예약 15% 할인','12월 10일까지 동해 해돋이 기차여행 상품을 예약하시면 15% 할인된 가격으로 이용할 수 있어요.','2026-11-10'),
 (6,'공지','불법 매크로 예매 단속 강화 안내','매크로 프로그램을 이용한 예매가 확인되면 해당 승차권은 취소되고 회원 자격이 제한됩니다. 의심 사례는 암표·매크로제보 메뉴로 알려 주세요.','2026-11-05'),
 (7,'공지','개인정보 처리방침 개정 안내','개인정보 보유 기간과 처리 위탁 업체 정보가 변경되었습니다. 자세한 내용은 개인정보처리방침 전문을 확인해 주세요.','2026-11-01'),
 (8,'공지','열차 내 분실물 처리 절차 안내','열차 내 분실물은 종착역 유실물센터에서 7일간 보관한 뒤 경찰서로 이관됩니다.','2026-10-28');

INSERT INTO hb_faqs (faq_no, category, question, answer) VALUES
 (1,'승차권','회원가입 없이도 예매할 수 있나요?','네. 결제 단계에서 이름, 휴대폰 번호, 숫자 4자리 비밀번호를 입력하면 비회원으로 예매돼요. 확인은 비회원서비스 > 승차권 확인에서 해요.'),
 (2,'승차권','왕복 승차권은 어떻게 예매하나요?','예매 창에서 왕복을 고르고 오는 날을 입력하세요. 가는 열차와 좌석을 고른 뒤 오는 열차를 이어서 선택하면 한 번에 결제돼요.'),
 (3,'승차권','예약만 하고 나중에 결제할 수 있나요?','철도회원은 결제 화면에서 "예약만 하기"를 누르면 20분 동안 좌석이 확보돼요. 예약승차권 조회·취소에서 기한 안에 결제하세요.'),
 (4,'반환','반환 수수료는 얼마인가요?','출발 1일 전까지는 무료, 그 이후 출발 3시간 전까지는 5%, 출발 직전까지는 10%예요. 출발 후에는 역 창구에서만 반환할 수 있어요.'),
 (5,'반환','역에서 산 승차권도 홈페이지에서 환불할 수 있나요?','반환 > 역구입 승차권 환불 신청에서 승차권 발행번호와 환불 계좌를 입력하면 돼요.'),
 (6,'회원','아이디를 잊어버렸어요.','고객의 소리에 가입 시 이름과 휴대폰 번호를 남겨 주시면 확인해 드려요.'),
 (7,'회원','마일리지는 어떻게 쌓이나요?','발권한 승차권 결제 금액의 5%가 HX 마일리지로 적립돼요. 반환하면 적립도 취소돼요.'),
 (8,'결제','어떤 결제 수단을 쓸 수 있나요?','신용·체크카드, 간편결제, 계좌이체를 쓸 수 있어요. 이 사이트는 실습용이라 실제 결제는 이뤄지지 않아요.'),
 (9,'기타','어린이 혼자 예매할 수 있나요?','어린이만 탑승하는 예매는 받지 않아요. 어른 또는 경로 승객이 1명 이상 함께 있어야 해요.'),
 (10,'기타','열차에 자전거를 가지고 탈 수 있나요?','새빛·다솜 열차의 자전거 거치대 칸에 한해 접이식이 아닌 자전거도 실을 수 있어요. 자세한 기준은 열차 내 물품 휴대 기준을 확인하세요.');

INSERT INTO hb_travel_packages (pkg_no,title,place,duration,price,itinerary,has_stay) VALUES
 (0,'동해 해돋이 기차여행','강릉','1박 2일',129000,'["청량리역 출발 · 강릉 도착","강릉 시내 관광 후 숙소 체크인","새벽 정동진 해돋이 감상","경포 해변 산책 후 귀경"]',TRUE),
 (1,'남도 미식 열차','목포 · 여수엑스포','2박 3일',259000,'["용산역 출발 · 목포 도착","목포 근대역사거리 산책 · 해산물 만찬","여수엑스포 이동 · 밤바다 야경","여수 수산시장 둘러보고 귀경"]',TRUE),
 (2,'천년 고도 경주 산책','신경주','당일',69000,'["서울역 출발 · 신경주 도착","불국사 · 석굴암 관람","대릉원 · 첨성대 산책","신경주역 출발 귀경"]',FALSE),
 (3,'전주 한옥마을 하루','전주','당일',59000,'["용산역 출발 · 전주 도착","한옥마을 · 경기전 둘러보기","전주 비빔밥 점심","전주역 출발 귀경"]',FALSE);

-- hb_lost_items 40건은 화면의 LOST 생성 로직을 별도 시드 스크립트로 적재(요구사항 Q11). 여기서는 비움.
