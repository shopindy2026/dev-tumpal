<?php

namespace App\Services;

use App\Contracts\ManagedShippingGateway;
use App\Models\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EnterpriseShippingDestinationService
{
    public function __construct(private readonly ManagedShippingGateway $gateway) {}

    /** @return list<array<string, mixed>> */
    public function search(Store $store, string $sessionId, string $query): array
    {
        return collect($this->gateway->searchDestinations($query))
            ->map(function (array $destination) use ($store, $sessionId): array {
                $token = (string) Str::uuid();
                Cache::put($this->cacheKey($store, $sessionId, $token), $destination, now()->addMinutes(20));

                return [...$destination, 'destination_token' => $token];
            })
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    public function resolve(Store $store, string $sessionId, string $token): array
    {
        $destination = Cache::get($this->cacheKey($store, $sessionId, $token));

        if (! is_array($destination)) {
            throw ValidationException::withMessages([
                'shipping_destination_payload' => 'The selected destination expired. Search and select it again.',
            ]);
        }

        return $destination;
    }

    private function cacheKey(Store $store, string $sessionId, string $token): string
    {
        return sprintf('enterprise-shipping-destination:%d:%s:%s', $store->id, hash('sha256', $sessionId), $token);
    }
}
