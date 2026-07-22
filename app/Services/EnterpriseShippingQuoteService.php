<?php

namespace App\Services;

use App\Contracts\ManagedShippingGateway;
use App\Models\ShippingQuoteSnapshot;
use App\Models\Store;
use App\Models\StoreShippingSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EnterpriseShippingQuoteService
{
    public function __construct(private readonly ManagedShippingGateway $gateway) {}

    /** @param array<string,mixed> $cartSummary @param array<string,mixed> $destination @return array<string,mixed> */
    public function create(Store $store, StoreShippingSetting $settings, array $cartSummary, array $destination): array
    {
        if (! config('services.rajaongkir_delivery.enabled') || blank(config('services.rajaongkir_delivery.api_key'))
            || ! $settings->enterprise_delivery_enabled || blank($settings->delivery_origin_destination_id) || blank($settings->origin_email)) {
            throw ValidationException::withMessages(['shipping_destination_payload' => 'Managed delivery origin is not ready.']);
        }

        $missingMeasurements = collect($cartSummary['items'] ?? [])->contains(fn (array $item): bool => (int) ($item['weight_grams'] ?? 0) <= 0
            || (int) ($item['length_mm'] ?? 0) <= 0
            || (int) ($item['width_mm'] ?? 0) <= 0
            || (int) ($item['height_mm'] ?? 0) <= 0
        );

        if ($missingMeasurements) {
            throw ValidationException::withMessages(['cart' => 'Managed delivery requires weight and dimensions for every cart item.']);
        }

        $weight = (int) ($cartSummary['shipment_total_weight_grams'] ?? 0);
        $itemValue = (int) ($cartSummary['subtotal_amount'] ?? 0);
        $request = [
            'shipper_destination_id' => (int) $settings->delivery_origin_destination_id,
            'receiver_destination_id' => (int) ($destination['provider_destination_id'] ?? 0),
            'weight_grams' => $weight,
            'item_value_amount' => $itemValue,
        ];

        if ($settings->delivery_origin_latitude !== null && $settings->delivery_origin_longitude !== null) {
            $request['origin_pin_point'] = $settings->delivery_origin_latitude.','.$settings->delivery_origin_longitude;
        }

        if (filled($destination['pin_point'] ?? null)) {
            $request['destination_pin_point'] = (string) $destination['pin_point'];
        }

        $result = $this->gateway->calculate($request);

        if ($result['rates'] === []) {
            throw ValidationException::withMessages(['shipping_service_code' => 'No managed delivery services are available for this destination.']);
        }

        $settings->forceFill([
            'last_rate_tested_at' => now(),
            'last_rate_test_succeeded_at' => now(),
            'last_rate_test_error' => null,
            'last_rate_test_destination_json' => $destination,
            'last_rate_test_response_json' => $result['response'],
        ])->save();

        $quote = ShippingQuoteSnapshot::query()->create([
            'store_id' => $store->id,
            'quote_key' => (string) Str::uuid(),
            'provider_code' => 'rajaongkir_delivery',
            'provider_environment' => (string) config('services.rajaongkir_delivery.environment', 'sandbox'),
            'cart_fingerprint' => $this->cartFingerprint($cartSummary),
            'origin_payload_json' => $this->originSnapshot($settings),
            'destination_payload_json' => $destination,
            'package_payload_json' => ['weight_grams' => $weight],
            'item_value_amount' => $itemValue,
            'currency' => 'IDR',
            'rates_payload_json' => $result['rates'],
            'provider_request_json' => $result['request'],
            'provider_response_json' => $result['response'],
            'quoted_at' => now(),
            'expires_at' => now()->addMinutes((int) config('services.rajaongkir_delivery.quote_ttl_minutes', 10)),
        ]);

        return ['quote_key' => $quote->quote_key, 'destination' => $destination, 'rates' => $result['rates']];
    }

    /** @param array<string,mixed> $cartSummary @return array{destination:array<string,mixed>,selected_rate:array<string,mixed>,package:array<string,mixed>,quote:ShippingQuoteSnapshot} */
    public function resolve(Store $store, array $cartSummary, string $quoteKey, string $rateKey): array
    {
        return DB::transaction(function () use ($store, $cartSummary, $quoteKey, $rateKey): array {
            $quote = ShippingQuoteSnapshot::query()
                ->where('store_id', $store->id)
                ->where('quote_key', $quoteKey)
                ->lockForUpdate()
                ->first();

            if (! $quote instanceof ShippingQuoteSnapshot || ! $quote->isUsable() || $quote->cart_fingerprint !== $this->cartFingerprint($cartSummary)) {
                throw ValidationException::withMessages(['shipping_quote_key' => 'Shipping rates expired or the cart changed. Load shipping methods again.']);
            }

            $selected = collect($quote->rates_payload_json)->first(fn (array $rate): bool => hash_equals((string) ($rate['rate_key'] ?? ''), $rateKey));

            if (! is_array($selected)) {
                throw ValidationException::withMessages(['shipping_rate_key' => 'Select a valid managed delivery service.']);
            }

            $quote->forceFill(['consumed_at' => now()])->save();

            return [
                'destination' => $quote->destination_payload_json,
                'selected_rate' => $selected,
                'package' => $quote->package_payload_json,
                'quote' => $quote,
            ];
        });
    }

    /** @param array<string,mixed> $cartSummary */
    public function cartFingerprint(array $cartSummary): string
    {
        $lines = collect($cartSummary['items'] ?? [])->map(fn (array $item): array => [
            'variant_id' => (int) ($item['variant_id'] ?? 0),
            'quantity' => (int) ($item['quantity'] ?? 0),
            'price_amount' => (int) ($item['price_amount'] ?? 0),
            'weight_grams' => (int) ($item['weight_grams'] ?? 0),
            'length_mm' => (int) ($item['length_mm'] ?? 0),
            'width_mm' => (int) ($item['width_mm'] ?? 0),
            'height_mm' => (int) ($item['height_mm'] ?? 0),
        ])->sortBy('variant_id')->values()->all();

        return hash('sha256', json_encode([
            'lines' => $lines,
            'subtotal_amount' => (int) ($cartSummary['subtotal_amount'] ?? 0),
            'coupon_code' => $cartSummary['coupon_code'] ?? null,
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array<string,mixed> */
    private function originSnapshot(StoreShippingSetting $settings): array
    {
        return [
            'provider_destination_id' => $settings->delivery_origin_destination_id,
            'label' => $settings->delivery_origin_label,
            'latitude' => $settings->delivery_origin_latitude,
            'longitude' => $settings->delivery_origin_longitude,
            'contact_name' => $settings->origin_contact_name,
            'phone' => $settings->origin_phone,
            'email' => $settings->origin_email,
            'address_line_1' => $settings->origin_address_line_1,
            'address_line_2' => $settings->origin_address_line_2,
            'postal_code' => $settings->origin_postal_code,
            'raw_payload' => $settings->delivery_origin_payload_json,
        ];
    }
}
