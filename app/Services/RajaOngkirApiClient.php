<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RajaOngkirApiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.rajaongkir.api_key'));
    }

    public function get(string $uri, array $query = [], array $headers = []): Response
    {
        return $this->request($headers)->get($uri, $query);
    }

    public function post(string $uri, array $payload, array $headers = []): Response
    {
        return $this->request($headers)->asForm()->post($uri, $payload);
    }

    public function ensureSuccessful(Response $response, string $context): array
    {
        if ($response->failed()) {
            $message = Arr::get($response->json(), 'meta.message')
                ?? Arr::get($response->json(), 'message')
                ?? $response->body();

            throw new RuntimeException(sprintf(
                'RajaOngkir %s failed with status %d: %s',
                $context,
                $response->status(),
                (string) $message,
            ));
        }

        return $response->json() ?? [];
    }

    private function request(array $headers = []): PendingRequest
    {
        $apiKey = config('services.rajaongkir.api_key');

        if (! filled($apiKey)) {
            throw new RuntimeException('RajaOngkir API key is not configured.');
        }

        return Http::baseUrl(rtrim((string) config('services.rajaongkir.base_url'), '/'))
            ->acceptJson()
            ->withHeaders(array_merge([
                'key' => (string) $apiKey,
            ], $headers));
    }
}
