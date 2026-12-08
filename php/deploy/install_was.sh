#!/usr/bin/env bash
# =====================================================================
# install_was.sh — was-server(10.0.30.10)에 Apache + PHP 를 올리고 한빛철도 PHP 판을 배치한다.
#
#   사용:  sudo bash deploy/install_was.sh [포트]        (기본 5001 = 미리보기)
#   전제:  Debian/Ubuntu 계열(apt). 이 스크립트가 있는 php/ 폴더를 통째로 서버에 올려 둔 상태.
#   DB 는 건드리지 않는다. 접속정보는 /var/www/hanbit/.env 에 둔다(git 에 올리지 않는 파일).
#   여러 번 실행해도 된다(이미 있는 .env 와 로그는 덮어쓰지도 지우지도 않는다).
#
#   운영 전환(포트 5000)은 deploy/README.md 의 순서를 따른다.
# =====================================================================
set -euo pipefail

PORT="${1:-5001}"
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"    # php/ 폴더
DST=/var/www/hanbit
LOGDIR=/var/log/hanbit

if [ "$(id -u)" -ne 0 ]; then echo "sudo 로 실행하세요."; exit 1; fi
if ! command -v apt-get >/dev/null; then echo "apt 가 없는 배포판입니다. 패키지를 직접 설치하세요."; exit 1; fi
# 그 포트를 Apache 가 아닌 다른 프로그램(예: Flask 판)이 쓰고 있으면 Apache 가 뜨지 못한다. 미리 멈춘다.
if ss -ltnpH "sport = :$PORT" 2>/dev/null | grep -v apache2 | grep -q .; then
    echo "포트 $PORT 를 다른 프로그램이 쓰고 있습니다:"; ss -ltnpH "sport = :$PORT"
    echo "먼저 내린 뒤 다시 실행하세요. (Flask 판: sudo systemctl disable --now hanbit.service)"; exit 1
fi

echo "== 1. 패키지 설치 (Apache, PHP, MariaDB 접속 확장)"
apt-get update -y
DEBIAN_FRONTEND=noninteractive apt-get install -y apache2 libapache2-mod-php php-mysql php-mbstring php-curl rsync

echo "== 2. Apache 모듈"
a2enmod rewrite >/dev/null
# mod_php 는 prefork 에서만 돈다(패키지가 보통 알아서 바꾸지만 확인차).
a2dismod -q mpm_event 2>/dev/null || true
a2enmod -q mpm_prefork >/dev/null
PHPMOD="$(ls /etc/apache2/mods-available | sed -n 's/^\(php[0-9.]*\)\.load$/\1/p' | tail -1)"
a2enmod -q "$PHPMOD" >/dev/null

echo "== 3. 소스 배치 → $DST"
mkdir -p "$DST"
rsync -a --delete \
    --exclude '.env' --exclude 'logs/' --exclude 'uploads/' --exclude 'deploy/' --exclude '.git*' --exclude '*.md' \
    "$SRC"/ "$DST"/
# .env 는 서버에만 있는 파일이다. 위 rsync 의 --exclude '.env' 가 --delete 로부터도 지켜 준다.
if [ ! -f "$DST/.env" ]; then
    cp "$SRC/.env.sample" "$DST/.env"
    echo "   .env 를 샘플로 만들었습니다. HB_DB_PASSWORD 등을 채워야 로그인·예매가 됩니다."
fi
# 소유자는 배포 계정(was), 웹 서버(www-data)는 그룹으로 읽기만 한다.
#   → 소스 갱신은 was 계정이 sudo 없이 할 수 있고, 웹 서버는 소스를 고칠 수 없다.
chown -R was:www-data "$DST"
chmod -R u=rwX,g=rX,o= "$DST"          # .env 는 was 와 웹 서버만 읽는다.
# 첨부 파일 폴더: 웹 서버(www-data)가 써야 하므로 위 읽기전용 규칙 다음에 따로 만든다.
#   (고객의 소리 첨부 — 의도적 웹셸 업로드 취약점. 올린 파일이 여기 그대로 저장·실행된다.)
mkdir -p "$DST/uploads"
chown www-data:www-data "$DST/uploads"
chmod 775 "$DST/uploads"

echo "== 4. 로그 폴더 → $LOGDIR"
mkdir -p "$LOGDIR"
touch "$LOGDIR/access.log"
touch "$LOGDIR/apache_error.log"
chown www-data:adm "$LOGDIR" "$LOGDIR/access.log"
chmod 755 "$LOGDIR"; chmod 644 "$LOGDIR/access.log" "$LOGDIR/apache_error.log"

echo "== 5. 가상호스트 (포트 $PORT)"
sed "s/__PORT__/$PORT/g" "$SRC/deploy/hanbit-php.conf" > /etc/apache2/sites-available/hanbit-php.conf
a2ensite -q hanbit-php >/dev/null
# 기본 사이트(80)는 쓰지 않는다. 80 을 다른 서비스가 쓰고 있으면 Apache 가 뜨지 못하므로 Listen 80 도 끈다.
a2dissite -q 000-default 2>/dev/null || true
sed -i 's/^\(\s*Listen 80\s*\)$/#\1/' /etc/apache2/ports.conf

echo "== 6. 문법 검사"
find "$DST" -name '*.php' -print0 | xargs -0 -n1 php -l | grep -v '^No syntax errors' || true
apache2ctl configtest

echo "== 7. 재시작"
systemctl enable apache2 >/dev/null 2>&1 || true
systemctl restart apache2

echo "== 8. 확인"
sleep 1
for p in / /ticket/book /member/login /customer/notice/1 /no-such-page /admin/; do
    printf '   GET %-22s -> %s\n' "$p" "$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT$p")"
done
printf '   GET %-22s -> %s\n' "/api/member/me" "$(curl -s "http://127.0.0.1:$PORT/api/member/me" | head -c 120)"
echo
echo "기대값: 화면 주소 200, /no-such-page 404, /admin/ 302(로그인으로 이동),"
echo "        /api/member/me 는 DB 연결 전이면 SERVER_ERROR, 연결 후면 LOGIN_REQUIRED."
echo "접근 로그: tail -n 3 $LOGDIR/access.log"
echo "기능 점검: php $SRC/deploy/flow_check.php http://127.0.0.1:$PORT   (DB 에 점검용 예약·접수가 남는다)"
