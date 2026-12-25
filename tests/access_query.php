<?php
declare(strict_types=1);

// Run with php tests/access_query.php from the repository root.
// Checks the "path" and "query" fields of the app access log and the masking of password-like keys.
if (PHP_SAPI !== 'cli') exit(1);
function hb_env(string $key): ?string {
    return null;
}

if (($argv[1] ?? '') === 'one') {
    // Child process: write one log line for one request URI, as the app does at shutdown.
    define('HB_ACCESS_LOG', $argv[3]);
    require __DIR__ . '/../was/lib/accesslog.php';
    $_SERVER = ['REQUEST_URI' => base64_decode($argv[2]), 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '192.0.2.2'];
    hb_access_write(200);
    exit(0);
}

require __DIR__ . '/../was/lib/accesslog.php';

// 1. Masking rule: only the values of password-like keys change. Everything else stays as received.
$mask = [
    '' => '',
    'a=1&b=2' => 'a=1&b=2',
    'pw' => 'pw',
    'pw=' => 'pw=***',
    'pw=a=b&x=1' => 'pw=***&x=1',
    '%70w=v&a=1' => '%70w=***&a=1',
    'user[pw]=v&user[name]=kim' => 'user[pw]=***&user[name]=kim',
    'a[b][gw]=v' => 'a[b][gw]=***',
    'op[]=v' => 'op[]=***',
    '_csrf=v&np=v&np2=v&gw2=v&pw2=v' => '_csrf=***&np=***&np2=***&gw2=***&pw2=***',
    'x=1&&y=2&=z' => 'x=1&&y=2&=z',
    'q=%27+OR+1%3D1+--+&id=<script>' => 'q=%27+OR+1%3D1+--+&id=<script>',
];
foreach ($mask as $in => $expected) {
    if (hb_mask_query((string) $in) !== $expected) {
        throw new RuntimeException('Failed mask case: ' . $in);
    }
}

// 2. Whole log line: request URI, expected path, expected query.
$long = str_repeat('a', 2040);
$lines = [
    ['/search?q=abc&page=2', '/search', 'q=abc&page=2'],
    ['/search', '/search', ''],
    ['/search?', '/search', ''],
    ['/a?b?c', '/a', 'b?c'],
    ['/?q=%3Cscript%3Ealert(1)%3C/script%3E', '/', 'q=%3Cscript%3Ealert(1)%3C/script%3E'],
    ['/member/login?id=hanbit&pw=secret', '/member/login', 'id=hanbit&pw=***'],
    ['///a?q=1', '///a', 'q=1'],                                         // parse_url() fails on this one
    ["/x?q=\xff&ok=1", '/x', "q=\u{FFFD}&ok=1"],                         // broken byte must not empty the line
    ['/x?q=' . str_repeat('b', 3000), '/x', 'q=' . str_repeat('b', 2046)], // capped at HB_QUERY_LOG_MAX
    ['/x?' . $long . '&pw=secret', '/x', $long . '&pw=***'],             // a secret cut by the cap stays hidden
    ['/x?q=' . str_repeat('가', 1000), '/x', 'q=' . str_repeat('가', 682)], // the cap never splits a character
];
$log = tempnam(sys_get_temp_dir(), 'hbq');
try {
    foreach ($lines as $i => [$uri, $path, $query]) {
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, __FILE__, 'one', base64_encode($uri), $log])), $out, $code);
        $all = file($log, FILE_IGNORE_NEW_LINES);
        $line = (string) end($all);
        $rec = json_decode($line, true);
        if ($code !== 0 || count($all) !== $i + 1 || !is_array($rec) || !array_key_exists('query', $rec)
            || $rec['path'] !== $path || $rec['query'] !== $query || str_contains($line, 'secr')) {
            throw new RuntimeException('Failed line case ' . $i);
        }
    }
} finally {
    unlink($log);
}
echo count($mask) . ' mask checks and ' . count($lines) . " line checks passed\n";
