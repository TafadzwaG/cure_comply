<?php

// Disposable local integration database only. No production credentials/config are used.
$root = dirname(__DIR__, 2);
$database = 'cure_desktop_test_'.bin2hex(random_bytes(4));
$pdo = new PDO('mysql:host=127.0.0.1;port=33367;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$settings = [
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:33368',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DESKTOP_ENABLED' => 'true',
    'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '33367',
    'DB_DATABASE' => $database, 'DB_USERNAME' => 'root', 'DB_PASSWORD' => '', 'DB_URL' => '',
    'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'database', 'SESSION_SECURE_COOKIE' => 'false',
    'SESSION_DOMAIN' => 'null', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'database',
];
foreach ($settings as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $_SERVER[$key] = $value;
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== $database) {
    throw new RuntimeException('Refusing to use an unexpected database.');
}
$status = Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
echo Illuminate\Support\Facades\Artisan::output();
if ($status !== 0) exit($status);
app(Database\Seeders\RolesAndPermissionsSeeder::class)->run();
$user = App\Models\User::create([
    'name' => 'Desktop Test Administrator', 'email' => 'desktop-test@example.test',
    'password' => 'Test-only-password-2026!', 'status' => App\Enums\UserStatus::Active,
]);
$user->forceFill(['email_verified_at' => now()])->save();
$user->assignRole('super_admin');
$tenant = App\Models\Tenant::create(['name' => 'Desktop Integration Office', 'status' => 'active']);
$activity = App\Models\ProcessingActivity::create([
    'tenant_id' => $tenant->id, 'created_by' => $user->id, 'reference' => 'TEST-001',
    'name' => 'Integration test', 'status' => 'draft', 'lawful_bases' => ['consent', 'legal_obligation'],
]);
if ($activity->fresh()->lawful_bases !== ['consent', 'legal_obligation']) throw new RuntimeException('MySQL JSON persistence failed.');
$expected = count(glob($root.'/database/migrations/*.php'));
if (Illuminate\Support\Facades\DB::table('migrations')->count() !== $expected) throw new RuntimeException('Migration count mismatch.');
file_put_contents(__DIR__.'/../test-results/mysql-test-env.json', json_encode($settings, JSON_PRETTY_PRINT));
echo "PASS: {$expected} real MySQL migrations, roles/permissions, administrator and JSON persistence. Database: {$database}".PHP_EOL;
