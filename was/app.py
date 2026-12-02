# -*- coding: utf-8 -*-
"""
app.py — 한빛철도 승차권예매 백엔드 (Flask, 포트 5000)
SK Shieldus Rookies 보안관제 교육 — 격리 실습망 전용 "의도적 취약" 표적

- localStorage 로 처리하던 모든 기능을 Flask + PostgreSQL 로 이전
- DB 는 한빛철도 전용 `hanbit` (hb_schema.sql 로 적용된 16개 테이블). 앱은 테이블을 만들지 않는다.
- 세션(서명 쿠키) 기반 인증. 비밀번호는 werkzeug 해시(password_hash / guest_pw_hash).
- 접근 로그를 HB_ACCESS_LOG 경로에 JSON 라인으로 적재 (Splunk 전송)

[의도적 취약점]  오직 /api/login 한 곳만 Blind SQLi(Boolean-based).
                 나머지 모든 쿼리는 %s 파라미터 바인딩.
"""
import os, re, json, math, random, datetime, logging, time
from logging.handlers import RotatingFileHandler
from flask import Flask, request, jsonify, session, send_from_directory, g
from werkzeug.security import generate_password_hash, check_password_hash
from werkzeug.middleware.proxy_fix import ProxyFix

import database
from database import execute_query, execute_transaction, execute_raw_login

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

app = Flask(__name__, static_folder=os.path.join(BASE_DIR, "static"))
app.secret_key = os.environ.get("HB_SECRET_KEY", "hb-rookies-lab-secret-change-me")
app.config.update(SESSION_COOKIE_HTTPONLY=True, SESSION_COOKIE_SAMESITE="Lax")
app.config["MAX_CONTENT_LENGTH"] = 2 * 1024 * 1024   # 2MB 초과 요청은 413(RequestEntityTooLarge)로 거절
# web-waf(Apache) 가 한 홉 앞에 있다. X-Forwarded-For 의 마지막 1개(= 실제 클라이언트)를
# remote_addr 로 신뢰한다. 외부에 WAS 를 직접 노출하지 않으므로 x_for=1 로 충분하다.
app.wsgi_app = ProxyFix(app.wsgi_app, x_for=1)

# --------------------------------------------------------------------------
# 접근 로그 (web_access.json → Splunk). 실습망이므로 요청 본문도 적재해
# 레드팀 공격 페이로드를 관제팀이 탐지할 수 있게 한다.
# --------------------------------------------------------------------------
LOG_PATH = os.environ.get("HB_ACCESS_LOG", "/var/log/hanbit/access.log")
_access = logging.getLogger("hb.access")
_access.setLevel(logging.INFO)
try:
    os.makedirs(os.path.dirname(LOG_PATH), exist_ok=True)
    _h = RotatingFileHandler(LOG_PATH, maxBytes=20 * 1024 * 1024, backupCount=5, encoding="utf-8")
    _h.setFormatter(logging.Formatter("%(message)s"))
    _access.addHandler(_h)
except Exception:
    _access.addHandler(logging.StreamHandler())


# 비밀번호성 필드는 로그에 남기지 않는다(중첩 객체 — 예: guest.pw — 까지 재귀적으로).
MASK_KEYS = ("pw", "pw2", "op", "np", "np2", "gw", "gw2")


def _mask_body(obj):
    if isinstance(obj, dict):
        return {k: ("***" if k in MASK_KEYS else _mask_body(v)) for k, v in obj.items()}
    if isinstance(obj, list):
        return [_mask_body(v) for v in obj]
    return obj


def access_note(**kw):
    """엔드포인트에서 추가 로그 필드(login/pay/err 등)를 after_request 로 넘긴다."""
    try:
        g.log_extra.update(kw)
    except Exception:
        pass


def _write_access(status):
    """요청 1건을 JSON 한 줄로 적재. before/after(또는 예외 시 teardown)에서 한 번만 호출."""
    try:
        if getattr(g, "_access_logged", False):
            return
        g._access_logged = True
        rec = {
            "ts": datetime.datetime.now().astimezone().isoformat(),
            "ip": request.remote_addr,                       # ProxyFix 적용 → 실제 클라이언트 IP
            "method": request.method,
            "path": request.full_path.rstrip("?"),
            "status": status,
            "member": session.get("member_id"),
            "ua": request.headers.get("User-Agent", ""),
            "body": {},
        }
        try:
            if request.is_json:
                j = request.get_json(silent=True)
                if j is not None:
                    rec["body"] = _mask_body(j)
                else:                                        # is_json 이지만 깨진 JSON → body 는 {}, 원문 보존
                    raw = request.get_data(cache=True) or b""
                    if raw:
                        rec["body_raw"] = raw[:1024].decode("utf-8", "replace")
            else:
                raw = request.get_data(cache=True) or b""    # JSON 이 아니면 원문을 최대 1KB
                if raw:
                    rec["body_raw"] = raw[:1024].decode("utf-8", "replace")
        except Exception:
            pass   # 본문이 2MB 초과(413)·읽기 실패해도 접근 로그 라인(status 포함)은 남긴다
        sid = session.get("sid")                             # 비회원 추적용 세션 식별자
        if sid:
            rec["sid"] = sid
        t0 = getattr(g, "_t0", None)
        if t0 is not None:
            rec["dur_ms"] = round((time.monotonic() - t0) * 1000, 1)
        if getattr(g, "log_extra", None):
            rec.update(g.log_extra)
        _access.info(json.dumps(rec, ensure_ascii=False))
    except Exception:
        pass


@app.before_request
def _access_before():
    g._t0 = time.monotonic()
    g._access_logged = False
    g.log_extra = {}


@app.after_request
def _access_after(resp):
    # 정상/4xx/5xx(명시적 응답) 모두 여기서 기록된다(404·405·/·/static 포함).
    _write_access(resp.status_code)
    return resp


@app.teardown_request
def _access_teardown(exc):
    # after_request 가 돌지 못한 경우(처리되지 않은 예외)만 보강해서 기록한다.
    if exc is not None and not getattr(g, "_access_logged", False):
        _write_access(500)


# --------------------------------------------------------------------------
# 응답/검증 헬퍼
# --------------------------------------------------------------------------
def ok(data=None, status=200):
    return jsonify({"ok": True, "data": data or {}}), status


def fail(code, message, field=None, status=400):
    access_note(err=code)                                    # 오류코드는 after_request 로그에 합쳐진다
    err = {"code": code, "message": message}
    if field:
        err["field"] = field
    return jsonify({"ok": False, "error": err}), status


RE_ID = re.compile(r"^[a-z0-9]{4,16}$")
RE_PHONE = re.compile(r"^01[016789]\d{7,8}$")
RE_EMAIL = re.compile(r"^[^\s@]+@[^\s@]+\.[^\s@]+$")
RE_PW4 = re.compile(r"^\d{4}$")
RE_SEAT = re.compile(r"^[0-9]{1,2}[A-D]$")
RE_RID = re.compile(r"^HB\d{10}$")

LIVE = ("결제대기", "발권완료")


def pw_ok(stored_hash, pw):
    """werkzeug 해시와 평문 비교. 해시가 없거나 형식이 깨졌으면 불일치로 본다."""
    try:
        return bool(stored_hash) and check_password_hash(stored_hash, pw or "")
    except Exception:
        return False


def is_unique_violation(e, name):
    return name in str(e)


class TxAbort(Exception):
    """트랜잭션 안에서 조건 불충족(0행 갱신 등)을 알리고 전체 롤백시키기 위한 예외."""
    def __init__(self, code):
        Exception.__init__(self, code)
        self.code = code


def run_tx(fn):
    """fn(cur) 을 하나의 트랜잭션으로 실행한다. 예외가 나면 전체 롤백 후 다시 던진다.
    (rowcount 확인·행 잠금처럼 문장 사이에 판단이 필요한 경우에 쓴다.)"""
    conn = None
    try:
        conn = database._get()
        with conn.cursor() as cur:
            rv = fn(cur)
        conn.commit()
        return rv
    except Exception:
        if conn is not None:
            conn.rollback()
        raise
    finally:
        database._put(conn)


# 쿠폰 사용 처리. used=FALSE 인 행만 갱신하므로, 0행이면 이미 쓴 쿠폰이다(중복 사용 방지).
SQL_USE_COUPON = (
    "UPDATE hb_member_coupons SET used=TRUE, used_at=now() "
    "WHERE member_id=%s AND coupon_id=%s AND used=FALSE")


# 예약의 좌석을 반환 처리(= 다시 예매 가능). 좌석은 leg_id 로 구간에 연결되어 있다.
SQL_RELEASE_SEATS = (
    "UPDATE hb_reservation_seats SET released=TRUE WHERE NOT released AND leg_id IN "
    "(SELECT leg_id FROM hb_reservation_legs WHERE reservation_id=%s)")


def strong_pw(pw):
    return len(pw) >= 8 and re.search(r"[A-Za-z]", pw) and re.search(r"\d", pw)


def digits(s):
    return re.sub(r"\D", "", s or "")


def body():
    return request.get_json(silent=True) or {}


