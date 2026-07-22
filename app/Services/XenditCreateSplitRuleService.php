<?php

namespace App\Services;

use App\Models\XenditSplitRule;
use Illuminate\Support\Str;

class XenditCreateSplitRuleService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {
    }

    /**
     * @return array{provider_split_rule_id: string, request_payload_json: array<string, mixed>, raw_response_json: array<string, mixed>}
     */
    public function create(
        string $methodCode,
        string $commissionPercent,
        string $currency = XenditSplitRuleRegistryService::DEFAULT_CURRENCY,
        string $destinationMode = XenditSplitRule::DESTINATION_MODE_PLATFORM,
    ): array {
        $normalizedMethodCode = trim($methodCode);
        $normalizedCommissionPercent = number_format((float) $commissionPercent, 2, '.', '');
        $normalizedCurrency = strtoupper(trim($currency)) ?: XenditSplitRuleRegistryService::DEFAULT_CURRENCY;
        $normalizedDestinationMode = trim($destinationMode) ?: XenditSplitRule::DESTINATION_MODE_PLATFORM;
        $methodLabel = $this->normalizedMethodLabel($normalizedMethodCode);
        $commissionLabel = $this->normalizedCommissionLabel($normalizedCommissionPercent);

        $payload = [
            'name' => sprintf(
                'Shopindy %s %s',
                $methodLabel,
                $commissionLabel,
            ),
            'description' => sprintf(
                'Shopindy %s commission for %s',
                $commissionLabel,
                $methodLabel,
            ),
            'routes' => [
                $this->routePayload(
                    $normalizedMethodCode,
                    $normalizedCommissionPercent,
                    $normalizedCurrency,
                    $normalizedDestinationMode,
                ),
            ],
            'metadata' => [
                'method_code' => $normalizedMethodCode,
                'commission_percent' => $normalizedCommissionPercent,
                'currency' => $normalizedCurrency,
                'destination_mode' => $normalizedDestinationMode,
            ],
        ];

        $response = $this->xenditApiClient->post('/split_rules', $payload);
        $data = $this->xenditApiClient->ensureSuccessful($response, 'split rule creation');
        $providerSplitRuleId = (string) ($data['id'] ?? '');

        if ($providerSplitRuleId === '') {
            throw new \RuntimeException('Xendit split rule creation did not return a split rule id.');
        }

        return [
            'provider_split_rule_id' => $providerSplitRuleId,
            'request_payload_json' => $payload,
            'raw_response_json' => $data,
        ];
    }

    /**
     * @return array{percent_amount: float, currency: string, reference_id: string, destination_account_id: string}
     */
    private function routePayload(
        string $methodCode,
        string $commissionPercent,
        string $currency,
        string $destinationMode,
    ): array {
        $route = [
            'percent_amount' => (float) $commissionPercent,
            'currency' => $currency,
            'reference_id' => $this->routeReferenceId($methodCode, $commissionPercent, $currency),
        ];

        if ($destinationMode === XenditSplitRule::DESTINATION_MODE_PLATFORM) {
            $destinationAccountId = trim((string) config('services.xendit.platform_destination_account_id', ''));

            if ($destinationAccountId === '') {
                throw new \RuntimeException(
                    'Xendit platform destination account id is not configured. Set XENDIT_PLATFORM_DESTINATION_ACCOUNT_ID before syncing split rules.',
                );
            }

            $route['destination_account_id'] = $destinationAccountId;

            return $route;
        }

        throw new \RuntimeException(sprintf(
            'Unsupported Xendit split-rule destination mode [%s] without an explicit destination account id mapping.',
            $destinationMode,
        ));
    }

    private function normalizedMethodLabel(string $methodCode): string
    {
        return preg_replace('/\s+/', ' ', str_replace('_', ' ', trim($methodCode))) ?: 'Unknown Method';
    }

    private function normalizedCommissionLabel(string $commissionPercent): string
    {
        $trimmed = rtrim(rtrim($commissionPercent, '0'), '.');

        return sprintf('%s Percent', $trimmed !== '' ? $trimmed : '0');
    }

    private function routeReferenceId(string $methodCode, string $commissionPercent, string $currency): string
    {
        return Str::lower(sprintf(
            'shopindy-%s-%s-%s',
            str_replace('_', '-', trim($methodCode)),
            str_replace('.', '', $commissionPercent),
            trim($currency),
        ));
    }
}
