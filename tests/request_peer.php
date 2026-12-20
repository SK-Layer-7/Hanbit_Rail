<?php
declare(strict_types=1);

// Run with php tests/request_peer.php from the repository root.
if (PHP_SAPI !== 'cli') exit(1);
function hb_env(string $key): ?string {
    return $key === 'REQUEST_ID_PROXY_IP' ? '192.0.2.1' : null;
}
require __DIR__ . '/../was/lib/accesslog.php';

$proxy = '192.0.2.1';
$client = '192.0.2.2';
$id = 'test_123@abc-_';
$cases = [
    // Real peer, client, XFF, request ID, expected ID and expected client.
    [$proxy, $client, null, $id, $id, $client],
    [$proxy, $client, '192.0.2.3', $id, $id, $client],
    [$proxy, $proxy, '192.0.2.3, ' . $client, $id, $id, $client],
    [$proxy, $proxy, 'invalid', $id, $id, $proxy],
    [$client, $client, $proxy, $id, null, $client],
    [$client, $proxy, $client, $id, null, $proxy],
    [null, $proxy, $client, $id, null, $proxy],
    [$proxy, $client, null, null, null, $client],
    [$proxy, $client, null, "bad\n", null, $client],
    [$proxy, $client, null, str_repeat('a', 125), null, $client],
];
foreach ($cases as $i => [$peer, $remote, $xff, $incoming, $expected, $ip]) {
    $_SERVER = array_filter([
        'HB_CONN_PEER' => $peer,
        'HTTP_HB_CONN_PEER' => $proxy,
        'REMOTE_ADDR' => $remote,
        'HTTP_X_FORWARDED_FOR' => $xff,
        'HTTP_X_REQUEST_ID' => $incoming,
    ], fn($v) => $v !== null);
    if (hb_web_request_id() !== $expected || hb_client_ip() !== $ip) {
        throw new RuntimeException("Failed case " . $i);
    }
}
echo count($cases) . " proxy checks passed\n";