def today():
    return datetime.date.today()


def r100(n):
    # JS Math.round(n/100)*100 (0.5 올림)
    return int(math.floor(n / 100.0 + 0.5)) * 100


# --------------------------------------------------------------------------
# 열차 생성 — hanbit_index.html 의 JS 알고리즘을 그대로 Python 으로 이식
#   hash / rng(mulberry32) 는 32비트 부호없는 연산으로 정확히 재현
# --------------------------------------------------------------------------
MASK = 0xFFFFFFFF
ST = {s[0]: (s[1], s[2]) for s in database.SEED_STATIONS}
TT = {t[0]: {"name": t[1], "short": t[2], "spd": t[3], "rate": t[4], "base": t[5]}
      for t in database.SEED_TYPES}
CARS = database.SEED_CARS


def _imul(a, b):
    return ((a & MASK) * (b & MASK)) & MASK


def hash32(s):
    h = (1779033703 ^ len(s)) & MASK
    for ch in s:
        h = _imul(h ^ (ord(ch) & MASK), 3432918353)
        h = ((h << 13) & MASK) | (h >> 19)
    return h & MASK


def rng(seed):
    a = seed & MASK
    def nxt():
        nonlocal a
        a = (a + 0x6D2B79F5) & MASK
        t = _imul(a ^ (a >> 15), 1 | a)
        t = (((t + _imul(t ^ (t >> 7), 61 | t)) & MASK) ^ t) & MASK
        return ((t ^ (t >> 14)) & MASK) / 4294967296.0
    return nxt


def km(a, b):
    (x1, y1), (x2, y2) = ST[a], ST[b]
    x1, y1, x2, y2 = float(x1), float(y1), float(x2), float(y2)
    r = math.pi / 180
    h = (math.sin((x2 - x1) * r / 2) ** 2
         + math.cos(x1 * r) * math.cos(x2 * r) * math.sin((y2 - y1) * r / 2) ** 2)
    return int(math.floor(2 * 6371 * math.asin(math.sqrt(h)) * 1.28 + 8 + 0.5))


def gen_trains(dep, arr, date):
    d = km(dep, arr)
    r = rng(hash32(dep + arr + date))
    out = []
    t = 5 * 60 + 10 + int(math.floor(r() * 25))
    n = 0
    base_no = {"HX": 100, "SB": 1100, "DS": 1500}
    while t < 22 * 60 + 40:
        x = r()
        k = "HX" if x < .5 else ("SB" if x < .78 else "DS")
        T = TT[k]
        dm = int(math.floor(d / T["spd"] * 60 + 8 + r() * 12 + 0.5))
        no = str(base_no[k] + (hash32(dep + arr) % 50) * 4 + n)
        occ = min(1.0, .1 + r() * .98)
        out.append({"id": "%s|%s%s|%s|%s" % (date, k, no, dep, arr), "k": k, "no": no,
                    "dep": dep, "arr": arr, "date": date, "t": t, "dm": dm, "km": d, "occ": occ})
        n += 1
        t += 22 + int(math.floor(r() * 40))
    return out


def find_train(train_id):
    try:
        date, kno, dep, arr = train_id.split("|")
        trains = gen_trains(dep, arr, date)
        for tr in trains:
            if tr["id"] == train_id:
                return tr
    except Exception:
        pass
    return None


def fare(tr, cls):
    return r100((TT[tr["k"]]["base"] + tr["km"] * TT[tr["k"]]["rate"]) * (1.45 if cls == "특실" else 1))


def layout(cls):
    if cls == "특실":
        return {"rows": 10, "cols": ["A", "B", "C"], "aisle": 1}
    return {"rows": 15, "cols": ["A", "B", "C", "D"], "aisle": 2}


def cars_of(tr, cls):
    return [c[0] for c in CARS[tr["k"]] if c[1] == cls]


def is_taken(tr, car, seat_id, bk):
    # 시뮬레이션 점유(난수) 또는 실제 예약(bk)
    if rng(hash32(tr["id"] + str(car) + seat_id))() < tr["occ"]:
        return True
    return ("%s|%s|%s" % (tr["id"], car, seat_id)) in bk


def remain_car(tr, car, cls, bk):
    L = layout(cls)
    n = 0
    for rrow in range(1, L["rows"] + 1):
        for s in L["cols"]:
            if not is_taken(tr, car, str(rrow) + s, bk):
                n += 1
    return n


def remain(tr, cls, bk):
    return sum(remain_car(tr, c, cls, bk) for c in cars_of(tr, cls))


def leg_fare(unit, pax):
    return pax["ad"] * unit + pax["ch"] * r100(unit * .5) + pax["se"] * r100(unit * .7)


def booked_set():
    """DB 상 '반환되지 않은'(= 결제대기/발권완료) 좌석 집합."""
    rows = execute_query(
        "SELECT train_id, car_no, seat_no FROM hb_reservation_seats WHERE NOT released", fetch=True)
    return set("%s|%s|%s" % (r["train_id"], r["car_no"], r["seat_no"]) for r in rows)


def expire_holds():
    """결제기한(예약+20분) 지난 결제대기 예약 자동취소 + 좌석 반환."""
    execute_query(
        "UPDATE hb_reservations SET status='취소', cancel_reason='결제기한 경과' "
        "WHERE status='결제대기' AND deadline_at < now()")
    execute_query(
        "UPDATE hb_reservation_seats s SET released=TRUE "
        "FROM hb_reservation_legs l JOIN hb_reservations r ON r.reservation_id=l.reservation_id "
        "WHERE s.leg_id=l.leg_id AND r.status IN ('취소','반환완료') AND NOT s.released")


# --------------------------------------------------------------------------
# 예약 직렬화 (화면의 hb2_res 구조와 동일, 비밀번호는 제외)
# --------------------------------------------------------------------------
def res_to_dict(r, legs, seats):
    by_leg = {}
    for s in seats:
        by_leg.setdefault(s["leg_no"], []).append({"car": s["car_no"], "seat": s["seat_no"]})
    leg_list = []
    for l in sorted(legs, key=lambda x: x["leg_no"]):
        leg_list.append({
            "tr": {"id": l["train_id"], "k": l["train_type"].strip(), "no": l["train_no"],
                   "dep": l["dep_station"], "arr": l["arr_station"],
                   "date": l["run_date"].isoformat(), "t": l["dep_minute"], "dm": l["duration_min"]},
            "cls": l["seat_class"], "seats": by_leg.get(l["leg_no"], []), "fare": l["unit_fare"]})
    def iso(v):
        return v.isoformat() if v else None
    return {
        "id": r["reservation_id"], "status": r["status"],
        "owner": r["member_id"], "guest": ({"name": r["guest_name"]} if r["guest_name"] else None),
        "trip": r["trip_type"], "pax": {"ad": r["pax_adult"], "ch": r["pax_child"], "se": r["pax_senior"]},
        "total": r["total_amount"], "coupon": r["coupon_id"], "couponOff": r["coupon_off"],
        "method": r["pay_method"], "created": iso(r["created_at"]), "paidAt": iso(r["paid_at"]),
        "deadline": iso(r["deadline_at"]), "cancelReason": r["cancel_reason"],
        "refund": r["refund_amount"], "refundAt": iso(r["refunded_at"]), "legs": leg_list}


def load_res(rid):
    r = execute_query("SELECT * FROM hb_reservations WHERE reservation_id=%s", (rid,), fetch=True, one=True)
    if not r:
        return None
    legs = execute_query("SELECT * FROM hb_reservation_legs WHERE reservation_id=%s", (rid,), fetch=True)
    seats = execute_query(
        "SELECT l.leg_no, s.car_no, s.seat_no FROM hb_reservation_seats s "
        "JOIN hb_reservation_legs l ON l.leg_id=s.leg_id WHERE l.reservation_id=%s ORDER BY s.seat_id",
        (rid,), fetch=True)
    return res_to_dict(r, legs, seats)


def first_dep_ts(rid):
    # 서버 로컬시각(Asia/Seoul) 기준 naive timestamp — refund_calc 의 now()와 비교
    row = execute_query(
        "SELECT MIN(run_date::timestamp + (dep_minute || ' minutes')::interval) AS d "
        "FROM hb_reservation_legs WHERE reservation_id=%s", (rid,), fetch=True, one=True)
    return row["d"] if row else None


def current_member():
    return session.get("member_id")


def guest_rids():
    return set(session.get("guest_rids", []))


def owns(r):
    """예약 소유자 여부: 회원 본인 또는 세션에서 확인된 비회원 예약."""
    mid = current_member()
    if r["member_id"] and mid and r["member_id"] == mid:
        return True
    if not r["member_id"] and r["reservation_id"] in guest_rids():
        return True
    return False


# ==========================================================================
# 정적 서빙
# ==========================================================================
@app.route("/")
def index():
    return send_from_directory(BASE_DIR, "hanbit_index.html")


@app.route("/static/<path:p>")
def static_files(p):
    return send_from_directory(app.static_folder, p)


