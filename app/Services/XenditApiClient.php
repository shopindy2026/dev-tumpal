<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class XenditApiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.xendit.secret_key'));
    }

    public function post(string $uri, array $payload, PaymentProviderAccount|string|null $providerAccount = null, array $headers = []): Response
    {
        return $this->request($providerAccount, $headers)->post($this->normalizeUri($uri), $payload);
    }

    public function get(string $uri, PaymentProviderAccount|string|null $providerAccount = null, array $query = [], array $headers = []): Response
    {
        return $this->request($providerAccount, $headers)->get($this->normalizeUri($uri), $query);
    }

    public function request(PaymentProviderAccount|string|null $providerAccount = null, array $headers = []): PendingRequest
    {
        $secretKey = config('services.xendit.secret_key');

        if (! filled($secretKey)) {
            throw new RuntimeException('Xendit secret key is not configured.');
        }

        $pendingRequest = Http::baseUrl(rtrim((string) config('services.xendit.base_url'), '/'))
            ->withBasicAuth((string) $secretKey, '')
            ->acceptJson()
            ->asJson()
            ->withHeaders($headers);

        $providerAccountId = match (true) {
            $providerAccount instanceof PaymentProviderAccount => $providerAccount->provider_account_id,
            is_string($providerAccount) => $providerAccount,
            default => null,
        };

        if ($providerAccountId !== null && $providerAccountId !== '') {
            $pendingRequest = $pendingRequest->withHeaders([
                'for-user-id' => $providerAccountId,
            ]);
        }

        return $pendingRequest;
    }

    public function ensureSuccessful(Response $response, string $context): array
    {
        if ($response->failed()) {
            $effectiveUri = $response->effectiveUri();

            throw new RuntimeException(sprintf(
                'Xendit %s failed with status %d for %s: %s',
                $context,
                $response->status(),
                $effectiveUri !== null ? (string) $effectiveUri : 'unknown-uri',
                $response->body(),
            ));
        }

        return $response->json() ?? [];
    }

    private function normalizeUri(string $uri): string
    {
        return ltrim($uri, '/');
    }
}
