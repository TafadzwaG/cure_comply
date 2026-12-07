<?php
if (PHP_SAPI !== 'cli' || $argc !== 2) { exit(1); }
$config = parse_ini_file($argv[1], true, INI_SCANNER_RAW)['client'];
for ($i = 0; $i < 60; $i++) {
    try {
        $pdo = new PDO('mysql:host=127.0.0.1;port='.$config['port'].';dbname=cure_compliance', $config['user'], $config['password'], [PDO::ATTR_TIMEOUT => 1]);
        $pdo->query('SELECT 1')->fetchColumn();
        echo "Database ready.\n";
        exit(0);
    } catch (PDOException) { sleep(1); }
}
fwrite(STDERR, "Database initialization failed. Review the MySQL initialization log.\n");
exit(1);
