<?php

namespace Tests\Feature;

use App\Jobs\ProcessEnterpriseShippingWebhookJob;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EnterpriseShippingWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_shipping_webhook_is_hidden_until_verified_integration_is_enabled(): void
    {
        config()->set('services.rajaongkir_delivery.webhook_enabled', false);

        $this->postJson('/webhooks/shipping/rajaongkir-enterprise', [])->assertNotFound();
    }

    public function test_verified_shipping_webhook_is_stored_once_and_queued(): void
    {
        Queue::fake();
        config()->set('services.rajaongkir_delivery.webhook_enabled', true);
        config()->set('services.rajaongkir_delivery.webhook_secret', 'shipping-secret');

        $payload = ['order_no' => 'KOM-123', 'cnote' => 'AWB-123', 'status' => 'Dikirim'];
        $headers = ['X-Shopindy-Shipping-Webhook-Secret' => 'shipping-secret'];

        $this->postJson('/webhooks/shipping/rajaongkir-enterprise', $payload, $headers)->assertAccepted();
        $this->postJson('/webhooks/shipping/rajaongkir-enterprise', $payload, $headers)->assertAccepted();

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseHas('webhook_events', [
            'provider_code' => 'rajaongkir_delivery',
            'event_type' => 'shipping.status.updated',
            'status' => WebhookEvent::STATUS_RECEIVED,
        ]);
        Queue::assertPushed(ProcessEnterpriseShippingWebhookJob::class, 1);
    }
}
