-- =====================================================================
-- 한빛철도 승차권예매 (Hanbit Rail) — PostgreSQL 스키마
-- 대상 DB : 10.0.20.10:5432 (한빛철도 전용 DB, 모든 객체는 hb_ 접두사)
-- 인코딩  : UTF8 (한글 상태값 사용)
-- =====================================================================
BEGIN;

-- 1. 기준 데이터 ------------------------------------------------------
CREATE TABLE hb_stations (
    station_name  VARCHAR(20)  PRIMARY KEY,
    lat           NUMERIC(8,5) NOT NULL,
    lng           NUMERIC(8,5) NOT NULL,
    sort_order    SMALLINT     NOT NULL UNIQUE
);

CREATE TABLE hb_train_types (
    type_code     CHAR(2)      PRIMARY KEY CHECK (type_code IN ('HX','SB','DS')),
    name          VARCHAR(30)  NOT NULL,
    short_name    VARCHAR(10)  NOT NULL,
    speed_kmh     SMALLINT     NOT NULL,
    rate_per_km   SMALLINT     NOT NULL,
    base_fare     INTEGER      NOT NULL,
    color         CHAR(7)      NOT NULL,
    description   VARCHAR(200) NOT NULL
);

CREATE TABLE hb_train_cars (
    type_code     CHAR(2)      NOT NULL REFERENCES hb_train_types(type_code),
    car_no        SMALLINT     NOT NULL CHECK (car_no BETWEEN 1 AND 20),
    seat_class    VARCHAR(4)   NOT NULL CHECK (seat_class IN ('일반','특실')),
    PRIMARY KEY (type_code, car_no)
);

-- 2. 회원 / 쿠폰 ------------------------------------------------------
CREATE TABLE hb_members (
    member_id      VARCHAR(16)  PRIMARY KEY CHECK (member_id ~ '^[a-z0-9]{4,16}$'),
    password_hash  VARCHAR(255) NOT NULL,
    name           VARCHAR(20)  NOT NULL,
    phone          VARCHAR(11)  NOT NULL CHECK (phone ~ '^01[016789][0-9]{7,8}$'),
    email          VARCHAR(254) NOT NULL,
    joined_on      DATE         NOT NULL DEFAULT CURRENT_DATE,
    donated_points INTEGER      NOT NULL DEFAULT 0 CHECK (donated_points >= 0),
    status         VARCHAR(10)  NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','WITHDRAWN')),
    withdrawn_at   TIMESTAMPTZ,
    created_at     TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at     TIMESTAMPTZ  NOT NULL DEFAULT now(),
    role           VARCHAR(10)  NOT NULL DEFAULT 'MEMBER' CHECK (role IN ('MEMBER','STAFF'))
);

CREATE TABLE hb_coupons (
    coupon_id     VARCHAR(20)  PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    rate          NUMERIC(4,3) NOT NULL CHECK (rate > 0 AND rate < 1)
);

CREATE TABLE hb_member_coupons (
    member_coupon_id SERIAL      PRIMARY KEY,
    member_id        VARCHAR(16) NOT NULL REFERENCES hb_members(member_id),
    coupon_id        VARCHAR(20) NOT NULL REFERENCES hb_coupons(coupon_id),
    used             BOOLEAN     NOT NULL DEFAULT FALSE,
    issued_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    used_at          TIMESTAMPTZ,
    UNIQUE (member_id, coupon_id)
);

