<?php

$appRoot = realpath($argv[1]);
if (! $appRoot || ! str_contains(str_replace('\\', '/', $appRoot), '/deliverables/desktop/server-stage-')) {
    throw new RuntimeException('Only a disposable server staging package may be tested.');
}
$settings = json_decode(file_get_contents(__DIR__.'/../test-results/mysql-test-env.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($settings as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $_SERVER[$key] = $value;
}
require $appRoot.'/vendor/autoload.php';
$app = require $appRoot.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
foreach (['/desktop/health', '/login'] as $path) {
    $request = Illuminate\Http\Request::create($settings['APP_URL'].$path);
    $response = $kernel->handle($request);
    if ($response->getStatusCode() !== 200) throw new RuntimeException("Packaged route failed: {$path}, HTTP ".$response->getStatusCode());
    if ($path === '/desktop/health' && json_decode($response->getContent(), true)['status'] !== 'ready') throw new RuntimeException('Package is not ready.');
    $kernel->terminate($request, $response);
}
echo 'PASS: isolated production Composer dependencies boot the packaged app; health and login return HTTP 200.'.PHP_EOL;
