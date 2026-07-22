<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\PaymentProviderAccount;
use Illuminate\Support\Carbon;

class XenditCreatePaymentService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
        private readonly XenditOwnedPaymentRuntimeConfigService $runtimeConfigService,
    ) {
    }

    /**
     * @return array{
     *     provider_reference_id: string,
     *     provider_payment_request_id: ?string,
     *     xendit_for_user_id: string,
     *     xendit_split_rule_id: string,
     *     xendit_split_rule_registry_key: string,
     *     xendit_session_id: string,
     *     xendit_latest_payment_id: ?string,
     *     xendit_channel_code: ?string,
     *     commission_percent: string,
     *     xendit_capture_method: string,
     *     customer_instruction_mode: string,
     *     customer_instruction_payload_json: ?array<string, mixed>,
     *     gross_paid_amount: ?int,
     *     provider_checkout_url: string,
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
        ?string $channelCode = null,
        array $runtimePricing = [],
    ): array {
        $order->loadMissing(['items.product']);
        $splitRuleId = (string) ($runtimePricing['xendit_split_rule_id'] ?? '');
        $splitRuleRegistryKey = (string) ($runtimePricing['xendit_split_rule_registry_key'] ?? '');
        $commissionPercent = (string) ($runtimePricing['commission_percent'] ?? '');
        $forUserId = (string) $providerAccount->provider_account_id;
        $captureMethod = 'AUTOMATIC';
        $allowedPaymentChannels = $this->allowedPaymentChannels($channelCode);

        if ($splitRuleId === '' || $splitRuleRegistryKey === '' || $commissionPercent === '') {
            throw new \RuntimeException('Resolved runtime pricing is required before creating a Xendit payment session.');
        }

        $payload = [
            'reference_id' => 'payment-attempt-'.$paymentAttempt->id,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => (int) $paymentIntent->amount,
            'currency' => $paymentIntent->currency,
            'country' => (string) config('services.xendit.country', 'ID'),
            'customer' => [
                'reference_id' => $this->customerReferenceId($paymentIntent, $paymentAttempt),
                'type' => 'INDIVIDUAL',
                'email' => $this->providerSafeEmail($order),
                'mobile_number' => $this->normalizePhoneForProvider($order->customer_phone_snapshot),
                'individual_detail' => [
                    'given_names' => $this->givenNames($order),
                    'surname' => $this->surname($order),
                ],
            ],
            'items' => $order->items->map(fn ($item): array => [
                'reference_id' => 'order-item-'.$item->id,
                'name' => $item->title_snapshot,
                'description' => $item->variant_snapshot ?: $item->title_snapshot,
                'type' => 'PHYSICAL_PRODUCT',
                'category' => strtoupper((string) ($item->product?->product_type ?? 'OTHER')),
                'net_unit_amount' => (int) $item->unit_price_amount,
                'quantity' => (int) $item->quantity,
                'currency' => $paymentIntent->currency,
                'url' => $this->productUrl($order, $item->product?->slug),
            ])->values()->all(),
            'allowed_payment_channels' => $allowedPaymentChannels,
            'capture_method' => $captureMethod,
            'locale' => (string) config('services.xendit.session_locale', 'en'),
            'description' => 'Payment for order '.$order->order_number,
            'success_return_url' => $this->orderStatusUrl($order),
            'cancel_return_url' => $this->orderStatusUrl($order),
            'expires_at' => now()->addDay()->toIso8601String(),
            'metadata' => $this->stringMetadata([
                'store_id' => $order->store_id,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'payment_intent_id' => $paymentIntent->id,
                'payment_attempt_id' => $paymentAttempt->id,
                'xendit_for_user_id' => $forUserId,
                'xendit_split_rule_id' => $splitRuleId,
                'xendit_split_rule_registry_key' => $splitRuleRegistryKey,
                'commission_percent' => $commissionPercent,
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
            ]),
        ];

        $response = $this->xenditApiClient->post('/sessions', $payload, $providerAccount, [
            'Idempotency-key' => 'payment-attempt-'.$paymentAttempt->id,
            'with-split-rule' => $splitRuleId,
        ]);

        $data = $this->xenditApiClient->ensureSuccessful($response, 'payment session creation');
        $providerReferenceId = (string) ($data['payment_session_id'] ?? $data['id'] ?? '');
        $providerCheckoutUrl = (string) ($data['payment_link_url'] ?? '');

        if ($providerReferenceId === '' || $providerCheckoutUrl === '') {
            throw new \RuntimeException('Xendit payment session response was missing a session id or checkout URL.');
        }

        return [
            'provider_reference_id' => $providerReferenceId,
            'provider_payment_request_id' => $data['payment_request_id'] ?? null,
            'xendit_for_user_id' => $forUserId,
            'xendit_split_rule_id' => $splitRuleId,
            'xendit_split_rule_registry_key' => $splitRuleRegistryKey,
            'xendit_session_id' => $providerReferenceId,
            'xendit_latest_payment_id' => $data['payment_id'] ?? null,
            'xendit_channel_code' => $channelCode,
            'commission_percent' => $commissionPercent,
            'xendit_capture_method' => $captureMethod,
            'customer_instruction_mode' => PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT,
            'customer_instruction_payload_json' => null,
            'gross_paid_amount' => null,
            'provider_checkout_url' => $providerCheckoutUrl,
            'payment_method_code' => PaymentAttempt::METHOD_XENDIT_PAYMENT_LINK,
            'expires_at' => isset($data['expires_at']) ? Carbon::parse((string) $data['expires_at']) : null,
            'request_payload_json' => array_merge($payload, [
                'order_number' => $order->order_number,
                'attempt_number' => $paymentAttempt->attempt_number,
                'xendit_capture_method' => $captureMethod,
            ]),
            'raw_response_json' => $data,
        ];
    }

    /**
     * @return list<string>
     */
    private function allowedPaymentChannels(?string $channelCode): array
    {
        if (! is_string($channelCode) || trim($channelCode) === '') {
            return $this->runtimeConfigService->sessionAllowedPaymentChannels();
        }

        $channelCode = trim($channelCode);
        $this->runtimeConfigService->assertSessionChannelSupported($channelCode);

        return [$channelCode];
    }

    private function orderStatusUrl(Order $order): string
    {
        $hostname = (string) $order->store->domains()->where('is_primary', true)->value('hostname');

        return sprintf('https://%s/orders/%s', $hostname, $order->order_number);
    }

    private function productUrl(Order $order, ?string $slug): string
    {
        $hostname = (string) $order->store->domains()->where('is_primary', true)->value('hostname');

        if ($slug === null || $slug === '') {
            return sprintf('https://%s/collections', $hostname);
        }

        return sprintf('https://%s/products/%s', $hostname, $slug);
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

    private function customerReferenceId(PaymentIntent $paymentIntent, PaymentAttempt $paymentAttempt): string
    {
        $customerId = $paymentIntent->customer_id;

        if ($customerId !== null) {
            return sprintf('customer-%s-attempt-%s', $customerId, $paymentAttempt->id);
        }

        return sprintf('guest-attempt-%s', $paymentAttempt->id);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    private function stringMetadata(array $metadata): array
    {
        return collect($metadata)
            ->map(fn (mixed $value): string => (string) $value)
            ->all();
    }
}