-- 3. 예약 / 구간 / 좌석 ------------------------------------------------
CREATE TABLE hb_reservations (
    reservation_id VARCHAR(12)  PRIMARY KEY CHECK (reservation_id ~ '^HB[0-9]{10}$'),
    member_id      VARCHAR(16)  REFERENCES hb_members(member_id),
    guest_name     VARCHAR(20),
    guest_phone    VARCHAR(11),
    guest_pw_hash  VARCHAR(255),
    trip_type      VARCHAR(5)   NOT NULL CHECK (trip_type IN ('one','round')),
    pax_adult      SMALLINT     NOT NULL DEFAULT 0 CHECK (pax_adult  >= 0),
    pax_child      SMALLINT     NOT NULL DEFAULT 0 CHECK (pax_child  >= 0),
    pax_senior     SMALLINT     NOT NULL DEFAULT 0 CHECK (pax_senior >= 0),
    total_amount   INTEGER      NOT NULL CHECK (total_amount >= 0),
    coupon_id      VARCHAR(20)  REFERENCES hb_coupons(coupon_id),
    coupon_off     INTEGER      NOT NULL DEFAULT 0,
    pay_method     VARCHAR(20)  CHECK (pay_method IN ('신용·체크카드','간편결제','계좌이체')),
    card_last4     CHAR(4),
    status         VARCHAR(10)  NOT NULL CHECK (status IN ('결제대기','발권완료','반환완료','취소')),
    cancel_reason  VARCHAR(50),
    deadline_at    TIMESTAMPTZ  NOT NULL,
    paid_at        TIMESTAMPTZ,
    refund_amount  INTEGER,
    refunded_at    TIMESTAMPTZ,
    created_at     TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CONSTRAINT hb_res_owner_chk CHECK (
        member_id IS NOT NULL
        OR (guest_name IS NOT NULL AND guest_phone IS NOT NULL AND guest_pw_hash IS NOT NULL)),
    CONSTRAINT hb_res_pax_chk CHECK (
        pax_adult + pax_senior >= 1 AND pax_adult + pax_child + pax_senior <= 9)
);
CREATE INDEX hb_res_member_idx ON hb_reservations (member_id, status);
CREATE INDEX hb_res_guest_idx  ON hb_reservations (guest_name, guest_phone);
CREATE INDEX hb_res_hold_idx   ON hb_reservations (deadline_at) WHERE status = '결제대기';

CREATE TABLE hb_reservation_legs (
    leg_id          SERIAL       PRIMARY KEY,
    reservation_id  VARCHAR(12)  NOT NULL REFERENCES hb_reservations(reservation_id) ON DELETE CASCADE,
    leg_no          SMALLINT     NOT NULL CHECK (leg_no IN (1,2)),
    train_id        VARCHAR(80)  NOT NULL,
    train_type      CHAR(2)      NOT NULL REFERENCES hb_train_types(type_code),
    train_no        VARCHAR(6)   NOT NULL,
    dep_station     VARCHAR(20)  NOT NULL REFERENCES hb_stations(station_name),
    arr_station     VARCHAR(20)  NOT NULL REFERENCES hb_stations(station_name),
    run_date        DATE         NOT NULL,
    dep_minute      SMALLINT     NOT NULL CHECK (dep_minute BETWEEN 0 AND 1439),
    duration_min    SMALLINT     NOT NULL CHECK (duration_min > 0),
    seat_class      VARCHAR(4)   NOT NULL CHECK (seat_class IN ('일반','특실')),
    unit_fare       INTEGER      NOT NULL CHECK (unit_fare > 0),
    UNIQUE (reservation_id, leg_no),
    CHECK (dep_station <> arr_station)
);
CREATE INDEX hb_leg_train_idx ON hb_reservation_legs (train_id);

CREATE TABLE hb_reservation_seats (
    seat_id   SERIAL      PRIMARY KEY,
    leg_id    INTEGER     NOT NULL REFERENCES hb_reservation_legs(leg_id) ON DELETE CASCADE,
    train_id  VARCHAR(80) NOT NULL,
    car_no    SMALLINT    NOT NULL CHECK (car_no BETWEEN 1 AND 20),
    seat_no   VARCHAR(3)  NOT NULL CHECK (seat_no ~ '^[0-9]{1,2}[A-D]$'),
    released  BOOLEAN     NOT NULL DEFAULT FALSE
);
CREATE UNIQUE INDEX hb_seat_live_uq
    ON hb_reservation_seats (train_id, car_no, seat_no) WHERE NOT released;

