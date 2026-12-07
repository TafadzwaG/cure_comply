<?php
if (PHP_SAPI !== 'cli' || $argc !== 3) { exit(1); }
$url = $argv[1];
$host = parse_url($url, PHP_URL_HOST);
$port = parse_url($url, PHP_URL_PORT) ?: 443;
for ($i = 0; $i < 30; $i++) {
    $curl = curl_init($url.'/desktop/health');
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CAINFO => $argv[2],
        CURLOPT_RESOLVE => ["$host:$port:127.0.0.1"], CURLOPT_TIMEOUT => 3, CURLOPT_PROXY => '',
        CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    $body = curl_exec($curl);
    $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $data = json_decode($body ?: '{}', true);
    if ($code === 200 && ($data['application'] ?? '') === 'cure-compliance' && ($data['status'] ?? '') === 'ready') {
        echo "Office HTTPS and database health check passed.\n";
        exit(0);
    }
    sleep(1);
}
fwrite(STDERR, "Office HTTPS readiness check failed. Check the server logs.\n");
exit(1);