# ==========================================================================
# 1. 회원가입
# ==========================================================================
@app.route("/api/signup", methods=["POST"])
def api_signup():
    d = body()
    uid = (d.get("id") or "").strip()
    pw = d.get("pw") or ""
    pw2 = d.get("pw2") or ""
    name = (d.get("name") or "").strip()
    phone = digits(d.get("phone"))
    email = (d.get("email") or "").strip()
    if not RE_ID.match(uid):
        return fail("VALIDATION_ERROR", "아이디는 영문 소문자와 숫자 4~16자로 입력해 주세요.", "sid")
    # 탈퇴 회원도 행이 남아 있으므로(status='WITHDRAWN') 같은 아이디 재가입이 막힌다.
    exists = execute_query("SELECT 1 FROM hb_members WHERE member_id=%s", (uid,), fetch=True, one=True)
    if exists:
        return fail("ID_UNAVAILABLE", "사용할 수 없는 아이디예요.", "sid", 409)
    if not strong_pw(pw):
        return fail("VALIDATION_ERROR", "비밀번호는 영문과 숫자를 포함해 8자 이상이어야 해요.", "spw")
    if pw != pw2:
        return fail("VALIDATION_ERROR", "비밀번호 확인이 일치하지 않아요.", "spw2")
    if not name or len(name) > 20:
        return fail("VALIDATION_ERROR", "이름을 입력해 주세요.", "snm")
    if not RE_PHONE.match(phone):
        return fail("VALIDATION_ERROR", "휴대폰 번호를 확인해 주세요.", "sph")
    if not RE_EMAIL.match(email) or len(email) > 254:
        return fail("VALIDATION_ERROR", "이메일 주소를 확인해 주세요.", "sem")
    if not d.get("agree"):
        return fail("VALIDATION_ERROR", "필수 약관에 동의해 주세요.", "agree")
    try:
        execute_transaction([
            ("INSERT INTO hb_members (member_id,password_hash,name,phone,email) VALUES (%s,%s,%s,%s,%s)",
             (uid, generate_password_hash(pw), name, phone, email)),
            ("INSERT INTO hb_member_coupons (member_id,coupon_id) VALUES (%s,'NEW10')", (uid,)),
        ])
    except Exception as e:
        if is_unique_violation(e, "hb_members_pkey"):   # 동시에 같은 아이디로 가입
            return fail("ID_UNAVAILABLE", "사용할 수 없는 아이디예요.", "sid", 409)
        return fail("SERVER_ERROR", "가입 처리 중 오류가 발생했어요.", status=500)
    session["member_id"] = uid
    return ok({"member": {"id": uid, "name": name}}, 201)


# ==========================================================================
# 2. 로그인  ★★★ [의도적 취약점: Blind SQLi - 훈련용] ★★★
# ==========================================================================
@app.route("/api/login", methods=["POST"])
def api_login():
    d = body()
    uid = d.get("id") or ""
    upw = d.get("pw") or ""

    if not isinstance(uid, str) or not isinstance(upw, str):
        uid, upw = "", ""

    # [의도적 취약점: Blind SQLi - 훈련용]
    # 1단계: 아이디(uid)를 파라미터 바인딩 없이 SQL 에 직접 문자열 결합해 회원을 찾는다.
    #   자기 계정의 올바른 비밀번호와 함께 조건을 덧붙이면, 조건의 참/거짓이
    #   로그인 성공/실패로 드러난다 → Boolean 오라클.
    #   공격 예) id = hanbit' AND 1=1 --  + 올바른 pw → 성공
    #            id = hanbit' AND 1=2 --  + 올바른 pw → 실패
    # 2단계: 1단계가 돌려준 member_id 로 "바인딩된" 질의를 다시 해 저장된 해시를 읽고,
    #   비밀번호는 파이썬에서 werkzeug 해시로 검증한다. 그래서
    #   - '-- ' 로 비밀번호 조건을 지우는 인증 우회는 되지 않는다.
    #   - UNION 으로 다른 회원 아이디를 끼워 넣어도 그 회원의 실제 비밀번호가 필요하다.
    # 세미콜론은 거부한다(여러 문장 실행 차단). 조건 주입에는 필요 없다.
    member = None
    if ";" not in uid:
        vulnerable_sql = (
            "SELECT member_id FROM hb_members "
            "WHERE member_id = '" + uid + "' "
            "AND status = 'ACTIVE'"
        )
        try:
            rows = execute_raw_login(vulnerable_sql)
            if rows:
                found = execute_query(
                    "SELECT member_id, name, password_hash, role FROM hb_members "
                    "WHERE member_id=%s AND status='ACTIVE'",
                    (str(rows[0]["member_id"]),), fetch=True, one=True)
                if found and pw_ok(found["password_hash"], upw):
                    member = found
        except Exception:
            # 블라인드 유지: DB 오류·조회 데이터 절대 노출 금지. 실패와 동일 응답.
            member = None

    if member:
        session.clear()
        session["member_id"] = member["member_id"]
        access_note(login="success")
        return jsonify({"ok": True, "data": {"member": {
            "id": member["member_id"], "name": member["name"], "role": member["role"]}}}), 200
    # 실패: 성공과 상태코드(200) 동일, 사유(아이디/비번/주석오류) 구분 없는 동일 메시지
    access_note(login="fail")
    return jsonify({"ok": False, "error": {
        "code": "INVALID_CREDENTIALS",
        "message": "아이디 또는 비밀번호를 확인해 주세요."}}), 200


@app.route("/api/logout", methods=["POST"])
def api_logout():
    session.clear()
    return ok({})


# ==========================================================================
# 회원 정보 (마이페이지 연동 — 로그인 전제)
# ==========================================================================
def require_member():
    mid = current_member()
    if not mid:
        return None, fail("LOGIN_REQUIRED", "로그인이 필요한 서비스예요", status=401)
    u = execute_query("SELECT * FROM hb_members WHERE member_id=%s AND status='ACTIVE'",
                      (mid,), fetch=True, one=True)
    if not u:
        session.clear()
        return None, fail("LOGIN_REQUIRED", "로그인이 필요한 서비스예요", status=401)
    return u, None


def require_staff():
    """직원 전용 API 의 권한 확인. 세션의 회원을 DB 에서 다시 읽어(require_member)
    그 행의 role 이 STAFF 일 때만 통과시킨다. 세션·요청 값이 아니라 DB 값만 믿는다."""
    u, err = require_member()
    if err:
        return None, err
    if u.get("role") != "STAFF":
        return None, fail("FORBIDDEN", "직원만 이용할 수 있어요.", status=403)
    return u, None


@app.route("/api/me", methods=["GET"])
def api_me():
    u, err = require_member()
    if err:
        return err
    mid = u["member_id"]
    cnt = execute_query(
        "SELECT "
        "COALESCE(SUM((status='발권완료')::int),0) tk, "
        "COALESCE(SUM((status='결제대기')::int),0) hd "
        "FROM hb_reservations WHERE member_id=%s", (mid,), fetch=True, one=True)
    cart = execute_query("SELECT COUNT(*) c FROM hb_cart_items WHERE member_id=%s", (mid,), fetch=True, one=True)
    m = mileage_of(mid, u["donated_points"])
    return ok({"member": {"id": mid, "name": u["name"], "phone": u["phone"], "email": u["email"],
                          "joined": u["joined_on"].isoformat(), "donated": u["donated_points"],
                          "role": u["role"]},
               "counts": {"issued": cnt["tk"], "holding": cnt["hd"], "cart": cart["c"], "mileage": m["bal"]}})


@app.route("/api/me", methods=["PUT"])
def api_me_update():
    u, err = require_member()
    if err:
        return err
    d = body()
    if not pw_ok(u["password_hash"], d.get("pw")):
        return fail("WRONG_PASSWORD", "현재 비밀번호가 일치하지 않아요.", "pw", 403)
    name = (d.get("name") or "").strip()
    phone = digits(d.get("phone"))
    email = (d.get("email") or "").strip()
    if not name or len(name) > 20:
        return fail("VALIDATION_ERROR", "이름을 입력해 주세요.", "name")
    if not RE_PHONE.match(phone):
        return fail("VALIDATION_ERROR", "휴대폰 번호를 확인해 주세요.", "phone")
    if not RE_EMAIL.match(email) or len(email) > 254:
        return fail("VALIDATION_ERROR", "이메일 주소를 확인해 주세요.", "email")
    execute_query("UPDATE hb_members SET name=%s, phone=%s, email=%s, updated_at=now() WHERE member_id=%s",
                  (name, phone, email, u["member_id"]))
    return ok({"member": {"id": u["member_id"], "name": name, "phone": phone, "email": email}})


@app.route("/api/me/password", methods=["PUT"])
def api_me_password():
    u, err = require_member()
    if err:
        return err
    d = body()
    if not pw_ok(u["password_hash"], d.get("op")):
        return fail("WRONG_PASSWORD", "현재 비밀번호가 일치하지 않아요.", "op", 403)
    np = d.get("np") or ""
    if not strong_pw(np):
        return fail("VALIDATION_ERROR", "새 비밀번호는 영문과 숫자를 포함해 8자 이상이어야 해요.", "np")
    if np != (d.get("np2") or ""):
        return fail("VALIDATION_ERROR", "새 비밀번호 확인이 일치하지 않아요.", "np2")
    execute_query("UPDATE hb_members SET password_hash=%s, updated_at=now() WHERE member_id=%s",
                  (generate_password_hash(np), u["member_id"]))
    return ok({})


