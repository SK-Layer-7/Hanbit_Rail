# was-server(10.0.30.10)에 PHP 판 올리기

## 운영 WAS 갱신

PC에서 GitHub의 최신 `origin/main`을 받아 `was/`의 애플리케이션과 가상 호스트 설정을 묶는다. 전송에는 로컬 배포 도구를 사용한다. Python 3.9 이상, Git, OpenSSH와 배스천 경유 SSH 설정이 필요하다. 아래 예시는 저장소 루트에서 실행한다.

```powershell
py was/deploy/prepare_release.py --config "$HOME/.ssh/hanbit_config" hanbit-was
```

대상은 `was@was-server`다. 전송 후 파일 무결성, PHP 문법, 운영 DB 연결 및 HTTP 응답을 검사하고 변경 목록과 실행할 명령을 출력한다. 같은 커밋의 릴리스가 이미 있으면 내용이 일치할 때만 재사용한다.

WAS에서 아래 예시의 커밋 앞 8자리를 출력된 값으로 바꿔 사용한다. 배포와 복원에는 sudo가 필요하다.

```bash
release=~/.config/hanbit/releases/05923cd8
bash "$release/deploy.sh" check     # 변경 목록과 상태만 확인
bash "$release/deploy.sh"           # 앱 배포
```

- Apache 설정까지 갱신하려면 [WEB 요청 ID 전달 설정](../../waf/README.md)을 먼저 확인한 후 `bash "$release/deploy.sh" --apache`를 실행한다. 이 옵션은 가상 호스트 파일 전체를 교체한다.
- 배포 직전 소스와 가상 호스트는 `~/.config/hanbit/backup.*`에 보관한다. 적용 중 오류나 적용 후 검사 실패 시 직전 백업으로 자동 복구를 시도한다.
- 수동 복원은 현재 배포한 릴리스에서 `bash "$release/deploy.sh" rollback`으로 실행한다. 한 번에 직전 작업 한 건을 되돌린다. `~/.config/hanbit/current`에 현재 커밋과 백업 이름을 기록한다.
- 서버의 `.env`, `uploads/`, `logs/`는 동기화와 복원에서 제외한다. DB 변경은 [변경 SQL](../../db/migrations/)을 검토하고 DB 서버에서 별도로 진행한다.

## 최초 설치 참고

### 1. 신규 서버 설치 (포트 5001, 기존 운영 경로에 실행 금지)

```bash
cd ~/hanbit_new          # was/ 폴더를 올려 둔 곳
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
sudo bash deploy/install_was.sh 5000             # 같은 스크립트를 포트만 바꿔 다시 실행
```


## 전환할 때 같이 확인할 것

- **Splunk**: `/var/log/hanbit/access.log`의 소유자가 `was` → `www-data`로 바뀐다(읽기는 모두 가능). 필드에 `page`, `target`, `legacy`가 추가됐다.
- **세션 쿠키 이름**: Flask의 `session` → PHP의 `PHPSESSID`. 전환 순간 로그인은 풀린다.
- **배포 후 기능 점검**: `php deploy/flow_check.php` — 로그인·조회·예매·반환·비회원 조회를 한 번에 돌린다. DB에 점검용 예약 3건과 접수 1건이 남으니 필요할 때만 실행한다.
- **로그인은 DB 연결 확인에 쓰지 않는다**: DB가 끊겨도 "아이디 또는 비밀번호를 확인해 주세요"로 나온다(로그인 질의가 오류를 숨김). 연결 여부는 위 `check_db()`로 본다.
