# -*- coding: utf-8 -*-
"""
database.py — PostgreSQL 연결 풀 및 쿼리 헬퍼
한빛철도 승차권예매 (SK Shieldus Rookies 보안관제 실습용 표적)

- 대상 DB: 한빛철도 전용 DB `hanbit` (계정 `hanbit_app`). 테이블 16개는 hb_schema.sql 로
  이미 적용되어 있으므로, 이 앱은 테이블을 만들지 않는다. 기동 시 check_db() 로 확인만 한다.
- psycopg2 ThreadedConnectionPool 사용
- execute_query / execute_transaction / execute_raw_login / check_db 를 app.py 에 제공

주의: 일반 쿼리 실행 함수는 모두 "파라미터 바인딩"(%s + 튜플)을 전제로 한다.
      의도적 취약점(Blind SQLi)은 app.py 의 /api/login 한 곳에서만,
      execute_raw_login() 으로 문자열을 직접 넘겨 사용한다.
"""
import os
import psycopg2
from psycopg2 import pool
from psycopg2.extras import RealDictCursor


def _env(name, default=None):
    """HB_DB_* 를 우선하고, 없으면 인계 문서의 env 파일 키(DB_*)를 쓴다."""
    return os.environ.get("HB_" + name) or os.environ.get(name) or default


DB_CONFIG = {
    "host": _env("DB_HOST", "10.0.20.10"),
    "port": int(_env("DB_PORT", "5432")),
    "dbname": _env("DB_NAME", "hanbit"),
    "user": _env("DB_USER", "hanbit_app"),
    # 비밀번호 기본값은 두지 않는다. 환경변수(HB_DB_PASSWORD 또는 DB_PASSWORD)로만 받는다.
    "password": _env("DB_PASSWORD", ""),
}

# 로그인 전용 질의의 실행 시간 상한(ms). pg_sleep 류로 연결을 오래 붙잡지 못하게 한다.
LOGIN_STATEMENT_TIMEOUT_MS = int(os.environ.get("HB_LOGIN_TIMEOUT_MS", "3000"))

_pool = None


def init_pool():
    """앱 기동 시 1회 호출. 연결 풀 생성."""
    global _pool
    if _pool is None:
        _pool = pool.ThreadedConnectionPool(
            minconn=int(os.environ.get("HB_DB_MINCONN", "1")),
            maxconn=int(os.environ.get("HB_DB_MAXCONN", "10")),
            cursor_factory=RealDictCursor,
            client_encoding="UTF8",
            **DB_CONFIG,
        )
    return _pool


def _get():
    if _pool is None:
        init_pool()
    return _pool.getconn()


def _put(conn):
    if _pool is not None and conn is not None:
        _pool.putconn(conn)


def execute_query(sql, params=None, fetch=False, one=False):
    """
    단일 쿼리 실행.
      - fetch=True  : SELECT 결과를 list[dict] 로 반환 (one=True 면 dict 또는 None)
      - fetch=False : INSERT/UPDATE/DELETE. 영향 행 수(int) 반환. 커밋됨.
    params 는 반드시 튜플/리스트. SQL 문에는 %s 플레이스홀더만 쓴다.
    """
    conn = None
    try:
        conn = _get()
        with conn.cursor() as cur:
            cur.execute(sql, params or ())
            if fetch:
                rows = cur.fetchall()
                conn.commit()
                if one:
                    return rows[0] if rows else None
                return rows
            affected = cur.rowcount
            conn.commit()
            return affected
    except Exception:
        if conn is not None:
            conn.rollback()
        raise
    finally:
        _put(conn)


def execute_raw_login(sql):
    """
    [의도적 취약점: Blind SQLi - 훈련용]
    오직 /api/login 전용. 파라미터 바인딩 없이 app.py 가 조립한 완성 SQL 문자열을
    그대로 실행한다. 블라인드 성질 유지를 위해 예외는 app.py 에서 '실패'로만 처리한다.
    (일반 기능은 절대 이 함수를 쓰지 않는다. 전부 execute_query 의 %s 바인딩 사용.)

    피해 범위 제한(취약점 자체는 그대로 둔다):
      - 읽기 전용 트랜잭션에서 실행 → 주입으로 데이터를 바꾸거나 테이블을 지울 수 없다.
        (앱 계정 hanbit_app 이 DB 소유자라서 이 제한이 없으면 DROP 까지 가능하다.)
      - 실행 시간 상한 → 시간 지연 주입으로 연결 풀을 고갈시키지 못한다.
    """
    conn = None
    try:
        conn = _get()
        with conn.cursor() as cur:
            cur.execute("SET TRANSACTION READ ONLY")
            cur.execute("SET LOCAL statement_timeout = %s", (LOGIN_STATEMENT_TIMEOUT_MS,))
            cur.execute(sql)           # params 없음 = 문자열 결합분이 그대로 질의됨
            rows = cur.fetchall()
        conn.rollback()                # 읽기 전용이므로 커밋할 것이 없다
        return rows
    except Exception:
        if conn is not None:
            conn.rollback()
        raise
    finally:
        _put(conn)


