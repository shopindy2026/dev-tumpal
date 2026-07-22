<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ResellerCampApiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.resellercamp.base_url'))
            && filled(config('services.resellercamp.reseller_id'))
            && filled(config('services.resellercamp.api_key'));
    }

    public function get(string $path, array $query = []): Response
    {
        return $this->request()->get($this->url($path), $query);
    }

    public function post(string $path, array $data = []): Response
    {
        return $this->request(form: true)->post($this->url($path), $data);
    }

    public function put(string $path, array $data = []): Response
    {
        return $this->request(form: true)->put($this->url($path), $data);
    }

    public function delete(string $path, array $query = []): Response
    {
        return $this->request()->send('DELETE', $this->url($path), [
            'query' => $query,
        ]);
    }

    public function ensureSuccessful(Response $response, string $action): array
    {
        if ($response->failed()) {
            $effectiveUri = $response->effectiveUri();

            throw new RuntimeException(sprintf(
                'ResellerCamp %s failed with status %d for %s: %s',
                $action,
                $response->status(),
                $effectiveUri !== null ? (string) $effectiveUri : 'unknown-uri',
                $response->body(),
            ));
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException(sprintf(
                'ResellerCamp %s returned an invalid JSON payload.',
                $action,
            ));
        }

        return $payload;
    }

    private function request(bool $form = false, array $headers = []): PendingRequest
    {
        $request = Http::baseUrl($this->baseUrl())
            ->withBasicAuth(
                (string) config('services.resellercamp.reseller_id'),
                (string) config('services.resellercamp.api_key'),
            )
            ->acceptJson()
            ->withHeaders($headers)
            ->timeout(15)
            ->connectTimeout(5)
            ->retry(2, 100, throw: false);

        return $form ? $request->asForm() : $request;
    }

    private function baseUrl(): string
    {
        $baseUrl = rtrim((string) config('services.resellercamp.base_url'), '/');

        if ($baseUrl === '') {
            throw new RuntimeException('ResellerCamp base URL is not configured.');
        }

        return $baseUrl;
    }

    private function url(string $path): string
    {
        return $this->baseUrl().'/'.ltrim($path, '/');
    }
}
