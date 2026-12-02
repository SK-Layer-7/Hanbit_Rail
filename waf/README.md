# waf/ — WAF (Apache + ModSecurity)

web-waf(`10.0.10.10`)의 WAF 설정을 담는 자리입니다. **담당자가 채워 주세요.**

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
