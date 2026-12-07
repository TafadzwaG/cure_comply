<?php

// Invoke once on the server after explicit approval of the initial owner account.
require '/var/www/cure-compliance/vendor/autoload.php';
$app = require '/var/www/cure-compliance/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$credentials = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
if (App\Models\User::withTrashed()->exists()) {
    throw new RuntimeException('An account already exists; refusing to overwrite initialization.');
}
Illuminate\Support\Facades\DB::transaction(function () use ($credentials) {
    $user = App\Models\User::create([
        'name' => 'Tafadzwa',
        'email' => $credentials['email'],
        'password' => $credentials['password'],
        'status' => App\Enums\UserStatus::Active,
    ]);
    $user->forceFill(['email_verified_at' => now(), 'last_password_changed_at' => now()])->save();
    $user->assignRole('super_admin');
});
echo "Initial owner created.\n";