@app.route("/api/me/withdraw", methods=["POST"])
def api_me_withdraw():
    u, err = require_member()
    if err:
        return err
    d = body()
    if not pw_ok(u["password_hash"], d.get("pw")):
        return fail("WRONG_PASSWORD", "비밀번호가 일치하지 않아요.", "pw", 403)
    if not d.get("agree"):
        return fail("VALIDATION_ERROR", "안내 사항 확인에 동의해 주세요.", "agree")
    # 행은 남기고 상태만 바꾼다(요구사항 Q14). 예약은 지우지 않고, 같은 아이디 재가입은 막힌다.
    execute_query("UPDATE hb_members SET status='WITHDRAWN', withdrawn_at=now(), updated_at=now() "
                  "WHERE member_id=%s", (u["member_id"],))
    session.clear()
    return ok({})


# ==========================================================================
# 3. 열차 조회
# ==========================================================================
@app.route("/api/search", methods=["POST"])
def api_search():
    expire_holds()
    d = body()
    dep, arr = d.get("dep"), d.get("arr")
    date = d.get("date")
    trip = d.get("trip", "one")
    pax = d.get("pax") or {"ad": 1, "ch": 0, "se": 0}
    leg = int(d.get("leg", 1))
    filt = d.get("filt", "all")
    if dep not in ST or arr not in ST:
        return fail("VALIDATION_ERROR", "역 정보를 확인해 주세요.", "dep")
    if dep == arr:
        return fail("VALIDATION_ERROR", "출발역과 도착역이 같아요.", "arr")
    tmax = (today() + datetime.timedelta(days=30)).isoformat()
    tmin = today().isoformat()
    if not date or date < tmin or date > tmax:
        return fail("VALIDATION_ERROR", "가는 날은 오늘부터 30일 이내로 골라 주세요.", "date")
    if leg == 2:
        ret = d.get("ret")
        if not ret or ret < date or ret > tmax:
            return fail("VALIDATION_ERROR", "오는 날은 가는 날 이후, 30일 이내로 골라 주세요.", "ret")
        dep, arr, date = arr, dep, ret
    ad, ch, se = int(pax.get("ad", 0)), int(pax.get("ch", 0)), int(pax.get("se", 0))
    if ad + se < 1:
        return fail("VALIDATION_ERROR", "어른 또는 경로 승객이 1명 이상 있어야 해요.", "pax")
    if ad + ch + se > 9 or ad + ch + se < 1:
        return fail("VALIDATION_ERROR", "한 번에 9명까지 예매할 수 있어요.", "pax")

    paxN = ad + ch + se
    bk = booked_set()
    now = datetime.datetime.now()
    nowM = now.hour * 60 + now.minute if date == tmin else -1
    out = []
    for tr in gen_trains(dep, arr, date):
        if filt != "all" and tr["k"] != filt:
            continue
        row = {"id": tr["id"], "k": tr["k"], "no": tr["no"], "t": tr["t"], "dm": tr["dm"], "fares": {}}
        gone = tr["t"] <= nowM
        for cls in ("일반", "특실"):
            if not any(c[1] == cls for c in CARS[tr["k"]]):
                row["fares"][cls] = None
                continue
            n = 0 if gone else remain(tr, cls, bk)
            unit = fare(tr, cls)
            st = "DEPARTED" if gone else ("SOLD_OUT" if n == 0 else ("INSUFFICIENT" if n < paxN else "OK"))
            row["fares"][cls] = {"unit": unit, "total": leg_fare(unit, {"ad": ad, "ch": ch, "se": se}),
                                 "remain": n, "status": st}
        out.append(row)
    return ok({"leg": leg, "dep": dep, "arr": arr, "date": date, "km": km(dep, arr), "trains": out})


@app.route("/api/seats", methods=["GET"])
def api_seats():
    expire_holds()
    train_id = request.args.get("train", "")
    cls = request.args.get("cls", "일반")
    car = request.args.get("car")
    tr = find_train(train_id)
    if not tr:
        return fail("NOT_FOUND", "열차를 찾을 수 없어요.", status=404)
    if not any(c[1] == cls for c in CARS[tr["k"]]):
        return fail("VALIDATION_ERROR", "해당 등급이 없는 열차예요.", "cls")
    bk = booked_set()
    cs = cars_of(tr, cls)
    car = int(car) if car and int(car) in cs else cs[0]
    L = layout(cls)
    taken = []
    for rrow in range(1, L["rows"] + 1):
        for s in L["cols"]:
            sid = str(rrow) + s
            if is_taken(tr, car, sid, bk):
                taken.append(sid)
    return ok({"train": train_id, "cls": cls, "car": car,
               "cars": [{"car": c, "remain": remain_car(tr, c, cls, bk)} for c in cs],
               "layout": L, "taken": taken})


# ==========================================================================
# 4~6. 결제 / 예약만하기 / 예약승차권 결제  (POST /api/pay)
# ==========================================================================
def validate_legs(legs, pax):
    """서버 권위 검증: 열차 재생성→존재·등급 확인, 운임 재계산, 좌석 수 확인."""
    paxN = pax["ad"] + pax["ch"] + pax["se"]
    norm = []
    base = 0
    for l in legs:
        tr = find_train(l.get("train", ""))
        if not tr:
            return None, "존재하지 않는 열차예요."
        cls = l.get("cls")
        if cls not in ("일반", "특실") or not any(c[1] == cls for c in CARS[tr["k"]]):
            return None, "좌석 등급을 확인해 주세요."
        seats_in = l.get("seats") or []
        if not isinstance(seats_in, list) or len(seats_in) != paxN:
            return None, "승객 수와 좌석 수가 맞지 않아요."
        # 호차는 그 열차·등급의 호차여야 하고, 좌석은 배치(열·문자) 안에 있어야 한다.
        L = layout(cls)
        valid_cars = cars_of(tr, cls)
        seats, seen = [], set()
        for z in seats_in:
            if not isinstance(z, dict):
                return None, "좌석 번호를 확인해 주세요."
            seat = str(z.get("seat", ""))
            try:
                car = int(z.get("car"))
            except Exception:
                return None, "호차를 확인해 주세요."
            if car not in valid_cars:
                return None, "호차를 확인해 주세요."
            if (not RE_SEAT.match(seat) or seat[-1] not in L["cols"]
                    or not 1 <= int(seat[:-1]) <= L["rows"]):
                return None, "좌석 번호를 확인해 주세요."
            if (car, seat) in seen:
                return None, "같은 좌석을 두 번 선택했어요."
            seen.add((car, seat))
            seats.append({"car": car, "seat": seat})
        unit = fare(tr, cls)
        base += leg_fare(unit, pax)
        norm.append({"tr": tr, "cls": cls, "seats": seats, "unit": unit})
    return (norm, base), None


def pay_held_reservation(mid, pay_rid, d, mode):
    """예약승차권(결제대기)을 결제(발권완료)로 전환한다.
    금액은 요청 본문의 legs/pax 가 아니라 DB 에 저장된 구간 운임(unit_fare)과
    인원으로만 계산한다(금액 위변조 방지). 쿠폰 할인도 그 금액 기준이다."""
    method = d.get("method")
    if mode == "pay" and method not in ("신용·체크카드", "간편결제", "계좌이체"):
        return fail("VALIDATION_ERROR", "결제 수단을 선택해 주세요.", "method")
    r = execute_query("SELECT * FROM hb_reservations WHERE reservation_id=%s", (pay_rid,),
                      fetch=True, one=True)
    if not r or r["member_id"] != mid or r["status"] != "결제대기":
        return fail("HOLD_EXPIRED", "결제 기한이 지나 예약이 취소되었어요. 다시 예매해 주세요.", status=409)
    legs = execute_query("SELECT unit_fare FROM hb_reservation_legs WHERE reservation_id=%s",
                         (pay_rid,), fetch=True)
    if not legs:
        return fail("SERVER_ERROR", "결제 처리 중 오류가 발생했어요.", status=500)
    pax = {"ad": r["pax_adult"], "ch": r["pax_child"], "se": r["pax_senior"]}
    base = sum(leg_fare(l["unit_fare"], pax) for l in legs)

    coupon_id, off = None, 0
    if mode == "pay" and d.get("coupon"):
        c = execute_query(
            "SELECT c.rate FROM hb_member_coupons uc JOIN hb_coupons c ON c.coupon_id=uc.coupon_id "
            "WHERE uc.member_id=%s AND uc.coupon_id=%s AND uc.used=FALSE",
            (mid, d.get("coupon")), fetch=True, one=True)
        if c:
            coupon_id = d.get("coupon")
            off = r100(base * float(c["rate"]))
    total = base - off

    if d.get("amount") is not None and int(d.get("amount")) != total:
        return fail("AMOUNT_MISMATCH", "결제 금액이 서버 계산과 달라요. 다시 시도해 주세요.", status=400)

    card_last4 = ((digits(str(d.get("cardLast4") or ""))[-4:] or None)
                  if method == "신용·체크카드" else None)

    def tx(cur):
        # 상태 조건을 UPDATE 에도 걸어, 그 사이 취소·중복 결제된 예약은 0행이 되게 한다.
        cur.execute(
            "UPDATE hb_reservations SET status='발권완료', pay_method=%s, card_last4=%s, "
            "paid_at=now(), total_amount=%s, coupon_id=%s, coupon_off=%s "
            "WHERE reservation_id=%s AND member_id=%s AND status='결제대기'",
            (method, card_last4, total, coupon_id, off, pay_rid, mid))
        if cur.rowcount == 0:
            raise TxAbort("HOLD_EXPIRED")
        if coupon_id:
            cur.execute(SQL_USE_COUPON, (mid, coupon_id))
            if cur.rowcount == 0:
                raise TxAbort("COUPON_USED")

    try:
        run_tx(tx)
    except TxAbort as e:
        if e.code == "COUPON_USED":
            return fail("COUPON_USED", "이미 사용한 쿠폰이에요. 쿠폰을 다시 선택해 주세요.", "coupon", 409)
        return fail("HOLD_EXPIRED", "결제 기한이 지나 예약이 취소되었어요. 다시 예매해 주세요.", status=409)
    except Exception:
        return fail("SERVER_ERROR", "결제 처리 중 오류가 발생했어요.", status=500)
    access_note(pay="hold->issued", rid=pay_rid)
    return ok({"rid": pay_rid, "status": "발권완료", "total": total, "couponOff": off})


