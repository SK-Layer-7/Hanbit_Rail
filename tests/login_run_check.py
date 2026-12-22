"""Validate one controlled login run. Never print raw fields or any credentials.

The controller gives the same short-lived random key to both readers over stdin.
Reader output is for a transient join inside a trusted environment only.
"""
from collections import Counter, defaultdict
import hashlib
import hmac
import ipaddress
import json
import re

LOGIN = {'/api/auth/login', '/api/login'}
OUTCOMES = {'success': 200, 'fail': 401, 'invalid': 400, 'error': 401}


def digest(key, tag, text):
    return hmac.new(key, (tag + ':' + text).encode(), hashlib.sha256).hexdigest()


def extract(rows, source, run, key):
    """Select only a test run's tagged POSTs. All other fields remain on the host."""
    if source not in ('web', 'app') or not re.fullmatch('[A-Za-z0-9_-]{4,60}', run) or len(key) < 32:
        raise ValueError('Invalid run settings')
    prefix = 'HanbitQA/' + run + '-'
    for raw in rows:
        if prefix.encode() not in raw:
            continue
        try:
            a = json.loads(raw)
            if source == 'web':
                req = a['request']
                ua = next((v for k, v in req['headers'].items() if k.lower() == 'user-agent'), '')
                method, path, _ = req['request_line'].split(' ', 2)
                rid = a['transaction']['transaction_id']
                ip = a['transaction']['remote_address']
                status = a['response']['status']
                label = None
            else:
                ua, method, path = a['ua'], a['method'], a['path']
                rid = a['request_id'] if a.get('request_id_source') == 'web' else None
                ip, status = a['ip'], a['status']
                label = a.get('login')
            if method != 'POST' or path.split('?')[0].rstrip('/') not in LOGIN or not ua.startswith(prefix):
                continue
            if not isinstance(rid, str) or not re.fullmatch(r'[A-Za-z0-9@._~-]{1,124}', rid):
                raise ValueError()
            if source == 'app' and label not in OUTCOMES:
                raise ValueError()
            if str(status) not in ('200', '400', '401'):
                raise ValueError()
            yield (digest(key, 'tx', rid), digest(key, 'ip', str(ipaddress.ip_address(ip))),
                   digest(key, 'case', ua), int(status), label)
        except (ValueError, KeyError, TypeError, AttributeError, RecursionError):
            yield None


def assess(web, app, expected):
    """Count matched outcomes. Only success and fail are eligible as authentication labels."""
    groups = defaultdict(lambda: [[], []])
    counts = Counter()
    for side, rows in enumerate((web, app)):
        for row in rows:
            if row is None:
                counts['invalid_row'] += 1
            else:
                groups[row[0]][side].append(tuple(row[1:]))
    for left, right in groups.values():
        if len(left) != 1 or len(right) != 1:
            counts['ambiguous_or_unpaired'] += 1
            continue
        ip, case, status, outcome = right[0]
        if left[0][:3] != (ip, case, status) or OUTCOMES.get(outcome) != status:
            counts['conflict'] += 1
            continue
        counts[outcome] += 1
    counts['matched'] = sum(counts[k] for k in OUTCOMES)
    counts['eligible_login_labels'] = counts['success'] + counts['fail']
    return {
        'join_ok': expected > 0 and counts['matched'] == expected
                   and not any(counts[k] for k in ('invalid_row', 'ambiguous_or_unpaired', 'conflict')),
        'counts': dict(counts),
    }
