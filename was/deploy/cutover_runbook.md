# 한빛철도 운영 전환 런북 (was-server)

목표: 포트 5000의 운영 서비스를 은행 앱(`rookiesbank.service`)에서 한빛 앱(`hanbit.service`)으로 바꾼다.
전제: 미리보기(5001)에서 기능·취약점 검증 완료. 한빛 앱은 `/home/was/hanbit`에 **자립 구성**(자체 venv + 실제 정적 파일)으로 준비됨.
WAF(web-waf)는 `10.0.30.10:5000`으로 전달한다. 이 호스트가 10.0.30.10이므로 **포트 5000만 유지하면 WAF는 바꿀 필요 없다.**

`(sudo)` 표시 단계는 비밀번호가 필요하다 — 직접 실행한다. 전환 중 4단계에서 운영 사이트가 수 초간 끊긴다.

---

## 0. (선택) /opt 백업·중간본 먼저 삭제
운영 서비스와 무관한 은행 잔재다.
```bash
sudo rm -rf /opt/rookiesbank_backup_1128 /opt/rookiesbank_hanbit_phase1
```

## 1. (sudo) 로그 디렉터리
```bash
sudo mkdir -p /var/log/hanbit
sudo chown was:was /var/log/hanbit
```
- Splunk 수집 경로에 `/var/log/hanbit/access.log`를 추가/변경한다(6번 담당과 협의). 안 하면 한빛 접근 로그가 Splunk에 안 들어간다.
- 참고: 앱은 이 디렉터리가 없으면 표준에러로 떨어지고 죽지는 않는다.

## 2. (sudo) 앱을 /opt/hanbit 로 복사
```bash
sudo cp -a /home/was/hanbit /opt/hanbit
sudo chown -R was:was /opt/hanbit
sudo chmod 600 /opt/hanbit/.env
# 미리보기 전용 파일은 운영에 불필요 — 지워도 됨
sudo rm -f /opt/hanbit/run_preview.py /opt/hanbit/start_preview.sh /opt/hanbit/preview.pid /opt/hanbit/preview.log
sudo rm -rf /opt/hanbit/__pycache__
```
- `/home/was/hanbit`에서 그대로 돌려도 되지만, 기존 운영본이 `/opt`에 있었으므로 위치를 맞춘다.

## 3. (sudo) 서비스 등록
```bash
sudo cp /opt/hanbit/deploy/hanbit.service /etc/systemd/system/hanbit.service
sudo systemctl daemon-reload
```

## 4. (sudo) 전환  ← 여기서 운영 사이트가 잠깐 끊긴다
```bash
sudo systemctl stop rookiesbank.service
sudo systemctl disable rookiesbank.service
sudo systemctl enable --now hanbit.service
sleep 3
systemctl --no-pager status hanbit.service | head -5
curl -s -o /dev/null -w 'hanbit 5000 GET / -> %{http_code}\n' http://127.0.0.1:5000/
curl -s -c /tmp/hj -b /tmp/hj -H 'Content-Type: application/json' \
     -d '{"id":"hanbit","pw":"hanbit1234"}' http://127.0.0.1:5000/api/login; echo
rm -f /tmp/hj
```
- GET / 가 200, login이 `"ok":true`면 성공. WAF 쪽 URL로도 화면이 뜨는지 확인한다.

## 5. (sudo) 확인 후 은행 본체 삭제
4단계가 정상일 때만.
```bash
sudo rm -rf /opt/rookiesbank
sudo rm -f /etc/systemd/system/rookiesbank.service
sudo systemctl daemon-reload
```
- `/opt/rookiesbank`를 지우면 거기 venv를 쓰던 구버전 미리보기가 있었다면 멈춘다. **현재 미리보기(5001)는 이미 자체 venv로 바꿔 두었으므로 영향 없다.**
- 옛 접근 로그 `/var/log/rookiesbank`는 Splunk 수집 설정을 한빛으로 옮긴 뒤 지운다:
  `sudo rm -rf /var/log/rookiesbank` (수집 경로가 아직 이걸 가리키면 먼저 바꿀 것)

## 6. 뒷정리
```bash
# 미리보기 중지(운영으로 올렸으면 더 필요 없음)
[ -f /home/was/hanbit/preview.pid ] && kill "$(cat /home/was/hanbit/preview.pid)" 2>/dev/null
# 접속용 임시 키 회수(원하면)
sed -i '/hanbit-claude$/d' ~/.ssh/authorized_keys
```

---

## 롤백
한빛 전환에 문제가 생기면:
```bash
sudo systemctl stop hanbit.service
sudo systemctl enable --now rookiesbank.service
```
단, **은행 DB(`vulnerable_bank`)는 이미 삭제**되어 있어 롤백해도 은행 앱은 정적 화면만 뜨고 API는 동작하지 않는다. 실질적 복구는 한빛 앱 쪽 문제를 고치는 것이다. 그래서 5단계(은행 본체 삭제)는 4단계가 확실히 정상인 걸 확인한 뒤에만 한다.

## 체크리스트
- [ ] 0: /opt 백업 삭제
- [ ] 1: /var/log/hanbit 생성 + Splunk 경로 변경
- [ ] 2: /opt/hanbit 복사
- [ ] 3: 유닛 등록
- [ ] 4: 전환 + 로그인 확인
- [ ] 5: 은행 본체 삭제
- [ ] 6: 뒷정리
