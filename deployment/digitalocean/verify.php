<?php

require '/var/www/cure-compliance/vendor/autoload.php';
$app = require '/var/www/cure-compliance/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$result = ['environment' => app()->environment(), 'debug' => config('app.debug')];
$result['database'] = Illuminate\Support\Facades\DB::selectOne('SELECT 1 AS ok')->ok === 1;
$result['database_tls'] = Illuminate\Support\Facades\DB::select("SHOW STATUS LIKE 'Ssl_cipher'")[0]->Value;
$disk = Illuminate\Support\Facades\Storage::disk('private');
$path = 'deployment-check/'.bin2hex(random_bytes(12));
try {
    $disk->put($path, 'cure-storage-check');
    $result['bucket_read_write'] = $disk->get($path) === 'cure-storage-check';
    $result['bucket_visibility'] = $disk->getVisibility($path);
} finally {
    $disk->delete($path);
}
$result['users'] = App\Models\User::count();
if (config('mail.default') === 'polling_smtp') {
    $result['mail_transport'] = 'polling_smtp';
    $result['mail_pending'] = Illuminate\Support\Facades\DB::table('smtp_relay_messages')->whereNull('delivered_at')->count();
    $result['mail_delivered'] = Illuminate\Support\Facades\DB::table('smtp_relay_messages')->whereNotNull('delivered_at')->count();
} else try {
    $transport = Illuminate\Support\Facades\Mail::mailer()->getSymfonyTransport();
    $transport->start();
    $transport->stop();
    $result['smtp_connection'] = true;
} catch (Throwable $error) {
    $result['smtp_connection'] = false;
    $result['smtp_error'] = $error->getMessage();
}
echo json_encode($result, JSON_PRETTY_PRINT)."\n";
