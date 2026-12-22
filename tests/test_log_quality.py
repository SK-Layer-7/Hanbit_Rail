import io
import json
from pathlib import Path
import tempfile
import unittest

from ids.check_zeek import outbound, summarize
from waf.compact_audit import batch, run
from login_run_check import assess, extract


def audit(ids):
    items = ['rule details ' + '[id "' + sid + '"]' for sid in ids]
    return (json.dumps({
        'transaction': {'transaction_id': 'sample'},
        'request': {'body': ['요청 원문']},
        'response': {'status': 401},
        'audit_data': {'messages': items, 'error_messages': items, 'other': 7}
    }, ensure_ascii=False) + '\n').encode()


def errors(ids):
    return [f'[id "{sid}"] [unique_id "sample"]\n'.encode() for sid in ids]


class TestWaf(unittest.TestCase):
    def test_summaries_only(self):
        raw = audit(['1', '2', '2'])
        dest = io.BytesIO()
        counts = batch([raw, raw], errors(['2', '1', '2']), dest)
        one, two = dest.getvalue().splitlines(keepends=True)
        self.assertEqual(counts['compact'], 1)
        original = json.loads(raw)
        original['audit_data'] = {'error_messages': [], 'rule_ids': ['2', '1', '2'], 'other': 7}
        self.assertEqual(json.loads(one), original)
        self.assertEqual(two, raw)

    def test_unmatched_or_malformed_unchanged(self):
        for raw in (audit(['2', '2']), audit(['2']).replace(b'401', b'400,"status":401'),
                    audit(['2']).replace(b'401', b'"\xff"'), b'not JSON'):
            out = io.BytesIO()
            batch([raw], errors(['2']), out)
            self.assertEqual(out.getvalue(), raw)

    def test_output_is_optional_and_never_overwrites(self):
        with tempfile.TemporaryDirectory() as tmp:
            src, err, out = [Path(tmp) / x for x in ('src', 'err', 'copy.jsonl')]
            src.write_bytes(audit(['2']))
            err.write_bytes(errors(['2'])[0])
            self.assertEqual(run(src, err)['compact'], 1)
            self.assertFalse(out.exists())
            run(src, err, out)
            self.assertRaises(FileExistsError, run, src, err, out)
            self.assertEqual(src.read_bytes(), audit(['2']))


class TestZeek(unittest.TestCase):
    row = {'ts': 10, 'uid': 'one', 'id.orig_h': '203.0.113.44', 'id.resp_h': '10.0.10.10',
           'orig_ip_bytes': 100, 'resp_ip_bytes': 4000, 'duration': 301, 'missed_bytes': 3}

    def test_roles(self):
        self.assertEqual(outbound(self.row), ('exercise', 'responder', 4000))
        self.assertEqual(outbound({**self.row, 'id.orig_h': '10.1.2.3', 'id.resp_h': '8.8.8.8'}),
                         ('public', 'originator', 100))
        self.assertIsNone(outbound({**self.row, 'id.orig_h': '100.90.0.2'}))

    def test_counts_gaps_and_replay(self):
        records = [self.row, self.row, dict(self.row, ts=20), dict(self.row, resp_ip_bytes=None)]
        result = summarize([json.dumps(x).encode() for x in records], 10, 20)
        for field in ('valid', 'with_gap', 'egress_ge_300s', 'missing_counter', 'repeated_uid_start'):
            self.assertEqual(result[field], 1)
        self.assertEqual(result['exercise_responder_bytes'], 4000)


class TestLoginRun(unittest.TestCase):
    def test_sensitive_data_never_leaves_the_reader(self):
        app = {
            'request_id': 'test_id', 'request_id_source': 'web', 'ip': '192.0.2.4',
            'login': 'fail', 'status': 401, 'path': '/api/auth/login', 'method': 'POST',
            'ua': 'HanbitQA/sample-01', 'body': {'pw': 'dummy-password'}
        }
        web = {
            'request': {'request_line': 'POST /api/auth/login HTTP/1.1',
                        'body': app['body'], 'headers': {'User-Agent': app['ua'], 'Cookie': 'session'}},
            'transaction': {'transaction_id': app['request_id'], 'remote_address': app['ip']},
            'response': {'status': 401},
        }

        def read(row, source):
            result = list(extract([json.dumps(row).encode()], source, 'sample', bytes(32)))
            payload = json.dumps(result)
            for text in ('dummy-password', 'session', 'test_id', app['ip'], app['ua']):
                self.assertNotIn(text, payload)
            return json.loads(payload)

        w, a = read(web, 'web'), read(app, 'app')
        result = assess(w, a, 1)
        self.assertTrue(result['join_ok'])
        self.assertEqual(result['counts']['eligible_login_labels'], 1)
        self.assertFalse(assess(w * 2, a, 1)['join_ok'])
        self.assertFalse(assess(w, [], 1)['join_ok'])
        for patch in ({'request_id_source': 'was'}, {'status': 200}, {'ip': '192.0.2.5'}):
            self.assertFalse(assess(w, read({**app, **patch}, 'app'), 1)['join_ok'])
        errored = assess(w, read({**app, 'login': 'error'}, 'app'), 1)
        self.assertTrue(errored['join_ok'])
        self.assertEqual(errored['counts']['eligible_login_labels'], 0)
