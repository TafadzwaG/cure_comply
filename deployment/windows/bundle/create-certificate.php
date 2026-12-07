<?php
if (PHP_SAPI !== 'cli' || $argc !== 4) { exit(1); }
[$script, $host, $directory, $url] = $argv;
if (! preg_match('/^[a-zA-Z0-9.-]+$/D', $host)) { throw new RuntimeException('Invalid server address.'); }
$san = filter_var($host, FILTER_VALIDATE_IP) ? "IP:$host" : "DNS:$host";
$config = "$directory/openssl.cnf";
file_put_contents($config, "[req]\ndistinguished_name=dn\nx509_extensions=ext\nprompt=no\n[dn]\nCN=$host\n[ext]\nbasicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature,keyEncipherment\nextendedKeyUsage=serverAuth\nsubjectAltName=$san\n");
$options = ['config' => $config, 'digest_alg' => 'sha256', 'private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
$key = openssl_pkey_new($options);
$csr = openssl_csr_new(['commonName' => $host], $key, $options);
$cert = openssl_csr_sign($csr, null, $key, 730, $options, random_int(1, PHP_INT_MAX));
if (! $cert || ! openssl_pkey_export($key, $private, null, $options) || ! openssl_x509_export($cert, $public)) {
    throw new RuntimeException('Certificate generation failed.');
}
file_put_contents("$directory/server.key", $private);
file_put_contents("$directory/server.crt", $public);
file_put_contents("$directory/Office-Connection.cure-office", json_encode([
    'format' => 'cure-office-v1', 'serverUrl' => $url, 'certificate' => $public,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
unlink($config);
echo "Office certificate and connection file created.\n";
