# was-server(10.0.30.10)에 PHP 판 올리기

## 운영 WAS 갱신

PC에서 배포할 커밋의 `was/` 애플리케이션과 가상 호스트 설정을 묶는다. 전송과 배포에는 현재 작업 폴더의 `prepare_release.py`와 `deploy.sh`를 사용한다. Python 3.9 이상, Git, OpenSSH와 배스천 경유 SSH 설정이 필요하다. 아래 예시는 저장소 루트에서 실행한다.

### 1. 대상 확인 (PC)

| 선택 | 패키지에 담는 소스 |
| --- | --- |
| 옵션 생략 | 최신 `origin/main` |
| `--branch dev` | 원격 `dev` 브랜치의 최신 커밋. `feature/이름`처럼 `origin/`을 빼고 쓴다. |
| `--commit 5951a9f3` | 현재 원격 브랜치 이력에 포함된 특정 커밋. 고유한 7~40자리 16진수 ID를 쓴다. |

두 옵션은 함께 쓸 수 없다. 브랜치를 바꾸지 않고 실행할 수 있으며 로컬에서만 수정한 앱 파일은 포함되지 않는다. 대상을 찾을 수 없거나 ID가 모호하면 전송 전에 중단한다.

`--dry-run`은 Git에서 대상을 가져와 메모리에 패키지를 만들고 전체 커밋 ID와 크기를 출력한다. WAS에는 접속하지 않는다.

```powershell
py was/deploy/prepare_release.py --branch dev --dry-run
```

### 2. 릴리스 전송 (PC)

아래 명령 중 하나를 실행한다. 검토한 이후에도 브랜치가 갱신될 수 있으므로 같은 버전을 배포하려면 앞에서 확인한 커밋 ID를 지정한다.

```powershell
$config = "$HOME/.ssh/hanbit_config"
py was/deploy/prepare_release.py --config $config hanbit-was
py was/deploy/prepare_release.py --config $config --branch dev hanbit-was
py was/deploy/prepare_release.py --config $config --commit 5951a9f3 hanbit-was
```

대상은 `was@was-server`다. 전송 후 파일 무결성, PHP 문법, 운영 DB 연결 및 HTTP 응답을 검사하고 변경 목록과 실행할 명령을 출력한다. 같은 커밋의 릴리스가 이미 있으면 내용이 일치할 때만 재사용한다.

### 3. 운영 반영 (WAS)

전송 단계에서는 운영 소스가 바뀌지 않는다. WAS에서 출력된 배포 명령을 실행한다. 릴리스 경로는 항상 전체 커밋 ID의 앞 8자리를 사용한다. 배포와 복원에는 sudo가 필요하다.

```bash
release=~/.config/hanbit/releases/5951a9f3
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

### 2. DB 연결 (팀원이 DB를 붙인 뒤)

```bash
nano /var/www/hanbit/.env     # HB_DB_HOST / HB_DB_NAME / HB_DB_USER / HB_DB_PASSWORD (sudo 없이 연다)
cd /var/www/hanbit && php -r 'require "db.php"; var_dump(check_db());'     # bool(true) 면 DB 연결 성공
```

DB가 다른 서버에 있으면 그 서버 방화벽에서 `10.0.30.10 → 3306`이 열려 있어야 한다.

### 3. 운영 전환 (포트 5000, 수 초 끊김)

```bash
sudo bash deploy/install_was.sh 5000             # 같은 스크립트를 포트만 바꿔 다시 실행
```


## 전환할 때 같이 확인할 것

- **Splunk**: `/var/log/hanbit/access.log`의 소유자가 `was` → `www-data`로 바뀐다(읽기는 모두 가능). 필드에 `page`, `target`, `legacy`가 추가됐다.
- **세션 쿠키 이름**: Flask의 `session` → PHP의 `PHPSESSID`. 전환 순간 로그인은 풀린다.
- **배포 후 기능 점검**: `php deploy/flow_check.php` — 로그인·조회·예매·반환·비회원 조회를 한 번에 돌린다. DB에 점검용 예약 3건과 접수 1건이 남으니 필요할 때만 실행한다.
- **로그인은 DB 연결 확인에 쓰지 않는다**: DB가 끊겨도 "아이디 또는 비밀번호를 확인해 주세요"로 나온다(로그인 질의가 오류를 숨김). 연결 여부는 위 `check_db()`로 본다.
