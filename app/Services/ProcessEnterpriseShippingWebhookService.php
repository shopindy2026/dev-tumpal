<?php

namespace App\Services;

use App\Models\OrderShipment;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;

class ProcessEnterpriseShippingWebhookService
{
    public function __construct(private readonly EnterpriseShipmentTrackingService $trackingService) {}

    public function process(WebhookEvent $event): void
    {
        $shipment = DB::transaction(function () use ($event): ?OrderShipment {
            $locked = WebhookEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [WebhookEvent::STATUS_PROCESSED, WebhookEvent::STATUS_IGNORED], true)) {
                return null;
            }

            $locked->forceFill(['status' => WebhookEvent::STATUS_PROCESSING, 'failure_reason' => null])->save();
            $payload = $locked->payload_json ?? [];
            $orderNumber = (string) ($payload['order_no'] ?? '');
            $awb = (string) ($payload['cnote'] ?? $payload['awb'] ?? '');

            if ($orderNumber === '' && $awb === '') {
                $locked->forceFill(['status' => WebhookEvent::STATUS_IGNORED, 'failure_reason' => 'Provider references were missing.', 'processed_at' => now()])->save();

                return null;
            }

            $shipment = OrderShipment::query()
                ->where('provider_code', 'rajaongkir_delivery')
                ->where('provider_environment', config('services.rajaongkir_delivery.environment', 'sandbox'))
                ->where(function ($query) use ($orderNumber, $awb): void {
                    if ($orderNumber !== '') {
                        $query->orWhere('provider_order_number', $orderNumber);
                    }
                    if ($awb !== '') {
                        $query->orWhere('awb_number', $awb);
                    }
                })
                ->first();

            if ($shipment === null) {
                $locked->forceFill(['status' => WebhookEvent::STATUS_IGNORED, 'failure_reason' => 'No Enterprise shipment matched the provider reference.', 'processed_at' => now()])->save();

                return null;
            }

            return $shipment;
        });

        if ($shipment === null) {
            return;
        }

        try {
            $this->trackingService->sync($shipment);
            $event->forceFill(['status' => WebhookEvent::STATUS_PROCESSED, 'processed_at' => now(), 'failure_reason' => null])->save();
        } catch (\Throwable $exception) {
            $event->forceFill(['status' => WebhookEvent::STATUS_FAILED, 'processed_at' => now(), 'failure_reason' => $exception->getMessage()])->save();
            throw $exception;
        }
    }
}
