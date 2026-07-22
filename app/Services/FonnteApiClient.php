<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FonnteApiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.fonnte.token'));
    }

    public function sendMessage(string $target, string $message): array
    {
        $response = $this->request()->post('/send', [
            'target' => $target,
            'message' => $message,
            'countryCode' => '0',
            'connectOnly' => true,
        ]);

        return $this->ensureSuccessful($response);
    }

    public function request(): PendingRequest
    {
        $token = config('services.fonnte.token');

        if (! filled($token)) {
            throw new RuntimeException('Fonnte token is not configured.');
        }

        return Http::baseUrl(rtrim((string) config('services.fonnte.base_url', 'https://api.fonnte.com'), '/'))
            ->acceptJson()
            ->asForm()
            ->withHeaders([
                'Authorization' => (string) $token,
            ]);
    }

    public function ensureSuccessful(Response $response): array
    {
        if ($response->failed()) {
            throw new RuntimeException(sprintf('Fonnte send failed with status %d: %s', $response->status(), $response->body()));
        }

        $data = $response->json() ?? [];
        $status = $data['status'] ?? $data['Status'] ?? null;

        if ($status === false) {
            throw new RuntimeException((string) ($data['reason'] ?? $data['detail'] ?? 'Fonnte send failed.'));
        }

        return $data;
    }
}
