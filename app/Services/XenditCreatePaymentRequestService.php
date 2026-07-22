<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\PaymentProviderAccount;
use Illuminate\Support\Carbon;

class XenditCreatePaymentRequestService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
        private readonly XenditOwnedPaymentRuntimeConfigService $runtimeConfigService,
        private readonly XenditOwnedPaymentTruthService $ownedPaymentTruthService,
    ) {
    }

    /**
     * @return array{
     *     provider_reference_id: string,
     *     provider_payment_request_id: string,
     *     xendit_for_user_id: string,
     *     xendit_split_rule_id: string,
     *     xendit_split_rule_registry_key: string,
     *     xendit_session_id: ?string,
     *     xendit_latest_payment_id: ?string,
     *     xendit_channel_code: string,
     *     commission_percent: string,
     *     xendit_capture_method: string,
     *     customer_instruction_mode: string,
     *     customer_instruction_payload_json: ?array<string, mixed>,
     *     gross_paid_amount: ?int,
     *     provider_checkout_url: ?string,
     *     payment_method_code: string,
     *     expires_at: ?Carbon,
     *     request_payload_json: array<string, mixed>,
     *     raw_response_json: array<string, mixed>
     * }
     */
    public function create(
        Order $order,
        PaymentIntent $paymentIntent,
        PaymentAttempt $paymentAttempt,
        PaymentProviderAccount $providerAccount,
        string $channelCode,
        array $runtimePricing = [],
    ): array {
        $this->runtimeConfigService->assertPaymentRequestChannelSupported($channelCode);

        $order->loadMissing(['items.product']);

        $splitRuleId = (string) ($runtimePricing['xendit_split_rule_id'] ?? '');
        $splitRuleRegistryKey = (string) ($runtimePricing['xendit_split_rule_registry_key'] ?? '');
        $commissionPercent = (string) ($runtimePricing['commission_percent'] ?? '');
        $forUserId = (string) $providerAccount->provider_account_id;
        $captureMethod = 'AUTOMATIC';
        $expiresAt = now()->addDay();
        $requestType = $this->requestType($channelCode);

        if ($splitRuleId === '' || $splitRuleRegistryKey === '' || $commissionPercent === '') {
            throw new \RuntimeException('Resolved runtime pricing is required before creating a Xendit payment request.');
        }

        $payload = [
            'reference_id' => 'payment-attempt-'.$paymentAttempt->id,
            'type' => $requestType,
            'country' => (string) config('services.xendit.country', 'ID'),
            'currency' => $paymentIntent->currency,
            'channel_code' => $channelCode,
            'request_amount' => (int) $paymentIntent->amount,
            'capture_method' => $captureMethod,
            'description' => 'Payment request for order '.$order->order_number,
            'customer' => [
                'reference_id' => 'store-customer-'.($paymentIntent->customer_id ?: 'guest-'.$order->id),
                'type' => 'INDIVIDUAL',
                'email' => $this->providerSafeEmail($order),
                'mobile_number' => $this->normalizePhoneForProvider($order->customer_phone_snapshot),
                'individual_detail' => [
                    'given_names' => $this->givenNames($order),
                    'surname' => $this->surname($order),
                ],
            ],
            'channel_properties' => $this->channelProperties($channelCode, $expiresAt),
            'metadata' => [
                'store_id' => $order->store_id,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'payment_intent_id' => $paymentIntent->id,
                'payment_attempt_id' => $paymentAttempt->id,
                'xendit_for_user_id' => $forUserId,
                'xendit_split_rule_id' => $splitRuleId,
                'xendit_split_rule_registry_key' => $splitRuleRegistryKey,
                'commission_percent' => $commissionPercent,
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
            ],
        ];

        $response = $this->xenditApiClient->post('/v3/payment_requests', $payload, $providerAccount, [
            'Idempotency-key' => 'payment-request-'.$paymentAttempt->id,
            'api-version' => (string) config('services.xendit.payment_request_api_version', '2024-11-11'),
            'with-split-rule' => $splitRuleId,
        ]);

        $data = $this->xenditApiClient->ensureSuccessful($response, 'payment request creation');
        $paymentRequestId = (string) ($data['payment_request_id'] ?? '');
        $localInstruction = $this->localInstructionPayload($channelCode, $data);
        $redirectUrl = $localInstruction === null ? $this->redirectUrl($data) : null;

        if ($paymentRequestId === '') {
            throw new \RuntimeException('Xendit payment request response was missing a payment request id.');
        }

        if ($localInstruction === null && $redirectUrl === null) {
            throw new \RuntimeException('Xendit payment request response did not include a supported local instruction payload or redirect URL.');
        }

        return [
            'provider_reference_id' => $paymentRequestId,
            'provider_payment_request_id' => $paymentRequestId,
            'xendit_for_user_id' => $forUserId,
            'xendit_split_rule_id' => $splitRuleId,
            'xendit_split_rule_registry_key' => $splitRuleRegistryKey,
            'xendit_session_id' => null,
            'xendit_latest_payment_id' => $data['latest_payment_id'] ?? null,
            'xendit_channel_code' => $channelCode,
            'commission_percent' => $commissionPercent,
            'xendit_capture_method' => $captureMethod,
            'customer_instruction_mode' => $localInstruction !== null
                ? PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION
                : PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT,
            'customer_instruction_payload_json' => $localInstruction,
            'gross_paid_amount' => null,
            'provider_checkout_url' => $redirectUrl,
            'payment_method_code' => PaymentAttempt::METHOD_XENDIT_PAYMENT_REQUEST,
            'expires_at' => isset($data['channel_properties']['expires_at'])
                ? Carbon::parse((string) $data['channel_properties']['expires_at'])
                : $expiresAt,
            'request_payload_json' => array_merge($payload, [
                'attempt_number' => $paymentAttempt->attempt_number,
                'xendit_capture_method' => $captureMethod,
            ]),
            'raw_response_json' => $data,
        ];
    }

    private function requestType(string $channelCode): string
    {
        return $channelCode === 'QRIS'
            ? 'PAY'
            : 'REUSABLE_PAYMENT_CODE';
    }

    /**
     * @return array<string, mixed>
     */
    private function channelProperties(string $channelCode, Carbon $expiresAt): array
    {
        return match ($channelCode) {
            'QRIS' => [
                'qr_string_type' => 'DYNAMIC',
            ],
            default => [
                'display_name' => $this->ownedPaymentTruthService->masterDisplayName(),
                'expires_at' => $expiresAt->toIso8601String(),
            ],
        };
    }

    /**
     * TODO: If later phases need a platform-controlled payment-request display
     * name, wire the explicit master/legal-name value here instead of guessing
     * or implying that the merchant business name will always be displayed.
     *
     * TODO: If a future Xendit QRIS payload requires more channel-specific
     * fields than the current bounded runtime provides, extend the QRIS request
     * payload only with verified provider requirements instead of guessing.
     */

    /**
     * @param  array<string, mixed>  $payload
     */
    private function redirectUrl(array $payload): ?string
    {
        foreach (($payload['actions'] ?? []) as $action) {
            if (! is_array($action)) {
                continue;
            }

            if (($action['type'] ?? null) === 'REDIRECT_CUSTOMER' && filled($action['value'] ?? null)) {
                return (string) $action['value'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function localInstructionPayload(string $channelCode, array $payload): ?array
    {
        foreach (($payload['actions'] ?? []) as $action) {
            if (! is_array($action) || ($action['type'] ?? null) !== 'PRESENT_TO_CUSTOMER') {
                continue;
            }

            $descriptor = (string) ($action['descriptor'] ?? '');
            $value = $action['value'] ?? null;

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            return match ($descriptor) {
                'QR_STRING' => [
                    'type' => 'qris',
                    'descriptor' => $descriptor,
                    'value' => $value,
                    'channel_code' => $channelCode,
                    'expires_at' => data_get($payload, 'channel_properties.expires_at'),
                ],
                'VIRTUAL_ACCOUNT_NUMBER' => [
                    'type' => 'virtual_account',
                    'descriptor' => $descriptor,
                    'value' => $value,
                    'channel_code' => $channelCode,
                    'expires_at' => data_get($payload, 'channel_properties.expires_at'),
                ],
                default => null,
            };
        }

        return null;
    }

    private function normalizePhoneForProvider(?string $phone): string
    {
        $phone = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($phone === '') {
            return '+620000000000';
        }

        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        if (! str_starts_with($phone, '62')) {
            $phone = '62'.$phone;
        }

        return '+'.$phone;
    }

    private function providerSafeEmail(Order $order): string
    {
        $email = strtolower(trim((string) $order->customer_email_snapshot));

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            return $email;
        }

        return sprintf('order-%d-store-%d@shopindy.local', $order->id, $order->store_id);
    }

    private function givenNames(Order $order): string
    {
        $name = trim((string) ($order->customer?->name ?? 'Shopindy Customer'));

        return explode(' ', $name)[0] ?: 'Shopindy';
    }

    private function surname(Order $order): string
    {
        $parts = preg_split('/\s+/', trim((string) ($order->customer?->name ?? 'Customer'))) ?: ['Customer'];

        return count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : end($parts);
    }
}
