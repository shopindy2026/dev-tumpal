<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\PaymentProviderAccount;
use Illuminate\Support\Facades\DB;

class CreatePaymentAttemptService
{
    private const LOCAL_FAKE_PROVIDER_CODE = 'local_fake';

    private const LOCAL_FAKE_PAYMENT_METHOD = 'local_fake_pending';

    public function __construct(
        private readonly XenditCreatePaymentService $xenditCreatePaymentService,
        private readonly XenditCreatePaymentRequestService $xenditCreatePaymentRequestService,
        private readonly SubscriptionPlanPaymentMethodRateService $subscriptionPlanPaymentMethodRateService,
        private readonly XenditSplitRuleRegistryService $xenditSplitRuleRegistryService,
    ) {
    }

    /**
     * @param  array{runtime_flow?: string, channel_code?: string|null}  $options
     */
    public function create(
        Order $order,
        PaymentIntent $paymentIntent,
        PaymentProviderAccount $providerAccount,
        ?string $paymentMethodCode = null,
        array $options = [],
    ): PaymentAttempt
    {
        return DB::transaction(function () use ($order, $paymentIntent, $providerAccount, $paymentMethodCode, $options): PaymentAttempt {
            $selectedChannelCode = $this->selectedChannelCode($options);
            $placeholderInstructionMode = $this->placeholderCustomerInstructionMode($options);

            PaymentAttempt::query()
                ->where('payment_intent_id', $paymentIntent->id)
                ->where('status', PaymentAttempt::STATUS_PENDING)
                ->update([
                    'status' => PaymentAttempt::STATUS_SUPERSEDED,
                    'updated_at' => now(),
                ]);

            $attemptNumber = ((int) PaymentAttempt::query()
                ->where('payment_intent_id', $paymentIntent->id)
                ->max('attempt_number')) + 1;

            $attempt = PaymentAttempt::query()->create([
                'payment_intent_id' => $paymentIntent->id,
                'payment_provider_account_id' => $providerAccount->id,
                'attempt_number' => $attemptNumber,
                'provider_code' => $providerAccount->provider_code,
                'payment_method_code' => $paymentMethodCode,
                'provider_reference_id' => null,
                'provider_payment_request_id' => null,
                'xendit_for_user_id' => null,
                'xendit_split_rule_id' => null,
                'xendit_session_id' => null,
                'xendit_latest_payment_id' => null,
                'xendit_channel_code' => $selectedChannelCode,
                'xendit_capture_method' => null,
                'customer_instruction_mode' => $placeholderInstructionMode,
                'customer_instruction_payload_json' => null,
                'provider_checkout_url' => null,
                'status' => PaymentAttempt::STATUS_PENDING,
                'requested_amount' => $paymentIntent->amount,
                'gross_paid_amount' => null,
                'currency' => $paymentIntent->currency,
                'expires_at' => null,
                'paid_at' => null,
                'expired_at' => null,
                'failed_at' => null,
                'request_payload_json' => null,
                'raw_response_json' => null,
            ]);

            if ($this->isLocalFakeMode()) {
                $attempt->forceFill([
                    'provider_code' => self::LOCAL_FAKE_PROVIDER_CODE,
                    'payment_method_code' => $paymentMethodCode ?: self::LOCAL_FAKE_PAYMENT_METHOD,
                    'provider_reference_id' => 'local-fake-attempt-'.$attempt->id,
                    'provider_payment_request_id' => 'local-fake-request-'.$attempt->id,
                    'xendit_capture_method' => 'AUTOMATIC',
                    'provider_checkout_url' => null,
                    'expires_at' => now()->addDay(),
                    'request_payload_json' => [
                        'mode' => 'local_fake',
                        'provider_code' => self::LOCAL_FAKE_PROVIDER_CODE,
                        'source_provider_code' => $providerAccount->provider_code,
                        'runtime_flow' => $options['runtime_flow'] ?? null,
                        'selected_channel_code' => $selectedChannelCode,
                        'message' => 'Local development fake payment mode is enabled. Real provider payment creation was skipped.',
                    ],
                    'raw_response_json' => [
                        'local_fake' => true,
                        'status' => 'pending',
                    ],
                ])->save();

                $paymentIntent->forceFill([
                    'status' => PaymentIntent::STATUS_PAYMENT_PENDING,
                    'expires_at' => $attempt->expires_at,
                ])->save();

                return $attempt->fresh();
            }

            if (! $providerAccount->isPaymentsEnabled()) {
                $attempt->forceFill([
                    'payment_method_code' => $paymentMethodCode ?: 'xendit_pending_setup',
                    'request_payload_json' => [
                        'mode' => 'provider_onboarding_deferred',
                        'provider_code' => $providerAccount->provider_code,
                        'provider_account_status' => $providerAccount->status,
                        'provider_status' => $providerAccount->provider_status,
                        'verification_status' => $providerAccount->verification_status,
                        'payments_enabled' => (bool) $providerAccount->payments_enabled,
                        'runtime_flow' => $options['runtime_flow'] ?? null,
                        'selected_channel_code' => $selectedChannelCode,
                        'message' => 'Real provider account provisioning is deferred until merchant payments onboarding is completed.',
                    ],
                    'raw_response_json' => [
                        'placeholder' => true,
                        'reason' => 'provider_account_not_onboarded',
                    ],
                ])->save();

                $paymentIntent->forceFill([
                    'status' => PaymentIntent::STATUS_PAYMENT_PENDING,
                    'expires_at' => null,
                ])->save();

                return $attempt->fresh();
            }

            $runtimeFlow = (string) ($options['runtime_flow'] ?? PaymentAttempt::RUNTIME_FLOW_SESSION);
            $runtimePricing = $this->resolveRuntimePricing($order, $paymentIntent, $selectedChannelCode);

            $providerPayment = $this->createProviderPayment(
                $runtimeFlow,
                $order,
                $paymentIntent,
                $attempt,
                $providerAccount,
                $options,
                $runtimePricing,
            );

            $attempt->forceFill([
                'payment_method_code' => $paymentMethodCode ?: $providerPayment['payment_method_code'],
                'provider_reference_id' => $providerPayment['provider_reference_id'],
                'provider_payment_request_id' => $providerPayment['provider_payment_request_id'],
                'xendit_for_user_id' => $providerPayment['xendit_for_user_id'] ?? null,
                'xendit_split_rule_id' => $providerPayment['xendit_split_rule_id'] ?? null,
                'xendit_session_id' => $providerPayment['xendit_session_id'] ?? null,
                'xendit_latest_payment_id' => $providerPayment['xendit_latest_payment_id'] ?? null,
                'xendit_channel_code' => $providerPayment['xendit_channel_code'] ?? null,
                'commission_percent' => $providerPayment['commission_percent'] ?? null,
                'xendit_capture_method' => $providerPayment['xendit_capture_method'] ?? null,
                'xendit_split_rule_registry_key' => $providerPayment['xendit_split_rule_registry_key'] ?? null,
                'customer_instruction_mode' => $providerPayment['customer_instruction_mode'] ?? null,
                'customer_instruction_payload_json' => $providerPayment['customer_instruction_payload_json'] ?? null,
                'provider_checkout_url' => $providerPayment['provider_checkout_url'],
                'expires_at' => $providerPayment['expires_at'],
                'gross_paid_amount' => $providerPayment['gross_paid_amount'] ?? null,
                'request_payload_json' => $providerPayment['request_payload_json'],
                'raw_response_json' => $providerPayment['raw_response_json'],
            ])->save();

            $paymentIntent->forceFill([
                'status' => PaymentIntent::STATUS_PAYMENT_PENDING,
                'expires_at' => $attempt->expires_at,
            ])->save();

            return $attempt->fresh();
        });
    }

