<?php

require '/var/www/cure-compliance/vendor/autoload.php';
$app = require '/var/www/cure-compliance/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = App\Models\User::where('email', 'tafadzwagashirah@gmail.com')->firstOrFail();
echo 'mailer='.config('mail.default')."\n";
echo 'from='.config('mail.from.address')."\n";
$result = Illuminate\Support\Facades\Password::sendResetLink(['email' => $user->email]);
echo 'password_reset='.$result."\n";
$user->notify(new App\Notifications\GenericActionMailNotification(
    'Cure Compliance notification delivery test',
    'Email delivery is configured',
    'This is the notification test you approved. Your password has not been changed.',
    config('app.url').'/login',
    'Open Cure Compliance',
));
echo "notification_queued=true\n";
