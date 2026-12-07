<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$config = require __DIR__.'/config.php';
require $config['autoload'];
$call = static function (array $data) use ($config): array {
    $data['nonce'] = bin2hex(random_bytes(16));
    $body = json_encode($data, JSON_THROW_ON_ERROR);
    $timestamp = (string) time();
    $curl = curl_init('https://cure-compliance.138-68-183-86.sslip.io/internal/smtp-relay');
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json',
            'X-Relay-Timestamp: '.$timestamp, 'X-Relay-Signature: '.hash_hmac('sha256', $timestamp.'.'.$body, $config['secret'])]]);
    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($response === false || $status !== 200) { throw new RuntimeException('Relay API HTTP '.$status); }
    return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
};
$db = new PDO('sqlite:'.__DIR__.'/worker-deliveries.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE IF NOT EXISTS sent (id TEXT PRIMARY KEY, sent_at INTEGER NOT NULL)');
$end = time() + 45;
while (time() < $end) {
    $job = $call(['action' => 'claim'])['message'] ?? null;
    if ($job === null) { break; }
    $query = $db->prepare('SELECT id FROM sent WHERE id = ?');
    $query->execute([$job['id']]);
    $delivered = (bool) $query->fetchColumn();
    if (! $delivered) {
        try {
            $data = $job['payload'];
            if ($data['sender'] !== $config['username'] || count($data['recipients']) > 50) { throw new RuntimeException('Invalid envelope'); }
            $raw = base64_decode($data['message'], true);
            if ($raw === false || strlen($raw) > 10 * 1024 * 1024) { throw new RuntimeException('Invalid message'); }
            $transport = new Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport($config['host'], $config['port'], true);
            $transport->setUsername($config['username']);
            $transport->setPassword($config['password']);
            $transport->getStream()->setTimeout(20);
            $transport->send(new Symfony\Component\Mime\RawMessage($raw), new Symfony\Component\Mailer\Envelope(
                new Symfony\Component\Mime\Address($config['username']),
                array_map(static fn ($address) => new Symfony\Component\Mime\Address($address), $data['recipients'])
            ));
            $transport->stop();
            $db->prepare('INSERT INTO sent VALUES (?, ?)')->execute([$job['id'], time()]);
            $delivered = true;
        } catch (Throwable $error) {
            echo gmdate('c').' SMTP_FAILURE '.get_class($error)."\n";
        }
    }
    $ack = $call(['action' => 'ack', 'id' => $job['id'], 'lease' => $job['lease'], 'delivered' => $delivered]);
    echo gmdate('c').' '.$job['id'].' delivered='.($delivered ? 'yes' : 'no').' acknowledged='.(! empty($ack['acknowledged']) ? 'yes' : 'no')."\n";
}
$db->prepare('DELETE FROM sent WHERE sent_at < ?')->execute([time() - 604800]);
