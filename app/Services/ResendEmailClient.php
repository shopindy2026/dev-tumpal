<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;

class ResendEmailClient
{
    public function __construct(
        private readonly HttpFactory $http,
    ) {}

    /**
     * @param  array{from:string,to:list<string>,subject:string,html?:string,text?:string,reply_to?:string,tags?:list<array{name:string,value:string}>}  $payload
     * @return array{provider_message_id:string|null,transport:string,provider:string}
     */
    public function send(array $payload, ?string $idempotencyKey = null): array
    {
        $apiKey = (string) config('services.resend.key');
        $baseUrl = rtrim((string) config('services.resend.base_url', 'https://api.resend.com'), '/');

        if ($apiKey === '') {
            throw new RuntimeException('Resend email is not configured.');
        }

        $request = $this->http
            ->acceptJson()
            ->asJson()
            ->baseUrl($baseUrl)
            ->withToken($apiKey)
            ->timeout(10)
            ->connectTimeout(3);

        if (filled($idempotencyKey)) {
            $request = $request->withHeaders([
                'Idempotency-Key' => $idempotencyKey,
            ]);
        }

        $response = $request->post('/emails', $payload);

        if ($response->failed()) {
            throw new RuntimeException(sprintf(
                'Resend email failed with status %d: %s',
                $response->status(),
                $response->body(),
            ));
        }

        $messageId = data_get($response->json(), 'id');

        return [
            'provider_message_id' => is_string($messageId) ? $messageId : null,
            'transport' => 'resend',
            'provider' => 'resend',
        ];
    }
}
