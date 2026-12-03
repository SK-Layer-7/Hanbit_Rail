# was-server(10.0.30.10)에 PHP 판 올리기

대상: Ubuntu 24.04, 현재 Flask 한빛(`hanbit.service`)이 포트 5000에서 운영 중.
web-waf는 `10.0.30.10:5000`으로 넘기므로 **포트 5000만 유지하면 WAF는 손대지 않는다.**
`sudo`는 비밀번호가 필요해서 아래 명령은 직접 실행한다.

## 1. 미리보기 (운영에 영향 없음, 포트 5001)

```bash
cd ~/hanbit_php
sudo bash deploy/install_was.sh 5001
```

Apache·PHP 설치, `/var/www/hanbit` 배치, `/var/log/hanbit` 권한, 가상호스트까지 한 번에 한다.
끝에 나오는 확인표에서 화면 주소가 200, `/no-such-page`가 404면 PHP 쪽은 정상이다.

## 2. DB 연결 (팀원이 DB를 붙인 뒤)

```bash
sudo nano /var/www/hanbit/config.php     # HB_DB_HOST / HB_DB_NAME / HB_DB_USER / HB_DB_PASSWORD
curl -s http://127.0.0.1:5001/api/member/me      # LOGIN_REQUIRED 가 나오면 DB 연결 성공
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
- **소스 갱신**: PC에서 `php/`를 다시 `~/hanbit_php`로 올린 뒤 같은 스크립트를 다시 실행하면 된다(`config.php`와 로그는 유지).
