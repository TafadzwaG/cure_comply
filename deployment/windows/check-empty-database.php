<?php

// Read-only check. Credentials come from the installed .env, never command arguments.
require $argv[1].'/vendor/autoload.php';
$values = Dotenv\Dotenv::parse(file_get_contents($argv[1].'/.env'));
try {
    $pdo = new PDO('mysql:host='.$values['DB_HOST'].';port='.$values['DB_PORT'].';dbname='.$values['DB_DATABASE'].';charset=utf8mb4', $values['DB_USERNAME'], $values['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    if (str_contains($version, 'MariaDB') || ! str_starts_with($version, '8.4.')) {
        throw new RuntimeException('This release targets MySQL 8.4 LTS. MariaDB/XAMPP requires separate compatibility testing.');
    }
    if ($pdo->query('SHOW TABLES')->fetchColumn() !== false) {
        throw new RuntimeException('The database is not empty. Use the documented upgrade or migration procedure.');
    }
    echo 'Empty MySQL 8.4 database confirmed.'.PHP_EOL;
} catch (Throwable $e) {
    // Do not print driver exception text, which can contain account details.
    fwrite(STDERR, $e instanceof PDOException ? 'Cannot connect to the configured database. Check server, database, and credentials.'.PHP_EOL : $e->getMessage().PHP_EOL);
    exit(1);
}