-- 4. 장바구니 / 신청 양식 / 조회수 ---------------------------------------
CREATE TABLE hb_cart_items (
    cart_id      VARCHAR(20)  PRIMARY KEY,
    member_id    VARCHAR(16)  REFERENCES hb_members(member_id),
    session_key  VARCHAR(64),
    query        JSONB        NOT NULL,
    legs         JSONB        NOT NULL,
    created_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CHECK (member_id IS NOT NULL OR session_key IS NOT NULL)
);
CREATE INDEX hb_cart_owner_idx ON hb_cart_items (member_id, session_key);

CREATE TABLE hb_form_submissions (
    submission_no VARCHAR(8)   PRIMARY KEY CHECK (submission_no ~ '^[VIMRAS]-[0-9]{5}$'),
    form_id       VARCHAR(20)  NOT NULL CHECK (form_id IN (
                      'group','refund-station','refund-cash','delay-refund','ext-receipt',
                      'voc','idea','macro-report','safety-report','meeting-room','ads',
                      'deposit-refund','biz','season')),
    summary       VARCHAR(200) NOT NULL,
    data          JSONB        NOT NULL,
    member_id     VARCHAR(16)  REFERENCES hb_members(member_id),
    session_key   VARCHAR(64),
    status        VARCHAR(10)  NOT NULL DEFAULT '접수 완료',
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    reply         TEXT,                                   -- 직원 답변 (migrations/001)
    replied_at    TIMESTAMPTZ,
    replied_by    VARCHAR(16)  REFERENCES hb_members(member_id)
);
CREATE INDEX hb_form_member_idx ON hb_form_submissions (member_id, form_id);

CREATE TABLE hb_page_views (
    view_type   VARCHAR(10) NOT NULL CHECK (view_type IN ('notice','faq','stations','lost','travel')),
    target_id   VARCHAR(40) NOT NULL,
    view_count  INTEGER     NOT NULL DEFAULT 0,
    updated_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
    PRIMARY KEY (view_type, target_id)
);

-- 5. 게시 콘텐츠 (현재 JS 하드코딩 → DB 이전) -----------------------------
CREATE TABLE hb_notices (
    notice_id   SERIAL       PRIMARY KEY,
    category    VARCHAR(10)  NOT NULL CHECK (category IN ('공지','이벤트')),
    title       VARCHAR(200) NOT NULL,
    body        TEXT         NOT NULL,
    posted_on   DATE         NOT NULL
);

CREATE TABLE hb_faqs (
    faq_no      SERIAL       PRIMARY KEY,
    category    VARCHAR(10)  NOT NULL CHECK (category IN ('승차권','반환','회원','결제','기타')),
    question    VARCHAR(300) NOT NULL,
    answer      TEXT         NOT NULL
);

CREATE TABLE hb_lost_items (
    item_id     VARCHAR(10)  PRIMARY KEY,
    category    VARCHAR(10)  NOT NULL CHECK (category IN ('지갑','휴대폰','가방','우산','의류','전자기기','도서','기타')),
    description VARCHAR(100) NOT NULL,
    station     VARCHAR(20)  NOT NULL REFERENCES hb_stations(station_name),
    found_on    DATE         NOT NULL
);
CREATE INDEX hb_lost_search_idx ON hb_lost_items (found_on, station, category);

CREATE TABLE hb_travel_packages (
    pkg_no      SMALLINT     PRIMARY KEY,
    title       VARCHAR(100) NOT NULL,
    place       VARCHAR(50)  NOT NULL,
    duration    VARCHAR(20)  NOT NULL,
    price       INTEGER      NOT NULL,
    itinerary   JSONB        NOT NULL,
    has_stay    BOOLEAN      NOT NULL DEFAULT FALSE
);