@app.route("/api/pay", methods=["POST"])
def api_pay():
    expire_holds()
    d = body()
    mode = d.get("mode", "pay")
    if mode not in ("pay", "hold"):
        return fail("VALIDATION_ERROR", "결제 모드를 확인해 주세요.", "mode")
    if not d.get("agree"):
        return fail("VALIDATION_ERROR", "필수 약관에 동의해 주세요.", "agree")
    # 예약승차권 결제 전환은 요청의 legs/pax 를 보지 않는다 → 아래 검증·계산을 타지 않고 따로 처리.
    if current_member() and d.get("rid"):
        return pay_held_reservation(current_member(), d.get("rid"), d, mode)
    pax_in = d.get("pax") or {}
    pax = {"ad": int(pax_in.get("ad", 0)), "ch": int(pax_in.get("ch", 0)), "se": int(pax_in.get("se", 0))}
    if pax["ad"] + pax["se"] < 1 or sum(pax.values()) > 9 or sum(pax.values()) < 1:
        return fail("VALIDATION_ERROR", "승객 구성을 확인해 주세요.", "pax")

    mid = current_member()
    guest = None
    if not mid:
        if mode == "hold":
            return fail("LOGIN_REQUIRED", "예약만 하기는 회원만 이용할 수 있어요.", status=401)
        g = d.get("guest") or {}
        gname = (g.get("name") or "").strip()
        gphone = digits(g.get("phone"))
        gpw = g.get("pw") or ""
        if not gname:
            return fail("VALIDATION_ERROR", "예매자 이름을 입력해 주세요.", "gn")
        if not RE_PHONE.match(gphone):
            return fail("VALIDATION_ERROR", "휴대폰 번호를 확인해 주세요.", "gp")
        if not RE_PW4.match(gpw):
            return fail("VALIDATION_ERROR", "비밀번호는 숫자 4자리로 입력해 주세요.", "gw")
        if gpw != (g.get("pw2") or ""):
            return fail("VALIDATION_ERROR", "비밀번호 확인이 일치하지 않아요.", "gw2")
        guest = {"name": gname, "phone": gphone, "pw": gpw}

    method = d.get("method")
    if mode == "pay" and method not in ("신용·체크카드", "간편결제", "계좌이체"):
        return fail("VALIDATION_ERROR", "결제 수단을 선택해 주세요.", "method")

    legs = d.get("legs") or []
    trip = d.get("trip", "round" if len(legs) > 1 else "one")
    if len(legs) != (2 if trip == "round" else 1):
        return fail("VALIDATION_ERROR", "여정 구간 수가 맞지 않아요.", "legs")
    res, msg = validate_legs(legs, pax)
    if msg:
        return fail("VALIDATION_ERROR", msg, "legs")
    norm, base = res

    # 쿠폰 (회원·즉시결제만)
    coupon_id, off = None, 0
    if mid and mode == "pay" and d.get("coupon"):
        c = execute_query(
            "SELECT c.rate FROM hb_member_coupons uc JOIN hb_coupons c ON c.coupon_id=uc.coupon_id "
            "WHERE uc.member_id=%s AND uc.coupon_id=%s AND uc.used=FALSE",
            (mid, d.get("coupon")), fetch=True, one=True)
        if c:
            coupon_id = d.get("coupon")
            off = r100(base * float(c["rate"]))
    total = base - off

    if d.get("amount") is not None and int(d.get("amount")) != total:
        return fail("AMOUNT_MISMATCH", "결제 금액이 서버 계산과 달라요. 다시 시도해 주세요.", status=400)

    # 신규 예약 — 좌석 선점 검사(최종은 UNIQUE 인덱스가 보장)
    bk = booked_set()
    for lg in norm:
        for z in lg["seats"]:
            key = "%s|%s|%s" % (lg["tr"]["id"], z["car"], z["seat"])
            if key in bk:
                return fail("SEAT_TAKEN", "선택한 좌석 중 일부가 먼저 예약되었어요. 열차를 다시 선택해 주세요.", status=409)

    status = "발권완료" if mode == "pay" else "결제대기"
    now_ts = datetime.datetime.now().astimezone()          # 시간대 포함(TIMESTAMPTZ 에 그대로 저장)
    deadline = now_ts + datetime.timedelta(minutes=20)
    card_last4 = None
    if mode == "pay" and method == "신용·체크카드":
        card_last4 = digits(str(d.get("cardLast4") or ""))[-4:]
        card_last4 = card_last4 if len(card_last4) == 4 else None
    guest_hash = generate_password_hash(guest["pw"]) if guest else None

    def build(rid):
        stmts = [(
            "INSERT INTO hb_reservations (reservation_id,member_id,guest_name,guest_phone,guest_pw_hash,"
            "trip_type,pax_adult,pax_child,pax_senior,total_amount,coupon_id,coupon_off,pay_method,"
            "card_last4,status,deadline_at,paid_at) VALUES "
            "(%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)",
            (rid, mid, guest["name"] if guest else None, guest["phone"] if guest else None,
             guest_hash, trip, pax["ad"], pax["ch"], pax["se"], total,
             coupon_id, off, method if mode == "pay" else None, card_last4,
             status, deadline, now_ts if mode == "pay" else None))]
        for i, lg in enumerate(norm):
            tr = lg["tr"]
            stmts.append((
                "INSERT INTO hb_reservation_legs (reservation_id,leg_no,train_id,train_type,train_no,"
                "dep_station,arr_station,run_date,dep_minute,duration_min,seat_class,unit_fare) "
                "VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)",
                (rid, i + 1, tr["id"], tr["k"], tr["no"], tr["dep"], tr["arr"], tr["date"],
                 tr["t"], tr["dm"], lg["cls"], lg["unit"])))
            for z in lg["seats"]:
                # 좌석은 방금 넣은 구간의 leg_id 에 연결한다.
                stmts.append((
                    "INSERT INTO hb_reservation_seats (leg_id,train_id,car_no,seat_no) "
                    "SELECT leg_id,%s,%s,%s FROM hb_reservation_legs "
                    "WHERE reservation_id=%s AND leg_no=%s",
                    (tr["id"], z["car"], z["seat"], rid, i + 1)))
        return stmts

    rid = None
    for _ in range(5):                                      # 예약번호가 겹치면 다시 뽑는다
        cand = "HB" + today().strftime("%m%d") + ("%06d" % random.randint(0, 999999))

        def tx(cur, stmts=build(cand)):
            for sql, params in stmts:
                cur.execute(sql, params)
            # 쿠폰 사용 처리를 예약 생성과 같은 트랜잭션에서 한다. 이미 쓴 쿠폰이면 예약도 롤백.
            if mode == "pay" and coupon_id:
                cur.execute(SQL_USE_COUPON, (mid, coupon_id))
                if cur.rowcount == 0:
                    raise TxAbort("COUPON_USED")

        try:
            run_tx(tx)
            rid = cand
            break
        except TxAbort:
            return fail("COUPON_USED", "이미 사용한 쿠폰이에요. 쿠폰을 다시 선택해 주세요.", "coupon", 409)
        except Exception as e:
            if is_unique_violation(e, "hb_seat_live_uq"):   # 동시 예약 경쟁에서 밀림
                return fail("SEAT_TAKEN", "선택한 좌석 중 일부가 먼저 예약되었어요. 열차를 다시 선택해 주세요.", status=409)
            if is_unique_violation(e, "hb_reservations_pkey"):
                continue
            return fail("SERVER_ERROR", "예매 처리 중 오류가 발생했어요.", status=500)
    if not rid:
        return fail("SERVER_ERROR", "예매 처리 중 오류가 발생했어요.", status=500)

    if d.get("cartId"):
        # 본인(회원 또는 같은 세션) 장바구니일 때만 지운다.
        clause, cparams = cart_owner_clause()
        execute_query("DELETE FROM hb_cart_items WHERE cart_id=%s AND " + clause,
                      tuple([str(d.get("cartId"))] + cparams))
    if not mid:
        session.setdefault("guest_rids", [])
        session["guest_rids"] = list(set(session["guest_rids"] + [rid]))
        session.modified = True
    access_note(pay="new", mode=mode, rid=rid)
    return ok({"rid": rid, "status": status, "total": total, "couponOff": off,
               "deadline": deadline.isoformat() if mode == "hold" else None}, 201)


