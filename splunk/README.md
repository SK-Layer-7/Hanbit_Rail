# splunk/ — Splunk 수집/파싱 설정

Splunk(`10.0.200.201`) 설정을 담는 자리입니다. **담당자가 채워 주세요.**

담아야 할 것(예시):
- `inputs.conf` (각 소스 모니터 경로)
- `props.conf` / `transforms.conf` (sourcetype·필드 추출·타임존)
- 인덱스 정의: `app`(hanbit:access), `db`(postgresql), `ids`(suricata/snort),
  `network`(pfsense:filterlog), `web`(access_combined, modsec)
- 대시보드/서치 (내보내기)

> 타임존 주의: WAF/SO는 UTC, WAS/DB는 KST(+9h).
