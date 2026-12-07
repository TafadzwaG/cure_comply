<?php

$root = '/var/www/cure-compliance';
$package = __DIR__;
require $root.'/vendor/autoload.php';
$settings = Dotenv\Dotenv::parse(file_get_contents($package.'/relay.env'));
$env = file_get_contents($root.'/.env');
foreach ($settings as $key => $value) {
    $line = $key.'="'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    if (preg_match('/^'.preg_quote($key, '/').'=/m', $env)) {
        $env = preg_replace_callback('/^'.preg_quote($key, '/').'=.*$/m', fn () => $line, $env);
    } else {
        $env .= "\n".$line;
    }
}
file_put_contents($root.'/.env', $env);
@mkdir($root.'/app/Mail/Transport', 0750, true);
foreach (['app/Mail/Transport/PollingSmtpTransport.php', 'app/Http/Controllers/SmtpRelayController.php', 'app/Providers/AppServiceProvider.php', 'config/mail.php', 'database/migrations/2026_12_07_130000_create_smtp_relay_messages_table.php'] as $file) {
    if (! copy($package.'/'.$file, $root.'/'.$file)) {
        throw new RuntimeException('Could not install '.$file);
    }
    chmod($root.'/'.$file, 0640);
    chgrp($root.'/'.$file, 'www-data');
}
chgrp($root.'/app/Mail', 'www-data');
chgrp($root.'/app/Mail/Transport', 'www-data');
chmod($root.'/app/Mail', 0750);
chmod($root.'/app/Mail/Transport', 0750);
echo "Relay client installed. Rebuild configuration and restart the queue.\n";
