# waf/ — WAF (Apache + ModSecurity)

## WEB과 WAS의 요청 ID 연결

1. WEB에서 `unique_id`, `headers` 모듈을 활성화하고 `hanbit-request-id.conf`를
   `/etc/apache2/hanbit-request-id.conf`에 설치합니다. 한빛철도 WAS로 전달하는 각
   `<VirtualHost>` 안에 `Include /etc/apache2/hanbit-request-id.conf`를 추가합니다.
2. `sudo apache2ctl configtest` 성공 후 `sudo systemctl reload apache2`로 적용합니다.
   WEB은 외부에서 받은 `X-Request-ID`를 제거하고 Apache의 `UNIQUE_ID`를 전달합니다.
3. WEB 설정을 적용한 뒤 WAS의 한빛철도 가상 호스트에
   `SetEnv HB_REQUEST_ID_PROXY_IP 10.0.10.10`을 적용합니다. WAS에서도 설정을 검사하고
   Apache를 다시 로드합니다. 이 주소는 WAS가 직접 연결을 받는 WEB의 IP입니다.
4. WAS에서 `was/.htaccess`와 `was/lib/accesslog.php`를 함께 배포합니다.
   `mod_rewrite`가 실제 연결 주소를 `HB_CONN_PEER`에 기록합니다.
   `mod_remoteip`를 사용할 때는 신뢰 프록시를 WEB 한 대로 지정하고
   WEB에서 외부의 X-Forwarded-For를 제거한 뒤 클라이언트 주소를 추가합니다.
   연결 주소가 없거나 다르면 WAS는 전달받은 요청 ID를 사용하지 않습니다.
5. WEB을 통해 요청을 보내고 ModSecurity 감사 로그의 트랜잭션 ID와 WAS
   `/var/log/hanbit/access.log`의 `request_id`가 일치하는지 확인합니다.
   `request_id_source=web`인 경우에만 WEB과 연결합니다. 신뢰할 수 있는 ID가 없으면
   WAS가 `was:`로 시작하는 ID를 만들고 `request_id_source=was`로 기록합니다.

## 감사 로그 복사본 검증

같은 장비에서 회전이 끝난 감사 로그와 오류 로그 한 쌍을 넣어 크기를 비교합니다.
아래 명령은 통계만 출력하고 파일을 만들지 않습니다.

```sh
python3 -B waf/compact_audit.py /var/log/apache2/modsec_audit.log.1 /var/log/apache2/hanbit_error.log.1
```

세 곳의 요청 ID와 룰별 횟수가 일치할 때만 복사본에서 두 설명 배열을
룰 ID 배열과 빈 오류 배열로 바꿉니다. 검증 실패나 올바르지 않은 UTF-8은
원래 바이트를 보존합니다. 오류 로그와 원본 감사 로그를 모두 별도 보관해야 합니다.
선택 인수 `--output`에는 보호된 디렉터리의 새 `.jsonl` 파일만 지정합니다.
복사본에도 민감한 원문이 있어 학습용으로 직접 쓰지 마세요.
기존 전달 경로와 함께 색인하면 이중 수집됩니다.

## 추가 설정 자료

담아야 할 것(예시):
- Apache vhost / 리버스 프록시 설정 (was-server로 전달)
- ModSecurity 설정 (`modsecurity.conf`, `crs-setup.conf`)
- OWASP CRS 3.3.5 버전 정보 / 수정분
- 팀 커스텀 룰 `RAIL*.conf` (현재 detect-only)

추출 예시:
```bash
# web-waf에서
sudo tar czf /tmp/waf-conf.tgz /etc/apache2/sites-available \
  /etc/modsecurity /usr/share/modsecurity-crs
```
> 실제 비밀값(인증서 키 등)은 제외하고 올려 주세요.
