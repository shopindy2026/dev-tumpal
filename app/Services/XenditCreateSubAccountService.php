<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Str;

class XenditCreateSubAccountService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {
    }

    /**
     * @return array{provider_account_id: string, metadata_json: array<string, mixed>, provider_payload: array<string, mixed>}
     */
    public function create(Store $store, ?string $businessName = null, ?string $email = null): array
    {
        $normalizedBusinessName = trim((string) ($businessName ?: $store->name));
        $normalizedEmail = strtolower(trim((string) ($email ?: $store->contact_email ?: sprintf('payments+store-%d@example.invalid', $store->id))));

        $payload = [
            'email' => $normalizedEmail,
            'type' => (string) config('services.xendit.subaccount_type', 'OWNED'),
            'public_profile' => [
                'business_name' => Str::limit($normalizedBusinessName, 80, ''),
            ],
            'metadata' => [
                'store_id' => $store->id,
                'store_handle' => $store->handle,
            ],
        ];

        $response = $this->xenditApiClient->post('/v2/accounts', $payload, null, [
            'Idempotency-key' => 'store-subaccount-'.$store->id,
        ]);

        $data = $this->xenditApiClient->ensureSuccessful($response, 'sub-account creation');
        $providerAccountId = (string) ($data['id'] ?? '');

        if ($providerAccountId === '') {
            throw new \RuntimeException('Xendit sub-account creation did not return an account id.');
        }

        return [
            'provider_account_id' => $providerAccountId,
            'metadata_json' => [
                'submitted_business_name' => $normalizedBusinessName,
                'submitted_email' => $normalizedEmail,
                'request' => $payload,
                'response' => $data,
            ],
            'provider_payload' => $data,
        ];
    }
}