-- =====================================================================
-- 기초 데이터
-- =====================================================================
INSERT INTO hb_stations (station_name, lat, lng, sort_order) VALUES
 ('서울',37.556,126.972,1),('용산',37.530,126.965,2),('광명',37.416,126.885,3),('수원',37.266,127.000,4),
 ('천안아산',36.794,127.104,5),('오송',36.620,127.327,6),('대전',36.332,127.434,7),('김천구미',36.114,128.181,8),
 ('동대구',35.879,128.628,9),('신경주',35.798,129.139,10),('울산',35.552,129.139,11),('부산',35.115,129.042,12),
 ('익산',35.940,126.946,13),('전주',35.850,127.162,14),('광주송정',35.138,126.791,15),('목포',34.791,126.386,16),
 ('여수엑스포',34.753,127.749,17),('청량리',37.580,127.047,18),('강릉',37.764,128.900,19),('포항',36.072,129.343,20);

INSERT INTO hb_train_types VALUES
 ('HX','HX 한빛고속','HX',190,118,2400,'#0b5fb0','최고 시속 300km급 고속열차. 주요 거점역만 정차해 가장 빠르게 이동해요.'),
 ('SB','새빛 준고속','새빛',120,84,1800,'#1a8fd0','중규모 역까지 정차하는 준고속열차. 속도와 운임의 균형이 좋아요.'),
 ('DS','다솜 일반열차','다솜',88,58,1200,'#5a6a80','작은 역까지 촘촘히 서는 일반열차. 가장 저렴한 운임으로 여유롭게 여행해요.');

INSERT INTO hb_train_cars VALUES
 ('HX',1,'일반'),('HX',2,'일반'),('HX',3,'특실'),('HX',4,'일반'),('HX',5,'일반'),('HX',6,'일반'),('HX',7,'일반'),('HX',8,'일반'),
 ('SB',1,'일반'),('SB',2,'특실'),('SB',3,'일반'),('SB',4,'일반'),('SB',5,'일반'),('SB',6,'일반'),
 ('DS',1,'일반'),('DS',2,'일반'),('DS',3,'일반'),('DS',4,'일반'),('DS',5,'일반');

INSERT INTO hb_coupons VALUES ('NEW10','신규가입 10% 할인쿠폰',0.100);

-- 체험 계정 hanbit / hanbit1234 (werkzeug pbkdf2 해시, check_password_hash로 검증됨)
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
SELECT setval('hb_notices_notice_id_seq', 8);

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
SELECT setval('hb_faqs_faq_no_seq', 10);

INSERT INTO hb_travel_packages VALUES
 (0,'동해 해돋이 기차여행','강릉','1박 2일',129000,'["청량리역 출발 · 강릉 도착","강릉 시내 관광 후 숙소 체크인","새벽 정동진 해돋이 감상","경포 해변 산책 후 귀경"]',TRUE),
 (1,'남도 미식 열차','목포 · 여수엑스포','2박 3일',259000,'["용산역 출발 · 목포 도착","목포 근대역사거리 산책 · 해산물 만찬","여수엑스포 이동 · 밤바다 야경","여수 수산시장 둘러보고 귀경"]',TRUE),
 (2,'천년 고도 경주 산책','신경주','당일',69000,'["서울역 출발 · 신경주 도착","불국사 · 석굴암 관람","대릉원 · 첨성대 산책","신경주역 출발 귀경"]',FALSE),
 (3,'전주 한옥마을 하루','전주','당일',59000,'["용산역 출발 · 전주 도착","한옥마을 · 경기전 둘러보기","전주 비빔밥 점심","전주역 출발 귀경"]',FALSE);

-- hb_lost_items 40건은 화면의 LOST 생성 로직(시드 'lost-items')을 시드 스크립트로 한 번 실행해 고정 날짜로 적재 (요구사항 Q11)

COMMIT;
