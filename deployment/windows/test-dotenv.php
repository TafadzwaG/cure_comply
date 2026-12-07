<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';
$fixtures = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
foreach ($fixtures as $fixture) {
    $parsed = Dotenv\Dotenv::parse($fixture['encoded']);
    if ($parsed['VALUE'] !== $fixture['original']) {
        fwrite(STDERR, 'Credential serialization changed a value.'.PHP_EOL);
        exit(1);
    }
}
