<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RajaOngkirEnterpriseApiClient
{
    public function isConfigured(): bool
    {
        return (bool) config('services.rajaongkir_delivery.enabled')
            && filled(config('services.rajaongkir_delivery.api_key'));
    }

    /** @param array<string, mixed> $query @return array<string, mixed> */
    public function get(string $uri, array $query = []): array
    {
        return $this->ensureSuccessful($this->request()->get($uri, $query), $uri);
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function post(string $uri, array $payload = [], array $query = []): array
    {
        return $this->ensureSuccessful($this->request()->post($this->uriWithQuery($uri, $query), $payload), $uri);
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function put(string $uri, array $payload = []): array
    {
        return $this->ensureSuccessful($this->request()->put($uri, $payload), $uri);
    }

    private function request(): PendingRequest
    {
        $apiKey = config('services.rajaongkir_delivery.api_key');

        if (! filled($apiKey)) {
            throw new RuntimeException('RajaOngkir Enterprise Delivery API key is not configured.');
        }

        return Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->asJson()
            ->connectTimeout((int) config('services.rajaongkir_delivery.connect_timeout_seconds', 5))
            ->timeout((int) config('services.rajaongkir_delivery.timeout_seconds', 20))
            ->withHeaders(['x-api-key' => (string) $apiKey]);
    }

    /** @return array<string, mixed> */
    private function ensureSuccessful(Response $response, string $context): array
    {
        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];
        $metaStatus = strtolower((string) Arr::get($payload, 'meta.status', ''));

        if ($response->failed() || in_array($metaStatus, ['failed', 'error'], true)) {
            $message = Arr::get($payload, 'meta.message')
                ?? Arr::get($payload, 'message')
                ?? 'Provider request failed.';

            throw new RuntimeException(sprintf('RajaOngkir Enterprise %s failed: %s', $context, (string) $message));
        }

        return $payload;
    }

    private function baseUrl(): string
    {
        $environment = (string) config('services.rajaongkir_delivery.environment', 'sandbox');
        $key = $environment === 'production' ? 'production_base_url' : 'sandbox_base_url';

        return rtrim((string) config('services.rajaongkir_delivery.'.$key), '/');
    }

    /** @param array<string, mixed> $query */
    private function uriWithQuery(string $uri, array $query): string
    {
        if ($query === []) {
            return $uri;
        }

        return $uri.'?'.http_build_query($query);
    }
}