# ==========================================================================
# 6. 비회원 승차권 확인 / 이용내역
# ==========================================================================
@app.route("/api/guest-ticket", methods=["POST"])
def api_guest_ticket():
    expire_holds()
    d = body()
    kind = d.get("type", "guest")
    pw = d.get("pw") or ""
    results = []
    if kind == "guest" and d.get("by", "id") == "id":
        rid = (d.get("rid") or "").upper()
        r = execute_query("SELECT * FROM hb_reservations WHERE reservation_id=%s", (rid,), fetch=True, one=True)
        if not r:
            return fail("NOT_FOUND", "예약번호를 찾을 수 없어요.", "lid", 404)
        if r["member_id"]:
            return fail("MEMBER_TICKET", "회원으로 예매한 승차권이에요. 로그인 후 승차권 확인 메뉴를 이용하세요.", "lid", 403)
        if not pw_ok(r["guest_pw_hash"], pw):
            return fail("WRONG_PASSWORD", "비밀번호가 일치하지 않아요.", "lpw", 403)
        results = [r]
    else:
        name = (d.get("name") or "").strip()
        phone = digits(d.get("phone"))
        if not name or not RE_PHONE.match(phone) or not RE_PW4.match(pw):
            return fail("VALIDATION_ERROR", "이름, 휴대폰 번호, 비밀번호 4자리를 확인해 주세요.",
                        "lerr" if kind == "guest" else "herr")
        statuses = LIVE if kind == "guest" else ("결제대기", "발권완료", "반환완료", "취소")
        # 비밀번호는 해시라서 SQL 에서 비교할 수 없다. 이름·휴대폰으로 찾은 뒤 하나씩 검증한다.
        cands = execute_query(
            "SELECT * FROM hb_reservations WHERE guest_name=%s AND guest_phone=%s "
            "AND member_id IS NULL AND status = ANY(%s) ORDER BY created_at DESC LIMIT 50",
            (name, phone, list(statuses)), fetch=True)
        results = [r for r in cands if pw_ok(r["guest_pw_hash"], pw)]
        if kind == "guest" and not results:
            return fail("NOT_FOUND", "일치하는 승차권이 없어요. 입력 정보를 확인해 주세요.", "lerr", 404)
    rids = [r["reservation_id"] for r in results]
    session.setdefault("guest_rids", [])
    session["guest_rids"] = list(set(session["guest_rids"] + rids))
    session.modified = True
    return ok({"reservations": [load_res(rid) for rid in rids]})


# ==========================================================================
# 7. 내 예약 목록 / 상세
# ==========================================================================
@app.route("/api/reservations", methods=["GET"])
def api_reservations():
    expire_holds()
    u, err = require_member()
    if err:
        return err
    mid = u["member_id"]
    view = request.args.get("view", "all")
    where = "member_id=%s"
    params = [mid]
    if view == "myticket":
        rows = execute_query(
            "SELECT r.* FROM hb_reservations r WHERE r.member_id=%s AND r.status='발권완료' "
            "AND (SELECT MIN(run_date) FROM hb_reservation_legs l WHERE l.reservation_id=r.reservation_id) "
            ">= CURRENT_DATE - 1 ORDER BY created_at DESC", (mid,), fetch=True)
    elif view == "reserved":
        rows = execute_query("SELECT * FROM hb_reservations WHERE member_id=%s AND status='결제대기' "
                             "ORDER BY created_at DESC", (mid,), fetch=True)
    elif view == "refund":
        rows = execute_query("SELECT * FROM hb_reservations WHERE member_id=%s AND status='발권완료' "
                             "ORDER BY created_at DESC", (mid,), fetch=True)
    elif view == "recent":
        rows = execute_query("SELECT * FROM hb_reservations WHERE member_id=%s "
                             "ORDER BY created_at DESC LIMIT 3", (mid,), fetch=True)
    else:  # history / all
        per = request.args.get("per", "all")
        if per in ("1m", "3m"):
            days = 30 if per == "1m" else 90
            rows = execute_query(
                "SELECT * FROM hb_reservations WHERE member_id=%s AND created_at > now() - %s::interval "
                "ORDER BY created_at DESC", (mid, "%d days" % days), fetch=True)
        else:
            rows = execute_query("SELECT * FROM hb_reservations WHERE member_id=%s "
                                 "ORDER BY created_at DESC", (mid,), fetch=True)
    return ok({"view": view, "reservations": [load_res(r["reservation_id"]) for r in rows]})


@app.route("/api/reservations/<rid>", methods=["GET"])
def api_reservation_detail(rid):
    r = execute_query("SELECT * FROM hb_reservations WHERE reservation_id=%s", (rid,), fetch=True, one=True)
    if not r:
        return fail("NOT_FOUND", "예약을 찾을 수 없어요.", status=404)
    if not owns(r):
        return fail("FORBIDDEN", "조회 권한이 없어요.", status=403)
    data = load_res(rid)
    if r["status"] == "결제대기" and r["deadline_at"]:
        left = (r["deadline_at"] - datetime.datetime.now(r["deadline_at"].tzinfo)).total_seconds()
        data["minutesLeft"] = max(0, math.ceil(left / 60))
    return ok({"reservation": data})


# ==========================================================================
# 8. 반환 / 취소
# ==========================================================================
@app.route("/api/reservations/<rid>/cancel", methods=["POST"])
def api_reservation_cancel(rid):
    u, err = require_member()
    if err:
        return err
    r = execute_query("SELECT * FROM hb_reservations WHERE reservation_id=%s", (rid,), fetch=True, one=True)
    if not r:
        return fail("NOT_FOUND", "예약을 찾을 수 없어요.", status=404)
    if r["member_id"] != u["member_id"]:
        return fail("FORBIDDEN", "권한이 없어요.", status=403)
    if r["status"] != "결제대기":
        return fail("INVALID_STATE", "결제 전 예약만 취소할 수 있어요.", status=409)
    execute_transaction([
        ("UPDATE hb_reservations SET status='취소', cancel_reason='고객 취소' WHERE reservation_id=%s", (rid,)),
        (SQL_RELEASE_SEATS, (rid,)),
    ])
    return ok({"id": rid, "status": "취소", "cancelReason": "고객 취소"})


def refund_calc(rid, total):
    dep = first_dep_ts(rid)
    if dep is None:
        return None
    now = datetime.datetime.now()
    h = (dep - now).total_seconds() / 3600.0
    if h <= 0:
        return {"departed": True}
    rate = 0 if h >= 24 else (0.05 if h >= 3 else 0.10)
    fee = r100(total * rate)
    return {"hoursLeft": round(h, 1), "rate": rate, "fee": fee, "refund": total - fee}


@app.route("/api/reservations/<rid>/refund-quote", methods=["GET"])
def api_refund_quote(rid):
    r = execute_query("SELECT * FROM hb_reservations WHERE reservation_id=%s", (rid,), fetch=True, one=True)
    if not r:
        return fail("NOT_FOUND", "예약을 찾을 수 없어요.", status=404)
    if not owns(r):
        return fail("FORBIDDEN", "권한이 없어요.", status=403)
    if r["status"] != "발권완료":
        return fail("INVALID_STATE", "발권한 승차권만 반환할 수 있어요.", status=409)
    c = refund_calc(rid, r["total_amount"])
    if c and c.get("departed"):
        return fail("DEPARTED", "이미 출발한 열차가 포함되어 있어요. 역 창구에서 반환하거나 전화반환을 접수해 주세요.", status=409)
    c["id"] = rid
    c["total"] = r["total_amount"]
    return ok(c)