    private function isLocalFakeMode(): bool
    {
        return app()->environment(['local', 'testing', 'development'])
            && config('payments.provider_mode', 'xendit') === self::LOCAL_FAKE_PROVIDER_CODE;
    }

    /**
     * @param  array{runtime_flow?: string, channel_code?: string|null}  $options
     */
    private function selectedChannelCode(array $options): ?string
    {
        $channelCode = $options['channel_code'] ?? null;

        if (! is_string($channelCode) || trim($channelCode) === '') {
            return null;
        }

        return trim($channelCode);
    }

    /**
     * @param  array{runtime_flow?: string, channel_code?: string|null}  $options
     */
    private function placeholderCustomerInstructionMode(array $options): ?string
    {
        return match ((string) ($options['runtime_flow'] ?? '')) {
            PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST => PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION,
            PaymentAttempt::RUNTIME_FLOW_SESSION => PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT,
            default => null,
        };
    }

    /**
     * @param  array{runtime_flow?: string, channel_code?: string|null}  $options
     * @param  array{commission_percent: string, xendit_split_rule_id: string, xendit_split_rule_registry_key: string}  $runtimePricing
     * @return array<string, mixed>
     */
    private function createProviderPayment(
        string $runtimeFlow,
        Order $order,
        PaymentIntent $paymentIntent,
        PaymentAttempt $attempt,
        PaymentProviderAccount $providerAccount,
        array $options,
        array $runtimePricing,
    ): array {
        $channelCode = is_string($options['channel_code'] ?? null) ? $options['channel_code'] : null;

        if ($runtimeFlow !== PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST) {
            return $this->xenditCreatePaymentService->create(
                $order,
                $paymentIntent,
                $attempt,
                $providerAccount,
                $channelCode,
                $runtimePricing,
            );
        }

        try {
            return $this->xenditCreatePaymentRequestService->create(
                $order,
                $paymentIntent,
                $attempt,
                $providerAccount,
                (string) ($channelCode ?? ''),
                $runtimePricing,
            );
        } catch (\RuntimeException $exception) {
            if (! $this->shouldFallbackPaymentRequestToSession((string) ($channelCode ?? ''), $exception)) {
                throw $exception;
            }

            return $this->xenditCreatePaymentService->create(
                $order,
                $paymentIntent,
                $attempt,
                $providerAccount,
                $channelCode,
                $runtimePricing,
            );
        }
    }

