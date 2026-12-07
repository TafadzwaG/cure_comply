<?php
// Installer-only CLI entry point. Credentials arrive over stdin, never process arguments.
if (PHP_SAPI !== 'cli' || $argc !== 2) { exit(1); }
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $input = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
    if (! config('desktop.enabled') || App\Models\User::withTrashed()->exists()) {
        throw new RuntimeException('Administrator setup requires a fresh office installation.');
    }
    Illuminate\Support\Facades\Validator::make($input, [
        'name' => 'required|string|max:255', 'email' => 'required|email|max:255',
        'password' => 'required|string|min:16|max:72|confirmed',
    ])->validate();
    Illuminate\Support\Facades\DB::transaction(function () use ($input) {
        app(Database\Seeders\RolesAndPermissionsSeeder::class)->run();
        $user = App\Models\User::create([
            'name' => $input['name'], 'email' => $input['email'],
            'password' => $input['password'], 'status' => App\Enums\UserStatus::Active,
        ]);
        $user->forceFill(['email_verified_at' => now(), 'last_password_changed_at' => now()])->save();
        $user->assignRole('super_admin');
    });
    echo "Administrator created.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Administrator setup failed: ".$e->getMessage()."\n");
    exit(1);
}
