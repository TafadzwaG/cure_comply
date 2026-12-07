<?php

namespace Tests\Feature;

use App\Mail\Transport\PollingSmtpTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class PollingSmtpRelayTest extends TestCase
{
    use RefreshDatabase;

    private function signed(array $data)
    {
        $data['nonce'] = bin2hex(random_bytes(16));
        $body = json_encode($data);
        $timestamp = (string) time();

        return $this->call('POST', '/internal/smtp-relay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RELAY_TIMESTAMP' => $timestamp, 'HTTP_X_RELAY_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$body, str_repeat('s', 64))], $body);
    }

    public function test_mail_is_encrypted_claimed_once_and_cleared_after_ack(): void
    {
        config(['mail.mailers.polling_smtp.secret' => str_repeat('s', 64)]);
        (new PollingSmtpTransport)->send((new Email)->from('no-reply@privacycure.com')->to('owner@example.com')->text('Secret reset link'));
        $this->assertStringNotContainsString('Secret reset link', DB::table('smtp_relay_messages')->value('payload'));
        $job = $this->signed(['action' => 'claim'])->assertOk()->json('message');
        $this->assertStringContainsString('Secret reset link', base64_decode($job['payload']['message']));
        $this->signed(['action' => 'claim'])->assertOk()->assertJson(['message' => null]);
        $this->signed(['action' => 'ack', 'id' => $job['id'], 'lease' => str_repeat('x', 64), 'delivered' => true])->assertJson(['acknowledged' => false]);
        $this->signed(['action' => 'ack', 'id' => $job['id'], 'lease' => $job['lease'], 'delivered' => true])->assertJson(['acknowledged' => true]);
        $this->assertNull(DB::table('smtp_relay_messages')->value('payload'));
        $this->assertNotNull(DB::table('smtp_relay_messages')->value('delivered_at'));
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->postJson('/internal/smtp-relay', ['action' => 'claim'])->assertForbidden();
    }
}