    /**
     * @return array{commission_percent: string, xendit_split_rule_id: string, xendit_split_rule_registry_key: string}
     */
    private function resolveRuntimePricing(Order $order, PaymentIntent $paymentIntent, ?string $selectedChannelCode): array
    {
        if (! is_string($selectedChannelCode) || trim($selectedChannelCode) === '') {
            throw new \RuntimeException('A selected payment method channel is required before creating a live provider payment attempt.');
        }

        $selectedChannelCode = trim($selectedChannelCode);
        $commissionPercent = $this->subscriptionPlanPaymentMethodRateService
            ->commissionPercentForStoreAndMethod($order->store, $selectedChannelCode);
        $splitRule = $this->xenditSplitRuleRegistryService->requireReady(
            $selectedChannelCode,
            $commissionPercent,
            $paymentIntent->currency,
        );

        return [
            'commission_percent' => $commissionPercent,
            'xendit_split_rule_id' => (string) $splitRule->provider_split_rule_id,
            'xendit_split_rule_registry_key' => $this->xenditSplitRuleRegistryService->registryKey(
                $selectedChannelCode,
                $commissionPercent,
                $paymentIntent->currency,
                (string) $splitRule->destination_mode,
            ),
        ];
    }

    private function shouldFallbackPaymentRequestToSession(string $channelCode, \RuntimeException $exception): bool
    {
        $channelCode = trim($channelCode);

        if ($channelCode === '' || ! str_ends_with($channelCode, '_VIRTUAL_ACCOUNT')) {
            return false;
        }

        $message = $exception->getMessage();

        foreach ([500, 502, 503, 504] as $statusCode) {
            if (str_contains($message, sprintf('Xendit payment request creation failed with status %d', $statusCode))) {
                return true;
            }
        }

        return false;
    }
}
