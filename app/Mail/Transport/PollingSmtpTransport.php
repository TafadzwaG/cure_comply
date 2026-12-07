<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

class PollingSmtpTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        $payload = json_encode(['sender' => $message->getEnvelope()->getSender()->getAddress(), 'recipients' => array_map(fn ($a) => $a->getAddress(), $message->getEnvelope()->getRecipients()), 'message' => base64_encode($message->toString())], JSON_THROW_ON_ERROR);
        if (strlen($payload) > 14 * 1024 * 1024) {
            throw new \RuntimeException('Email exceeds relay size limit.');
        }
        DB::table('smtp_relay_messages')->insert(['id' => (string) Str::uuid(), 'payload' => Crypt::encryptString($payload), 'attempts' => 0, 'available_at' => now(), 'created_at' => now()]);
    }

    public function __toString(): string
    {
        return 'polling-smtp';
    }
}