@app.route("/api/reservations/<rid>/refund", methods=["POST"])
def api_refund(rid):
    r = execute_query("SELECT * FROM hb_reservations WHERE reservation_id=%s", (rid,), fetch=True, one=True)
    if not r:
        return fail("NOT_FOUND", "예약을 찾을 수 없어요.", status=404)
    if not owns(r):
        return fail("FORBIDDEN", "권한이 없어요.", status=403)
    if r["status"] != "발권완료":
        return fail("INVALID_STATE", "발권한 승차권만 반환할 수 있어요.", status=409)
    c = refund_calc(rid, r["total_amount"])
    if c and c.get("departed"):
        return fail("DEPARTED", "이미 출발한 열차가 포함되어 있어요. 역 창구에서 반환해 주세요.", status=409)
    stmts = [
        ("UPDATE hb_reservations SET status='반환완료', refund_amount=%s, refunded_at=now() "
         "WHERE reservation_id=%s", (c["refund"], rid)),
        (SQL_RELEASE_SEATS, (rid,)),
    ]
    if r["coupon_id"] and r["member_id"]:
        stmts.append(("UPDATE hb_member_coupons SET used=FALSE, used_at=NULL "
                      "WHERE member_id=%s AND coupon_id=%s", (r["member_id"], r["coupon_id"])))
    execute_transaction(stmts)
    return ok({"id": rid, "status": "반환완료", "fee": c["fee"], "refund": c["refund"],
               "couponRestored": bool(r["coupon_id"] and r["member_id"])})


# ==========================================================================
# 마이페이지 — 마일리지 / 기부 (회원 기능 유지용)
# ==========================================================================
def mileage_of(mid, donated):
    row = execute_query("SELECT COALESCE(SUM(total_amount),0) s FROM hb_reservations "
                        "WHERE member_id=%s AND status='발권완료'", (mid,), fetch=True, one=True)
    earned = int(math.floor(int(row["s"]) * 0.05))
    return {"earned": earned, "used": donated, "bal": max(0, earned - donated)}


@app.route("/api/mileage", methods=["GET"])
def api_mileage():
    u, err = require_member()
    if err:
        return err
    m = mileage_of(u["member_id"], u["donated_points"])
    coupons = execute_query(
        "SELECT c.coupon_id id, c.name, c.rate, uc.used FROM hb_member_coupons uc "
        "JOIN hb_coupons c ON c.coupon_id=uc.coupon_id WHERE uc.member_id=%s", (u["member_id"],), fetch=True)
    for c in coupons:
        c["rate"] = float(c["rate"])
    return ok({"earned": m["earned"], "used": m["used"], "bal": m["bal"], "coupons": coupons})


@app.route("/api/mileage/donate", methods=["POST"])
def api_donate():
    u, err = require_member()
    if err:
        return err
    try:
        amt = int(body().get("amt", 0))
    except Exception:
        amt = 0
    if amt < 100 or amt % 100:
        return fail("VALIDATION_ERROR", "100점 단위로 입력해 주세요.", "amt")
    mid = u["member_id"]

    def tx(cur):
        # 회원 행을 잠근 뒤 잔액을 다시 계산한다 → 동시 요청은 줄을 서고, 잔액 초과 차감이 안 된다.
        cur.execute("SELECT donated_points FROM hb_members WHERE member_id=%s FOR UPDATE", (mid,))
        donated = cur.fetchone()["donated_points"]
        cur.execute("SELECT COALESCE(SUM(total_amount),0) s FROM hb_reservations "
                    "WHERE member_id=%s AND status='발권완료'", (mid,))
        earned = int(math.floor(int(cur.fetchone()["s"]) * 0.05))
        bal = max(0, earned - donated)
        if amt > bal:
            raise TxAbort("OVER_BALANCE")
        cur.execute("UPDATE hb_members SET donated_points=donated_points+%s, updated_at=now() "
                    "WHERE member_id=%s", (amt, mid))
        return bal - amt

    try:
        left = run_tx(tx)
    except TxAbort:
        return fail("VALIDATION_ERROR", "기부 가능한 마일리지보다 많아요.", "amt")
    return ok({"donated": amt, "bal": left})


# ==========================================================================
# 9. 장바구니
# ==========================================================================
def cart_owner_clause():
    mid = current_member()
    if mid:
        return "member_id=%s", [mid]
    sid = session.get("sid")
    if not sid:
        sid = "s" + ("%012d" % random.randint(0, 10 ** 12))
        session["sid"] = sid
    return "session_key=%s", [sid]


@app.route("/api/cart", methods=["GET"])
def api_cart_list():
    clause, params = cart_owner_clause()
    rows = execute_query("SELECT * FROM hb_cart_items WHERE " + clause + " ORDER BY created_at",
                        tuple(params), fetch=True)
    items = []
    for r in rows:
        q = r["query"]
        legs = r["legs"]
        total = sum(leg_fare(l["fare"], {"ad": q["ad"], "ch": q["ch"], "se": q["se"]}) for l in legs)
        items.append({"id": r["cart_id"], "at": r["created_at"].astimezone().isoformat(),
                      "q": q, "legs": legs, "total": total})
    return ok({"items": items})


@app.route("/api/cart", methods=["POST"])
def api_cart_add():
    d = body()
    clause, params = cart_owner_clause()
    cnt = execute_query("SELECT COUNT(*) c FROM hb_cart_items WHERE " + clause, tuple(params),
                       fetch=True, one=True)
    if cnt["c"] >= 10:
        return fail("CART_FULL", "장바구니에는 10건까지 담을 수 있어요.", status=409)
    q = d.get("q") or {}
    pax = {"ad": int(q.get("ad", 0)), "ch": int(q.get("ch", 0)), "se": int(q.get("se", 0))}
    res, msg = validate_legs(d.get("legs") or [], pax)
    if msg:
        return fail("VALIDATION_ERROR", msg, "legs")
    norm, _ = res
    legs_json = [{"tr": {"id": lg["tr"]["id"], "k": lg["tr"]["k"], "no": lg["tr"]["no"],
                         "dep": lg["tr"]["dep"], "arr": lg["tr"]["arr"], "date": lg["tr"]["date"],
                         "t": lg["tr"]["t"], "dm": lg["tr"]["dm"]},
                  "cls": lg["cls"], "seats": lg["seats"], "fare": lg["unit"]} for lg in norm]
    cart_id = "C" + str(int(datetime.datetime.now().timestamp() * 1000))
    mid = current_member()
    sid = None if mid else session.get("sid")
    execute_query("INSERT INTO hb_cart_items (cart_id,member_id,session_key,query,legs) "
                  "VALUES (%s,%s,%s,%s,%s)",
                  (cart_id, mid, sid, json.dumps(q, ensure_ascii=False),
                   json.dumps(legs_json, ensure_ascii=False)))
    return ok({"id": cart_id}, 201)


@app.route("/api/cart/<cart_id>", methods=["DELETE"])
def api_cart_del(cart_id):
    clause, params = cart_owner_clause()
    r = execute_query("SELECT 1 FROM hb_cart_items WHERE cart_id=%s AND " + clause,
                     tuple([cart_id] + params), fetch=True, one=True)
    if not r:
        return fail("FORBIDDEN", "삭제 권한이 없어요.", status=403)
    execute_query("DELETE FROM hb_cart_items WHERE cart_id=%s", (cart_id,))
    return ok({"id": cart_id})


# ==========================================================================
# 10. 신청 양식 / 조회수
# ==========================================================================
FORM_IDS = {"refund-station", "refund-cash", "delay-refund", "ext-receipt", "voc", "idea",
            "macro-report", "safety-report", "meeting-room", "ads", "deposit-refund", "biz"}
FORM_PREFIX = {"voc": "V", "idea": "I", "macro-report": "M", "safety-report": "R"}


@app.route("/api/form", methods=["POST"])
def api_form():
    d = body()
    form_id = d.get("formId")
    if form_id not in FORM_IDS:
        return fail("VALIDATION_ERROR", "알 수 없는 신청 양식이에요.", "formId")
    data = d.get("data") or {}
    # 요약: title → org → company → rid → tno → place → kind → form_id
    summary = next((str(data[k]) for k in ("title", "org", "company", "rid", "tno", "place", "kind")
                    if data.get(k)), form_id)
    pre = FORM_PREFIX.get(form_id, "A")
    mid = current_member()
    sid = None if mid else session.get("sid")
    if not mid and not sid:
        sid = "s" + ("%012d" % random.randint(0, 10 ** 12))
        session["sid"] = sid
    no = None
    for _ in range(5):                                      # 접수번호가 겹치면 다시 뽑는다
        cand = pre + "-" + ("%05d" % random.randint(0, 99999))
        try:
            execute_query(
                "INSERT INTO hb_form_submissions (submission_no,form_id,summary,data,member_id,session_key) "
                "VALUES (%s,%s,%s,%s,%s,%s)",
                (cand, form_id, summary[:200], json.dumps(data, ensure_ascii=False), mid, sid))
            no = cand
            break
        except Exception as e:
            if is_unique_violation(e, "hb_form_submissions_pkey"):
                continue
            return fail("SERVER_ERROR", "접수 처리 중 오류가 발생했어요.", status=500)
    if not no:
        return fail("SERVER_ERROR", "접수 처리 중 오류가 발생했어요.", status=500)
    return ok({"no": no, "formId": form_id, "summary": summary[:200], "status": "접수 완료",
               "at": datetime.datetime.now().astimezone().isoformat()}, 201)


