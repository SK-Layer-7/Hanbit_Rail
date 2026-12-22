"""Read-only validation for a single sensor's JSON conn.log. Output has no addresses."""
import collections
import datetime as dt
import gzip
import ipaddress
import json
import math
import os
from pathlib import Path

KST = dt.timezone(dt.timedelta(hours=9))
LOCAL = tuple(map(ipaddress.ip_network, (
    '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10',
)))
LAB = ipaddress.ip_network('203.0.113.0/24')


def zone(ip):
    addr = ipaddress.ip_address(ip)
    if any(addr in net for net in LOCAL):
        return 'local'
    if addr in LAB:
        return 'exercise'
    if addr.is_global and not addr.is_multicast:
        return 'public'
    return 'other'


def outbound(row):
    """Return peer class, connection role, and IP bytes sent by the local endpoint."""
    a, b = zone(row['id.orig_h']), zone(row['id.resp_h'])
    if a == 'local' and b in ('public', 'exercise'):
        return b, 'originator', row['orig_ip_bytes']
    if b == 'local' and a in ('public', 'exercise'):
        return a, 'responder', row['resp_ip_bytes']
    return None


def timestamp(value):
    if isinstance(value, str) and 'T' in value:
        parsed = dt.datetime.fromisoformat(value.replace('Z', '+00:00'))
        if parsed.tzinfo is None:
            raise ValueError()
        return parsed.timestamp()
    return float(value)


def summarize(lines, start, end):
    stats = collections.Counter()
    seen = set()
    for raw in lines:
        try:
            row = json.loads(raw)
            t = timestamp(row['ts'])
            if not start <= t < end:
                continue
            stats['rows'] += 1
            stats['bytes'] += len(raw)
            if not row.get('uid'):
                stats['missing_uid'] += 1
                continue
            if any(type(row.get(k)) is not int or row[k] < 0 for k in ('orig_ip_bytes', 'resp_ip_bytes')):
                stats['missing_counter'] += 1
                continue
            tx = outbound(row)
            key = (row['uid'], t)
            if key in seen:
                stats['repeated_uid_start'] += 1
                continue
            seen.add(key)
            stats['valid'] += 1
            if row.get('missed_bytes', 0):
                stats['with_gap'] += 1
            if row.get('duration') is None:
                stats['missing_duration'] += 1
            else:
                duration = float(row['duration'])
                if math.isfinite(duration) and duration >= 300:
                    stats['duration_ge_300s'] += 1
                    if tx:
                        stats['egress_ge_300s'] += 1
            if tx:
                peer, role, sent = tx
                stats[peer + '_' + role] += 1
                stats[peer + '_' + role + '_bytes'] += sent
                if row.get('missed_bytes', 0):
                    stats['egress_with_gap'] += 1
        except (TypeError, ValueError, OverflowError, KeyError, AttributeError):
            stats['malformed'] += 1
    return dict(stats)


def read_files(paths):
    for p in paths:
        with (gzip.open if p.name.endswith('.gz') else open)(p, 'rb') as f:
            yield from f


def check(day):
    root = Path('/nsm/zeek/logs')
    t = dt.datetime.strptime(day, '%Y-%m-%d').replace(tzinfo=KST)
    # Rotation is UTC on this sensor. Include the following date for late closes.
    paths = set()
    for offset in (-1, 0, 1):
        d = root / (t + dt.timedelta(days=offset)).date().isoformat()
        paths.update(p.resolve() for p in d.glob('conn.*.log*') if p.name.endswith(('.log','.log.gz')))
    current = root / 'current/conn.log'
    if current.is_file():
        paths.add(current.resolve())
    out = summarize(read_files(sorted(paths)), t.timestamp(), t.timestamp() + 86400)
    return {'day':day, 'input_files':len(paths), **out}


if __name__ == '__main__':
    os.nice(10)
    import sys
    print(json.dumps(check(sys.argv[1]), sort_keys=True))
