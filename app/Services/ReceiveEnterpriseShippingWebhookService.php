<?php

namespace App\Services;

use App\Jobs\ProcessEnterpriseShippingWebhookJob;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;

class ReceiveEnterpriseShippingWebhookService
{
    public function receive(Request $request): WebhookEvent
    {
        $payload = $request->json()->all();
        $orderNumber = (string) ($payload['order_no'] ?? '');
        $awb = (string) ($payload['cnote'] ?? $payload['awb'] ?? '');
        $status = (string) ($payload['status'] ?? 'unknown');
        $eventKey = hash('sha256', implode('|', [
            config('services.rajaongkir_delivery.environment', 'sandbox'), $orderNumber, $awb, $status,
        ]));

        $event = WebhookEvent::query()->firstOrCreate(
            ['provider_code' => 'rajaongkir_delivery', 'event_key' => $eventKey],
            [
                'event_type' => 'shipping.status.updated', 'status' => WebhookEvent::STATUS_RECEIVED,
                'headers_json' => $this->safeHeaders($request), 'payload_json' => $payload,
                'received_at' => now(),
            ],
        );

        if ($event->wasRecentlyCreated) {
            ProcessEnterpriseShippingWebhookJob::dispatch($event->id);
        }

        return $event->fresh();
    }

    /** @return array<string, mixed> */
    private function safeHeaders(Request $request): array
    {
        return collect($request->headers->all())
            ->except(['x-shopindy-shipping-webhook-secret', 'authorization', 'cookie'])
            ->all();
    }
}
