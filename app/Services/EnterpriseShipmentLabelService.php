<?php

namespace App\Services;

use App\Contracts\ManagedShippingGateway;
use App\Models\ShipmentLabelDocument;
use App\Models\ShipmentProviderAttempt;
use App\Models\ShippingPickupRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class EnterpriseShipmentLabelService
{
    public function __construct(private readonly ManagedShippingGateway $gateway) {}

    public function generate(ShippingPickupRequest $pickup, string $pageFormat): ShipmentLabelDocument
    {
        $pickup->load(['items.shipment']);
        $items = $pickup->items->where('status', 'scheduled')->filter(fn ($item): bool => filled($item->provider_order_number) && filled($item->awb_number));

        if ($items->isEmpty()) {
            throw new RuntimeException('No pickup items are eligible for an official courier label.');
        }

        $existing = ShipmentLabelDocument::query()
            ->where('shipping_pickup_request_id', $pickup->id)
            ->where('page_format', $pageFormat)
            ->whereIn('status', ['generating', 'ambiguous', 'generated'])
            ->latest('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $numbers = $items->pluck('provider_order_number')->values()->all();
        $document = ShipmentLabelDocument::query()->create([
            'store_id' => $pickup->store_id, 'shipping_pickup_request_id' => $pickup->id,
            'provider_code' => $pickup->provider_code, 'provider_environment' => $pickup->provider_environment,
            'page_format' => $pageFormat, 'status' => 'generating', 'provider_order_numbers_json' => $numbers,
        ]);
        $document->shipments()->sync($items->pluck('order_shipment_id')->all());
        $attempts = $items->mapWithKeys(fn ($item): array => [
            $item->order_shipment_id => ShipmentProviderAttempt::query()->create([
                'store_id' => $pickup->store_id,
                'order_shipment_id' => $item->order_shipment_id,
                'shipping_pickup_request_id' => $pickup->id,
                'operation' => 'label',
                'attempt_key' => (string) Str::uuid(),
                'status' => 'processing',
                'request_json' => ['order_numbers' => $numbers, 'page_format' => $pageFormat],
                'started_at' => now(),
            ]),
        ]);

        try {
            $response = $this->gateway->generateLabel($numbers, $pageFormat);
            $encoded = (string) data_get($response, 'data.base_64', '');
            $content = base64_decode($encoded, true);

            if (! is_string($content) || ! str_starts_with($content, '%PDF-')) {
                throw new RuntimeException('Provider label response was not a valid PDF.');
            }

            if (strlen($content) > (int) config('services.rajaongkir_delivery.max_label_bytes', 10485760)) {
                throw new RuntimeException('Provider label exceeded the maximum allowed size.');
            }

            $disk = (string) config('media.disk', 'public');
            $path = sprintf('s/%d/shipping/labels/%s.pdf', $pickup->store_id, Str::uuid());

            if (! Storage::disk($disk)->put($path, $content)) {
                throw new RuntimeException('Official courier label could not be stored.');
            }

            $document->forceFill([
                'status' => 'generated', 'storage_disk' => $disk, 'storage_path' => $path,
                'content_sha256' => hash('sha256', $content), 'provider_path' => data_get($response, 'data.path'),
                'generated_at' => now(), 'provider_response_json' => $response, 'failure_reason' => null,
            ])->save();
            $attempts->each(fn (ShipmentProviderAttempt $attempt) => $attempt->forceFill([
                'status' => 'succeeded',
                'response_json' => ['provider_path' => data_get($response, 'data.path')],
                'finished_at' => now(),
            ])->save());

            return $document->fresh('shipments');
        } catch (ConnectionException $exception) {
            $document->forceFill(['status' => 'ambiguous', 'failure_reason' => 'The label request result is unknown.'])->save();
            $attempts->each(fn (ShipmentProviderAttempt $attempt) => $attempt->forceFill([
                'status' => 'ambiguous', 'failure_reason' => $exception->getMessage(), 'finished_at' => now(),
            ])->save());
            throw $exception;
        } catch (\Throwable $exception) {
            $document->forceFill(['status' => 'failed', 'failure_reason' => $exception->getMessage()])->save();
            $attempts->each(fn (ShipmentProviderAttempt $attempt) => $attempt->forceFill([
                'status' => 'rejected', 'failure_reason' => $exception->getMessage(), 'finished_at' => now(),
            ])->save());
            throw $exception;
        }
    }
}
