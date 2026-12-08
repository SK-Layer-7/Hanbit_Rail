# was-server(10.0.30.10)에 PHP 판 올리기

대상: Ubuntu 24.04. **2026-12-03에 전환을 마쳐 지금은 PHP 판이 포트 5000에서 운영 중**이고
Flask 판(`hanbit.service`, `/opt/hanbit`)은 서버에서 지웠다. 아래 1~3번은 처음 올릴 때의 순서이고,
지금은 "소스 갱신"(맨 아래)만 하면 된다.
web-waf는 `10.0.30.10:5000`으로 넘기므로 **포트 5000만 유지하면 WAF는 손대지 않는다.**
`sudo`는 비밀번호가 필요해서 아래 명령은 직접 실행한다.

## 1. 미리보기 (운영에 영향 없음, 포트 5001)

```bash
cd ~/hanbit_new          # php/ 폴더를 올려 둔 곳
sudo bash deploy/install_was.sh 5001
```

Apache·PHP 설치, `/var/www/hanbit` 배치, `/var/log/hanbit` 권한, 가상호스트까지 한 번에 한다.
끝에 나오는 확인표에서 화면 주소가 200, `/no-such-page`가 404면 PHP 쪽은 정상이다.

## 2. DB 연결 (팀원이 DB를 붙인 뒤)

```bash
nano /var/www/hanbit/.env     # HB_DB_HOST / HB_DB_NAME / HB_DB_USER / HB_DB_PASSWORD (sudo 없이 연다)
cd /var/www/hanbit && php -r 'require "db.php"; var_dump(check_db());'     # bool(true) 면 DB 연결 성공
```

DB가 다른 서버에 있으면 그 서버 방화벽에서 `10.0.30.10 → 3306`이 열려 있어야 한다.

## 3. 운영 전환 (포트 5000, 수 초 끊김)

```bash
sudo systemctl disable --now hanbit.service      # Flask 판 내림
sudo bash deploy/install_was.sh 5000             # 같은 스크립트를 포트만 바꿔 다시 실행
```

되돌리기: `sudo systemctl stop apache2 && sudo systemctl enable --now hanbit.service`

## 전환할 때 같이 확인할 것

- **Splunk**: `/var/log/hanbit/access.log`의 소유자가 `was` → `www-data`로 바뀐다(읽기는 모두 가능). 필드에 `page`, `target`, `legacy`가 추가됐다.
- **세션 쿠키 이름**: Flask의 `session` → PHP의 `PHPSESSID`. 전환 순간 로그인은 풀린다.
- **소스 갱신**: `php/`를 다시 서버에 올린 뒤 `sudo bash deploy/install_was.sh 5000`을 다시 실행하면 된다(`.env`와 로그는 유지).
- **DB 구조 변경**(지금까지: `002_admin.sql`, `003_content_created_at.sql`): `db/migrations/`의 파일은 db-server에서 root로 한 번씩 적용한다(앱 계정은 테이블 변경 권한이 없다). 소스보다 먼저 적용한다.
- **배포 후 기능 점검**: `php deploy/flow_check.php` — 로그인·조회·예매·반환·비회원 조회를 한 번에 돌린다. DB에 점검용 예약 3건과 접수 1건이 남으니 필요할 때만 실행한다.
- **로그인은 DB 연결 확인에 쓰지 않는다**: DB가 끊겨도 "아이디 또는 비밀번호를 확인해 주세요"로 나온다(로그인 질의가 오류를 숨김). 연결 여부는 위 `check_db()`로 본다.
