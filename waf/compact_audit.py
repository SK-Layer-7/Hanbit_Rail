"""Make a compact copy of a closed ModSecurity audit batch. Never edits inputs.

Only rule summaries whose IDs and multiplicities match the paired error log are
eligible. This is not a redaction tool. Keep all files in protected storage.
Without --output the job only counts bytes and never writes a log.
"""
import argparse
from collections import Counter, defaultdict
import gzip
import json
import os
from pathlib import Path
import re
import tempfile


TX = re.compile(rb'\[unique_id "([A-Za-z0-9@._~-]{1,124})"\]')
SID = re.compile(rb'\[id "([0-9]{1,10})"\]')
MSG = re.compile(r'\[id "([0-9]{1,10})"\]')
KEY = re.compile(r'"(messages|error_messages)"\s*:\s*(?=\[)')
DEC = json.JSONDecoder()


def lines(path):
    with (gzip.open if path.suffix == '.gz' else open)(path, 'rb') as f:
        yield from f


def rules(errors):
    by_id = defaultdict(list)
    for line in errors:
        tx, sid = TX.search(line), SID.search(line)
        if tx and sid:
            by_id[tx[1].decode('ascii')].append(sid[1].decode('ascii'))
    return by_id


def unique_keys(pairs):
    obj = dict(pairs)
    if len(obj) != len(pairs):
        raise ValueError('Ambiguous JSON')
    return obj


def compact(raw, by_id):
    """Fail open to original bytes, including non-UTF-8, on any ambiguity."""
    try:
        text = raw.decode('utf-8')
        doc = json.loads(text, object_pairs_hook=unique_keys)
        data = doc['audit_data']
        ids = by_id.pop(doc['transaction']['transaction_id'], None)
        if not ids or 'rule_ids' in data:
            return raw
        keys = list(KEY.finditer(text))
        if len(keys) != 2 or {m[1] for m in keys} != {'messages', 'error_messages'}:
            return raw
        for m in reversed(keys):
            values, end = DEC.raw_decode(text, m.end())
            if not isinstance(values, list) or values != data[m[1]] or len(values) != len(ids):
                return raw
            matches = [MSG.findall(v) for v in values]
            if any(len(s) != 1 for s in matches) or sorted(s[0] for s in matches) != sorted(ids):
                return raw
            if m[1] == 'messages':
                replacement = '"rule_ids":' + json.dumps(ids, separators=(',', ':'))
            else:
                replacement = '"error_messages":[]'
            text = text[:m.start()] + replacement + text[end:]
        del data['messages']
        data.update(rule_ids=ids, error_messages=[])
        out = text.encode('utf-8')
        if len(out) < len(raw) and json.loads(out) == doc:
            return out
    except (ValueError, TypeError, KeyError, RecursionError, OverflowError):
        pass
    return raw


def batch(audit, errors, dest=None):
    by_id = rules(errors)
    counts = Counter()
    for row in audit:
        out = compact(row, by_id)
        if dest is not None:
            dest.write(out)
        counts['unchanged' if row == out else 'compact'] += 1
        counts['before'] += len(row)
        counts['after'] += len(out)
    return counts


def run(audit, error, output=None):
    if output is None:
        return batch(lines(audit), lines(error))
    if output.suffix != '.jsonl':
        raise ValueError('Use a new .jsonl file in a protected directory')
    # Publish only after a complete read. A hard link fails if the path already exists.
    with tempfile.NamedTemporaryFile(dir=output.parent) as tmp:
        stats = batch(lines(audit), lines(error), tmp)
        tmp.flush()
        os.fsync(tmp.fileno())
        os.link(tmp.name, output)
    return stats


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('audit', type=Path)
    cli.add_argument('error', type=Path)
    cli.add_argument('--output', type=Path)
    args = cli.parse_args()
    print(json.dumps(run(args.audit, args.error, args.output), sort_keys=True))
