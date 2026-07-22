<?php

namespace App\Services;

class EnterpriseCourierCapabilityService
{
    /** @var array<string, string> */
    private const COURIERS = [
        'JNE' => 'jne',
        'IDEXPRESS' => 'idexpress',
        'IDE' => 'idexpress',
        'SICEPAT' => 'sicepat',
        'J&T' => 'jnt',
        'JNT' => 'jnt',
        'NINJA' => 'ninja',
    ];

    public function normalize(string $providerName): ?string
    {
        $normalized = strtoupper(preg_replace('/\s+/', '', trim($providerName)) ?? '');

        return self::COURIERS[$normalized] ?? null;
    }

    public function isApproved(string $providerName): bool
    {
        $code = $this->normalize($providerName);

        return $code !== null
            && in_array($code, config('services.rajaongkir_delivery.approved_couriers', []), true);
    }
}