def execute_transaction(statements):
    """
    여러 문장을 하나의 트랜잭션으로 원자적 실행.
    statements: list[ (sql, params) ]  — 모두 %s 바인딩.
    하나라도 실패하면 전체 롤백 후 예외 재발생.
    """
    conn = None
    try:
        conn = _get()
        with conn.cursor() as cur:
            for sql, params in statements:
                cur.execute(sql, params or ())
        conn.commit()
        return True
    except Exception:
        if conn is not None:
            conn.rollback()
        raise
    finally:
        _put(conn)


# ---------------------------------------------------------------------------
# 기준 데이터 (화면의 JS 상수, hb_schema.sql 의 기초 데이터와 동일)
# 열차 시간표·운임은 DB가 아니라 이 값으로 계산한다(요구사항 Q1).
# ---------------------------------------------------------------------------
SEED_STATIONS = [
    ("서울", 37.556, 126.972, 1), ("용산", 37.530, 126.965, 2), ("광명", 37.416, 126.885, 3),
    ("수원", 37.266, 127.000, 4), ("천안아산", 36.794, 127.104, 5), ("오송", 36.620, 127.327, 6),
    ("대전", 36.332, 127.434, 7), ("김천구미", 36.114, 128.181, 8), ("동대구", 35.879, 128.628, 9),
    ("신경주", 35.798, 129.139, 10), ("울산", 35.552, 129.139, 11), ("부산", 35.115, 129.042, 12),
    ("익산", 35.940, 126.946, 13), ("전주", 35.850, 127.162, 14), ("광주송정", 35.138, 126.791, 15),
    ("목포", 34.791, 126.386, 16), ("여수엑스포", 34.753, 127.749, 17), ("청량리", 37.580, 127.047, 18),
    ("강릉", 37.764, 128.900, 19), ("포항", 36.072, 129.343, 20),
]
SEED_TYPES = [
    ("HX", "HX 한빛고속", "HX", 190, 118, 2400),
    ("SB", "새빛 준고속", "새빛", 120, 84, 1800),
    ("DS", "다솜 일반열차", "다솜", 88, 58, 1200),
]
SEED_CARS = {
    "HX": [(1, "일반"), (2, "일반"), (3, "특실"), (4, "일반"), (5, "일반"), (6, "일반"), (7, "일반"), (8, "일반")],
    "SB": [(1, "일반"), (2, "특실"), (3, "일반"), (4, "일반"), (5, "일반"), (6, "일반")],
    "DS": [(1, "일반"), (2, "일반"), (3, "일반"), (4, "일반"), (5, "일반")],
}

# 이 앱이 읽고 쓰는 테이블. 기동 시 모두 있는지 확인한다.
REQUIRED_TABLES = (
    "hb_stations", "hb_train_types", "hb_train_cars",
    "hb_members", "hb_coupons", "hb_member_coupons",
    "hb_reservations", "hb_reservation_legs", "hb_reservation_seats",
    "hb_cart_items", "hb_form_submissions", "hb_page_views",
)


def check_db():
    """
    앱 시작 시 호출. 접속과 스키마를 확인만 한다(테이블 생성·시드 없음).
    스키마가 없거나 다르면 예외를 던져 기동을 멈춘다 — hb_schema.sql 을 먼저 적용해야 한다.
    """
    rows = execute_query(
        "SELECT table_name FROM information_schema.tables "
        "WHERE table_schema = current_schema() AND table_name = ANY(%s)",
        (list(REQUIRED_TABLES),), fetch=True)
    have = set(r["table_name"] for r in rows)
    missing = [t for t in REQUIRED_TABLES if t not in have]
    if missing:
        raise RuntimeError(
            "DB '%s' 에 필요한 테이블이 없습니다: %s. hb_schema.sql 적용 여부와 접속 정보를 확인하세요."
            % (DB_CONFIG["dbname"], ", ".join(missing)))
    n = execute_query("SELECT COUNT(*) c FROM hb_stations", fetch=True, one=True)["c"]
    if n != len(SEED_STATIONS):
        raise RuntimeError("hb_stations 행 수(%s)가 기준 데이터(%s)와 다릅니다." % (n, len(SEED_STATIONS)))
    return True
