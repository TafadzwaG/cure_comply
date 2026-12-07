<?php

$missing = [];
if (PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 80500) {
    $missing[] = 'PHP 8.4.x (the validated release runtime)';
}
foreach (['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'gd', 'hash', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'xmlreader', 'xmlwriter', 'zip'] as $extension) {
    if (! extension_loaded($extension)) {
        $missing[] = "PHP extension: {$extension}";
    }
}
if ($missing) {
    fwrite(STDERR, implode(PHP_EOL, $missing).PHP_EOL);
    exit(1);
}
echo 'PHP runtime requirements passed.'.PHP_EOL;
