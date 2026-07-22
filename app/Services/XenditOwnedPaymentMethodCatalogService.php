<?php

namespace App\Services;

class XenditOwnedPaymentMethodCatalogService
{
    /**
     * @var array<string, array{label: string, family: string, runtime_class: string}>
     */
    private const EXACT_METHODS = [
        'QRIS' => [
            'label' => 'QRIS',
            'family' => 'QR Codes',
            'runtime_class' => 'local_render',
        ],
        'BNI_VIRTUAL_ACCOUNT' => [
            'label' => 'BNI Virtual Account',
            'family' => 'Virtual Accounts',
            'runtime_class' => 'local_render',
        ],
        'BRI_VIRTUAL_ACCOUNT' => [
            'label' => 'BRI Virtual Account',
            'family' => 'Virtual Accounts',
            'runtime_class' => 'local_render',
        ],
        'BSI_VIRTUAL_ACCOUNT' => [
            'label' => 'BSI Virtual Account',
            'family' => 'Virtual Accounts',
            'runtime_class' => 'local_render',
        ],
        'MANDIRI_VIRTUAL_ACCOUNT' => [
            'label' => 'Mandiri Virtual Account',
            'family' => 'Virtual Accounts',
            'runtime_class' => 'local_render',
        ],
        'PERMATA_VIRTUAL_ACCOUNT' => [
            'label' => 'Permata Virtual Account',
            'family' => 'Virtual Accounts',
            'runtime_class' => 'local_render',
        ],
        'BRI_DIRECT_DEBIT' => [
            'label' => 'BRI Direct Debit',
            'family' => 'Direct Debit',
            'runtime_class' => 'redirect',
        ],
        'DANA' => [
            'label' => 'DANA',
            'family' => 'E-wallets',
            'runtime_class' => 'redirect',
        ],
        'SHOPEEPAY' => [
            'label' => 'ShopeePay',
            'family' => 'E-wallets',
            'runtime_class' => 'redirect',
        ],
    ];

    /**
     * @return list<array{
     *     code: string,
     *     label: string,
     *     family: string,
     *     runtime_class: string,
     *     session_supported: bool,
     *     payment_request_supported: bool
     * }>
     */
    public function catalog(): array
    {
        $sessionCodes = $this->normalizeCodes(config('services.xendit.owned_session_allowed_payment_channels', []));
        $paymentRequestCodes = $this->normalizeCodes(config('services.xendit.owned_payment_request_channels', []));

        return array_values(array_map(function (string $code) use ($sessionCodes, $paymentRequestCodes): array {
            $metadata = $this->exactMetadataForCode($code);

            if ($metadata === null) {
                throw new \RuntimeException(sprintf('Unknown Xendit owned payment method code [%s].', $code));
            }

            return [
                'code' => $code,
                'label' => $metadata['label'],
                'family' => $metadata['family'],
                'runtime_class' => $metadata['runtime_class'],
                'session_supported' => in_array($code, $sessionCodes, true),
                'payment_request_supported' => in_array($code, $paymentRequestCodes, true),
            ];
        }, $this->configuredMethodCodes()));
    }

    /**
     * @return list<string>
     */
    public function methodCodes(): array
    {
        return array_values(array_map(
            static fn (array $method): string => $method['code'],
            $this->catalog(),
        ));
    }

    /**
     * @return array{code: string, label: string, family: string, runtime_class: string, session_supported: bool, payment_request_supported: bool}|null
     */
    public function method(string $code): ?array
    {
        $code = $this->normalizeCode($code);

        foreach ($this->catalog() as $method) {
            if ($method['code'] === $code) {
                return $method;
            }
        }

        return null;
    }

    /**
     * @return list<array{key: string, label: string, field: string}>
     */
    public function supportedPaymentMethodFamiliesWithPreferenceFields(): array
    {
        return [
            [
                'key' => 'virtual_accounts',
                'label' => 'Virtual Accounts',
                'field' => 'prefers_virtual_accounts',
            ],
            [
                'key' => 'direct_debit',
                'label' => 'Direct Debit',
                'field' => 'prefers_direct_debit',
            ],
            [
                'key' => 'e_wallets',
                'label' => 'E-wallets',
                'field' => 'prefers_e_wallets',
            ],
            [
                'key' => 'qr_codes',
                'label' => 'QR Codes',
                'field' => 'prefers_qr_codes',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function supportedPaymentMethodFamilies(): array
    {
        return array_values(array_map(
            static fn (array $family): string => $family['label'],
            $this->supportedPaymentMethodFamiliesWithPreferenceFields(),
        ));
    }

    /**
     * @return list<string>
     */
    public function supportedFamiliesForCatalog(): array
    {
        return array_values(array_unique(array_map(
            static fn (array $method): string => $method['family'],
            $this->catalog(),
        )));
    }

    public function supportsMethodCode(string $code): bool
    {
        return $this->method($code) !== null;
    }

    public function assertMethodCodeConfigured(string $code): string
    {
        $code = $this->normalizeCode($code);

        if ($code === '' || ! $this->supportsMethodCode($code)) {
            throw new \RuntimeException(sprintf('Unsupported Xendit owned payment method code [%s].', $code));
        }

        return $code;
    }

    /**
     * @return list<string>
     */
    public function configuredMethodCodes(): array
    {
        return $this->normalizeCodes(config('services.xendit.owned_payment_method_codes', []));
    }

    /**
     * @return array{label: string, family: string, runtime_class: string}|null
     */
    private function exactMetadataForCode(string $code): ?array
    {
        return self::EXACT_METHODS[$code] ?? null;
    }

    private function normalizeCode(string $code): string
    {
        return trim($code);
    }

    /**
     * @param  mixed  $codes
     * @return list<string>
     */
    private function normalizeCodes(mixed $codes): array
    {
        if (! is_array($codes)) {
            return [];
        }

        $normalized = [];

        foreach ($codes as $code) {
            if (! is_string($code)) {
                continue;
            }

            $code = trim($code);

            if ($code === '') {
                continue;
            }

            if (! in_array($code, $normalized, true)) {
                $normalized[] = $code;
            }
        }

        return $normalized;
    }
}
