<?php

namespace Tests\Feature;

use App\Models\NotificationOutbox;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ResendWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_resend_delivered_webhook_marks_outbox_delivery_status(): void
    {
        config()->set('services.resend.webhook_secret', $this->webhookSecret());

        $outbox = $this->createSentEmailOutbox('email_delivered_123');

        $response = $this->postSignedWebhook([
            'type' => 'email.delivered',
            'created_at' => '2026-05-11T12:00:00.000Z',
            'data' => [
                'email_id' => 'email_delivered_123',
                'from' => 'Shopindy <notifications@shopindy.email>',
                'to' => ['customer@example.com'],
                'subject' => 'Order paid',
            ],
        ]);

        $response->assertOk();

        $outbox->refresh();

        $this->assertSame(NotificationOutbox::STATUS_SENT, $outbox->status);
        $this->assertSame('delivered', data_get($outbox->payload_json, 'resend.delivery_status'));
        $this->assertSame('email.delivered', data_get($outbox->payload_json, 'resend.last_event_type'));
        $this->assertSame('msg_resend_test', data_get($outbox->payload_json, 'resend.last_webhook_id'));
        $this->assertCount(1, data_get($outbox->payload_json, 'resend.events'));
        $this->assertNull($outbox->last_error);
    }

    public function test_signed_resend_bounced_webhook_marks_outbox_failed(): void
    {
        config()->set('services.resend.webhook_secret', $this->webhookSecret());

        $outbox = $this->createSentEmailOutbox('email_bounced_123');

        $response = $this->postSignedWebhook([
            'type' => 'email.bounced',
            'created_at' => '2026-05-11T12:01:00.000Z',
            'data' => [
                'email_id' => 'email_bounced_123',
                'to' => ['customer@example.com'],
                'subject' => 'Order paid',
                'bounce' => [
                    'message' => 'The recipient mailbox does not exist.',
                    'type' => 'Permanent',
                ],
            ],
        ]);

        $response->assertOk();

        $outbox->refresh();

        $this->assertSame(NotificationOutbox::STATUS_FAILED, $outbox->status);
        $this->assertNotNull($outbox->failed_at);
        $this->assertSame('bounced', data_get($outbox->payload_json, 'resend.delivery_status'));
        $this->assertSame('email.bounced', data_get($outbox->payload_json, 'resend.last_event_type'));
        $this->assertSame('Resend reported email.bounced: The recipient mailbox does not exist.', $outbox->last_error);
    }

    public function test_invalid_resend_signature_is_rejected_without_touching_outbox(): void
    {
        config()->set('services.resend.webhook_secret', $this->webhookSecret());

        $outbox = $this->createSentEmailOutbox('email_delivered_123');

        $payload = json_encode([
            'type' => 'email.delivered',
            'created_at' => '2026-05-11T12:02:00.000Z',
            'data' => [
                'email_id' => 'email_delivered_123',
            ],
        ], JSON_THROW_ON_ERROR);

        $response = $this->call('POST', '/webhooks/resend', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_SVIX_ID' => 'msg_resend_test',
            'HTTP_SVIX_TIMESTAMP' => (string) now()->timestamp,
            'HTTP_SVIX_SIGNATURE' => 'v1,invalid-signature',
        ], $payload);

        $response->assertStatus(401);

        $outbox->refresh();

        $this->assertSame(NotificationOutbox::STATUS_SENT, $outbox->status);
        $this->assertNull(data_get($outbox->payload_json, 'resend.delivery_status'));
        $this->assertNull($outbox->last_error);
    }

    public function test_signed_resend_webhook_ignores_matching_message_id_from_another_provider(): void
    {
        config()->set('services.resend.webhook_secret', $this->webhookSecret());

        $outbox = $this->createSentEmailOutbox('shared_provider_message_123', 'postmark');

        $response = $this->postSignedWebhook([
            'type' => 'email.delivered',
            'created_at' => '2026-05-11T12:03:00.000Z',
            'data' => [
                'email_id' => 'shared_provider_message_123',
                'from' => 'Shopindy <notifications@shopindy.email>',
                'to' => ['customer@example.com'],
                'subject' => 'Order paid',
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('result.matched', false);
        $response->assertJsonPath('result.reason', 'outbox_not_found');

        $outbox->refresh();

        $this->assertSame('postmark', $outbox->provider);
        $this->assertSame(NotificationOutbox::STATUS_SENT, $outbox->status);
        $this->assertNull(data_get($outbox->payload_json, 'resend.delivery_status'));
        $this->assertNull(data_get($outbox->payload_json, 'resend.last_event_type'));
        $this->assertNull($outbox->last_error);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSignedWebhook(array $payload): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $webhookId = 'msg_resend_test';

        return $this->call('POST', '/webhooks/resend', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_SVIX_ID' => $webhookId,
            'HTTP_SVIX_TIMESTAMP' => $timestamp,
            'HTTP_SVIX_SIGNATURE' => $this->signatureHeader($webhookId, $timestamp, $body),
        ], $body);
    }

    private function createSentEmailOutbox(string $providerMessageId, string $provider = 'resend'): NotificationOutbox
    {
        $store = Store::factory()->create();

        return NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_ORDER_PAID,
            'audience' => NotificationOutbox::AUDIENCE_CUSTOMER,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => 'customer@example.com',
            'subject' => 'Order paid',
            'body' => 'Your order has been paid.',
            'provider_message_id' => $providerMessageId,
            'provider' => $provider,
            'dedupe_key' => $provider.'-webhook-'.$providerMessageId,
            'payload_json' => [
                'delivery_result' => [
                    'transport' => $provider,
                    'provider_message_id' => $providerMessageId,
                ],
            ],
            'status' => NotificationOutbox::STATUS_SENT,
            'queued_at' => now()->subMinute(),
            'sent_at' => now()->subMinute(),
            'attempt_count' => 1,
        ]);
    }

    private function signatureHeader(string $webhookId, string $timestamp, string $body): string
    {
        $secret = $this->webhookSecret();
        $secretBytes = base64_decode(substr($secret, strlen('whsec_')), true);

        $signature = base64_encode(hash_hmac(
            'sha256',
            $webhookId.'.'.$timestamp.'.'.$body,
            $secretBytes,
            true,
        ));

        return 'v1,'.$signature;
    }

    private function webhookSecret(): string
    {
        return 'whsec_'.base64_encode('shopindy-resend-webhook-test-secret');
    }
}
