# S4 좌석 선점 상관검색 초안

상태: **로컬 초안, Splunk 실행·경보 등록 전**. 팀원 1의 발표 방향에 맞춰 같은 계정의 반복 선점을 묶는다. 임계값은 시험 자료로 조정한다.

## 데이터 근거

WAS `/var/log/hanbit/access.log`는 `index=app`, `sourcetype=hanbit:access`로 수집될 예정이다. 결제창 진입 시 `/api/ticket/checkout`가 성공하면 HTTP 201이며 접근 로그에 `member`, `rid`, `checkout=created`, `body.legs`의 열차와 좌석, `request_id`가 남는다. 한 요청에 좌석이 여러 개여도 예약번호 `rid`는 한 건으로 센다. 로그의 201은 **생성 당시**의 상태이며, 현재도 선점 중인지는 DB의 `checkout_pending`과 `deadline_at`으로 확인해야 한다.

## 검색식 후보

Splunk에서 필드 추출과 시간대를 확인한 뒤 실행한다. 아래 3건/10분은 발표용 시작값이다. 검색식의 결과를 곧바로 악성 판정이나 플랫폼 티켓으로 쓰지 않는다.

```spl
index=app sourcetype="hanbit:access" path="/api/ticket/checkout" status=201 checkout=created member=*
| spath input=_raw output=leg_items path=body.legs{}
| mvexpand leg_items
| spath input=leg_items output=train path=train
| spath input=leg_items output=seat_items path=seats{}
| mvexpand seat_items
| spath input=seat_items output=car path=car
| spath input=seat_items output=seat path=seat
| eval seat_key=train."|".car."|".seat
| where isnotnull(rid) AND isnotnull(seat_key)
| sort 0 _time
| streamstats time_window=10m dc(rid) AS hold_count dc(seat_key) AS distinct_seats BY member
| where hold_count>=3 AND distinct_seats>=3
| table _time member hold_count distinct_seats rid seat_key request_id ip
```

`spath`로 중첩 배열을 펼치고 `streamstats`로 시간 범위 안의 서로 다른 예약번호·좌석을 센다. 한 요청에서 여러 좌석을 잡았을 때도 `hold_count`가 과장되지 않도록 `rid`의 고유 개수를 쓴다. 검색 시간 범위와 KST 표시를 기록한다. 정기 경보로 전환한다면 계정 단위 재발송 억제와 중복 실행 경계를 따로 검증한다.

## 발표 전 검증

1. 정상 빠른 예매, 가족 예매, 좌석 변경, 시험 계정 반복 선점의 **동일한 자료**에 후보 검색을 실행한다. 2건/10분과 3건/10분 등 임계값별 정탐·오탐 수를 표로 비교하고 최종값을 고른다.
2. 별도 정상 이용자의 같은 좌석 결제창 진입 실패는 `status=409 err=SEAT_TAKEN` 접근 로그와 브라우저/API 응답을 `request_id`·시각·좌석으로 대조한다.
3. 후보가 잡은 `rid`가 실제로 5분 선점 중인지 DB에서 확인한다. 해제·결제·만료를 확인하지 않으면 ‘반복 선점 요청’까지만 말한다.
4. 검색 결과, 수동 판정, 플랫폼 경보, 새 티켓은 각각 다른 산출물로 기록한다. 실제 연결 전에는 티켓 생성 성공으로 발표하지 않는다.

참고: [Splunk `spath`](https://help.splunk.com/en/splunk-enterprise/spl-search-reference/10.0/search-commands/spath), [Splunk `streamstats`](https://help.splunk.com/en/splunk-enterprise/search/spl-search-reference/9.3/search-commands/streamstats).