@app.route("/api/forms/mine", methods=["GET"])
def api_forms_mine():
    form_id = request.args.get("formId")
    if form_id not in FORM_IDS:
        return fail("VALIDATION_ERROR", "알 수 없는 신청 양식이에요.", "formId")
    clause, params = cart_owner_clause()  # 동일한 소유자 판별(member 또는 session)
    rows = execute_query(
        "SELECT submission_no,summary,created_at,status,reply,replied_at FROM hb_form_submissions "
        "WHERE form_id=%s AND " + clause +
        " ORDER BY created_at DESC", tuple([form_id] + params), fetch=True)
    return ok({"items": [{"no": r["submission_no"], "summary": r["summary"],
                          "at": r["created_at"].astimezone().isoformat(), "status": r["status"],
                          "reply": r["reply"], "repliedAt": iso_or_none(r["replied_at"])} for r in rows]})


@app.route("/api/forms/<no>", methods=["GET"])
def api_form_lookup(no):
    r = execute_query(
        "SELECT submission_no,summary,created_at,status,reply,replied_at,member_id,session_key "
        "FROM hb_form_submissions WHERE submission_no=%s",
        (no.upper(),), fetch=True, one=True)
    if not r:
        return fail("NOT_FOUND", "해당 접수번호를 찾을 수 없어요.", status=404)
    out = {"no": r["submission_no"], "summary": r["summary"],
           "at": r["created_at"].astimezone().isoformat(), "status": r["status"]}
    # 답변 본문은 접수한 본인에게만 준다. 접수번호만 아는 제3자에게는 상태까지만.
    mid, sid = current_member(), session.get("sid")
    mine = bool((mid and r["member_id"] == mid) or
                (not r["member_id"] and sid and r["session_key"] == sid))
    if mine and r["reply"]:
        out["reply"] = r["reply"]
        out["repliedAt"] = iso_or_none(r["replied_at"])
    return ok(out)


def iso_or_none(dt):
    return dt.astimezone().isoformat() if dt else None


# ==========================================================================
# 직원 전용 — 고객의 소리 조회
# ==========================================================================
VOC_PAGE_SIZE = 20
VOC_KINDS = {"칭찬", "불편", "건의", "문의"}
VOC_STATUS_SQL = {"wait": " AND reply IS NULL", "done": " AND reply IS NOT NULL", "all": ""}


def _voc_data(raw):
    if isinstance(raw, str):                                # 컬럼이 text 여도 동작하게
        try:
            raw = json.loads(raw)
        except Exception:
            raw = {}
    return raw if isinstance(raw, dict) else {}


@app.route("/api/staff/voc", methods=["GET"])
def api_staff_voc():
    """고객의 소리 목록. 본문은 빼고 한 쪽(20건)씩 준다.
    status=wait|done|all, kind=유형, q=검색어(접수번호·제목·내용·작성자), page=쪽 번호."""
    u, err = require_staff()                                # STAFF 가 아니면 401/403
    if err:
        return err
    status = request.args.get("status") or "wait"
    if status not in VOC_STATUS_SQL:
        return fail("VALIDATION_ERROR", "상태 값을 확인해 주세요.", "status")
    where, params = "form_id='voc'", []
    kind = (request.args.get("kind") or "").strip()
    if kind:
        if kind not in VOC_KINDS:
            return fail("VALIDATION_ERROR", "유형 값을 확인해 주세요.", "kind")
        where += " AND data->>'kind'=%s"
        params.append(kind)
    q = (request.args.get("q") or "").strip()[:50]
    if q:
        like = "%" + q.replace("\\", "\\\\").replace("%", "\\%").replace("_", "\\_") + "%"
        where += (" AND (submission_no ILIKE %s OR summary ILIKE %s OR data->>'body' ILIKE %s "
                  "OR data->>'name' ILIKE %s OR member_id ILIKE %s)")
        params += [like] * 5
    cnt = execute_query(
        "SELECT COUNT(*) a, COALESCE(SUM((reply IS NULL)::int),0) w FROM hb_form_submissions WHERE " + where,
        tuple(params), fetch=True, one=True)
    counts = {"all": cnt["a"], "wait": cnt["w"], "done": cnt["a"] - cnt["w"]}
    total = counts[status]
    pages = max(1, -(-total // VOC_PAGE_SIZE))
    try:
        page = int(request.args.get("page") or 1)
    except ValueError:
        page = 1
    page = min(max(page, 1), pages)
    rows = execute_query(
        "SELECT submission_no, summary, data, member_id, status, created_at, replied_at "
        "FROM hb_form_submissions WHERE " + where + VOC_STATUS_SQL[status] +
        " ORDER BY created_at DESC, submission_no LIMIT %s OFFSET %s",
        tuple(params + [VOC_PAGE_SIZE, (page - 1) * VOC_PAGE_SIZE]), fetch=True)
    items = []
    for r in rows:
        d = _voc_data(r["data"])
        items.append({"no": r["submission_no"], "kind": d.get("kind"), "title": d.get("title") or r["summary"],
                      "name": d.get("name"), "member": r["member_id"], "status": r["status"],
                      "at": r["created_at"].astimezone().isoformat(),
                      "repliedAt": iso_or_none(r["replied_at"])})
    access_note(staff=u["member_id"])
    return ok({"items": items, "counts": counts, "total": total,
               "page": page, "pages": pages, "size": VOC_PAGE_SIZE})


RE_VOC_NO = re.compile(r"^V-[0-9]{5}$")


@app.route("/api/staff/voc/<no>", methods=["GET"])
def api_staff_voc_detail(no):
    """고객의 소리 1건의 본문과 답변."""
    u, err = require_staff()
    if err:
        return err
    no = (no or "").upper()
    if not RE_VOC_NO.match(no):
        return fail("VALIDATION_ERROR", "접수번호 형식을 확인해 주세요.", "no")
    r = execute_query(
        "SELECT submission_no, summary, data, member_id, status, created_at, reply, replied_at, replied_by "
        "FROM hb_form_submissions WHERE submission_no=%s AND form_id='voc'", (no,), fetch=True, one=True)
    if not r:
        return fail("NOT_FOUND", "해당 접수번호를 찾을 수 없어요.", status=404)
    access_note(staff=u["member_id"], voc=no)
    return ok({"no": r["submission_no"], "summary": r["summary"], "data": _voc_data(r["data"]),
               "member": r["member_id"], "status": r["status"],
               "at": r["created_at"].astimezone().isoformat(),
               "reply": r["reply"], "repliedAt": iso_or_none(r["replied_at"]), "repliedBy": r["replied_by"]})


VOC_REPLY_MAX = 2000


@app.route("/api/staff/voc/<no>/reply", methods=["POST"])
def api_staff_voc_reply(no):
    """직원이 고객의 소리에 답변을 남긴다(다시 보내면 답변을 고친다).
    권한은 require_staff 가 DB 의 role 로 확인한다. 답변은 일반 텍스트로만 저장·표시한다."""
    u, err = require_staff()
    if err:
        return err
    no = (no or "").upper()
    if not RE_VOC_NO.match(no):
        return fail("VALIDATION_ERROR", "접수번호 형식을 확인해 주세요.", "no")
    reply = body().get("reply")
    if not isinstance(reply, str) or not reply.strip():
        return fail("VALIDATION_ERROR", "답변 내용을 입력해 주세요.", "reply")
    reply = reply.strip()
    if len(reply) > VOC_REPLY_MAX:
        return fail("VALIDATION_ERROR", "답변은 %d자까지 쓸 수 있어요." % VOC_REPLY_MAX, "reply")
    r = execute_query(
        "UPDATE hb_form_submissions SET reply=%s, replied_at=now(), replied_by=%s, status='답변 완료' "
        "WHERE submission_no=%s AND form_id='voc' "
        "RETURNING submission_no, status, reply, replied_at, replied_by",
        (reply, u["member_id"], no), fetch=True, one=True)
    if not r:
        return fail("NOT_FOUND", "해당 접수번호를 찾을 수 없어요.", status=404)
    access_note(staff=u["member_id"], voc_reply=no)
    return ok({"no": r["submission_no"], "status": r["status"], "reply": r["reply"],
               "repliedAt": iso_or_none(r["replied_at"]), "repliedBy": r["replied_by"]})


@app.route("/api/view", methods=["POST"])
def api_view():
    d = body()
    vtype = d.get("type")
    tid = str(d.get("id", ""))
    if vtype not in ("notice", "faq", "stations", "lost", "travel") or not tid or len(tid) > 40:
        return fail("VALIDATION_ERROR", "조회 대상을 확인해 주세요.", "type")
    row = execute_query(
        "INSERT INTO hb_page_views (view_type,target_id,view_count) VALUES (%s,%s,1) "
        "ON CONFLICT (view_type,target_id) DO UPDATE SET view_count=hb_page_views.view_count+1, "
        "updated_at=now() RETURNING view_count", (vtype, tid), fetch=True, one=True)
    return ok({"type": vtype, "id": tid, "count": row["view_count"]})


# ==========================================================================
if __name__ == "__main__":
    database.init_pool()
    database.check_db()        # 접속·스키마 확인만 한다. 테이블은 hb_schema.sql 로 이미 적용되어 있다.
    app.run(host=os.environ.get("HB_HOST", "0.0.0.0"),
            port=int(os.environ.get("HB_PORT", "5000")), threaded=True)
