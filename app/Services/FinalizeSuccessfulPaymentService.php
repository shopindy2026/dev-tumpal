<?php

namespace App\Services;

use App\Models\MerchantWallet;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\ProductVariant;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinalizeSuccessfulPaymentService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly FeeCalculationService $feeCalculationService,
        private readonly WalletPostingService $walletPostingService,
        private readonly ProjectOrderPaymentStatusService $projectOrderPaymentStatusService,
        private readonly EnqueueNotificationOutboxService $enqueueNotificationOutboxService,
        private readonly StockMovementRecorder $stockMovementRecorder,
    ) {}

    public function finalize(PaymentAttempt $paymentAttempt, array $providerPayload = []): ?Transaction
    {
        return DB::transaction(function () use ($paymentAttempt, $providerPayload): ?Transaction {
            /** @var PaymentAttempt|null $lockedAttempt */
            $lockedAttempt = PaymentAttempt::query()->whereKey($paymentAttempt->id)->lockForUpdate()->first();

            if ($lockedAttempt === null) {
                return null;
            }

            $existingTransaction = Transaction::query()->where('payment_attempt_id', $lockedAttempt->id)->first();

            if ($existingTransaction !== null) {
                return $existingTransaction;
            }

            /** @var PaymentIntent $paymentIntent */
            $paymentIntent = PaymentIntent::query()->whereKey($lockedAttempt->payment_intent_id)->lockForUpdate()->firstOrFail();
            /** @var Order $order */
            $order = Order::query()->whereKey($paymentIntent->order_id)->lockForUpdate()->firstOrFail();

            $defaults = $this->paymentCoreDefaultsService->ensureForStore($order->store);
            $feeProfile = $defaults['fee_profile'];
            $walletPolicy = $defaults['wallet_policy'];
            /** @var MerchantWallet $merchantWallet */
            $merchantWallet = MerchantWallet::query()->whereKey($defaults['merchant_wallet']->id)->lockForUpdate()->firstOrFail();
            $grossPaidAmount = (int) ($providerPayload['gross_paid_amount']
                ?? $lockedAttempt->gross_paid_amount
                ?? $lockedAttempt->requested_amount);
            $processorFeeAmount = $this->resolveProcessorFeeAmount($providerPayload, $lockedAttempt);
            $commissionPercent = $this->resolveCommissionPercent($providerPayload, $lockedAttempt)
                ?? number_format(((float) ($feeProfile->percentage_fee_bps ?? 0)) / 100, 2, '.', '');

            if ($lockedAttempt->status === PaymentAttempt::STATUS_SUPERSEDED && $walletPolicy->requires_manual_review_on_stale_paid_attempt) {
                $lockedAttempt->forceFill([
                    'status' => PaymentAttempt::STATUS_MANUAL_REVIEW,
                    'raw_response_json' => array_merge($lockedAttempt->raw_response_json ?? [], [
                        'manual_review_reason' => 'Superseded attempt reported paid after a newer payment path existed.',
                        'provider_payload' => $providerPayload,
                    ]),
                ])->save();

                return null;
            }

            $feeSnapshot = $this->feeCalculationService->calculate(
                $grossPaidAmount,
                $feeProfile,
                $commissionPercent,
                $processorFeeAmount,
            );
            $releaseStatus = $walletPolicy->release_mode === 'manual_review'
                ? Transaction::RELEASE_MANUAL_REVIEW
                : Transaction::RELEASE_PENDING;
            $expectedReleaseAt = $walletPolicy->release_mode === 'delay_days' && $walletPolicy->release_delay_days !== null
                ? now()->addDays((int) $walletPolicy->release_delay_days)
                : null;
            $paidAt = now();

            $lockedAttempt->forceFill([
                'status' => PaymentAttempt::STATUS_PAID,
                'paid_at' => $paidAt,
                'provider_reference_id' => $lockedAttempt->provider_reference_id,
                'provider_payment_request_id' => $providerPayload['provider_payment_request_id'] ?? $lockedAttempt->provider_payment_request_id,
                'xendit_latest_payment_id' => $providerPayload['xendit_latest_payment_id'] ?? $lockedAttempt->xendit_latest_payment_id,
                'xendit_channel_code' => $providerPayload['xendit_channel_code'] ?? $lockedAttempt->xendit_channel_code,
                'commission_percent' => $feeSnapshot['commission_percent'],
                'gross_paid_amount' => $grossPaidAmount,
                'raw_response_json' => array_merge($lockedAttempt->raw_response_json ?? [], ['provider_payload' => $providerPayload]),
            ])->save();

            $paymentIntent->forceFill([
                'status' => PaymentIntent::STATUS_PAID,
                'paid_at' => $paidAt,
            ])->save();

            $transaction = Transaction::query()->create([
                'store_id' => $order->store_id,
                'order_id' => $order->id,
                'payment_intent_id' => $paymentIntent->id,
                'payment_attempt_id' => $lockedAttempt->id,
                'transaction_number' => 'TXN-'.strtoupper(Str::random(12)),
                'provider_code' => $lockedAttempt->provider_code,
                'provider_reference_id' => $lockedAttempt->provider_reference_id,
                'provider_payment_request_id' => $lockedAttempt->provider_payment_request_id,
                'payment_method_code' => $lockedAttempt->payment_method_code,
                'provider_split_rule_id' => $lockedAttempt->xendit_split_rule_id,
                'gross_amount' => $grossPaidAmount,
                'commission_percent' => $feeSnapshot['commission_percent'],
                'merchant_entitlement_amount' => $feeSnapshot['merchant_entitlement_amount'],
                'platform_gross_fee_amount' => $feeSnapshot['platform_gross_fee_amount'],
                'processor_fee_amount' => $feeSnapshot['processor_fee_amount'],
                'platform_net_revenue_amount' => $feeSnapshot['platform_net_revenue_amount'],
                'provider_fee_amount' => $feeSnapshot['provider_fee_amount'],
                'platform_fee_amount' => $feeSnapshot['platform_fee_amount'],
                'net_amount' => $feeSnapshot['net_amount'],
                'currency' => $lockedAttempt->currency,
                'fee_rule_version' => $feeSnapshot['fee_rule_version'],
                'status' => Transaction::STATUS_PAID,
                'release_mode_snapshot' => $walletPolicy->release_mode,
                'release_delay_days_snapshot' => $walletPolicy->release_delay_days,
                'requires_manual_review_snapshot' => (bool) $walletPolicy->requires_manual_review_on_stale_paid_attempt,
                'release_status' => $releaseStatus,
                'expected_release_at' => $expectedReleaseAt,
                'released_to_available_at' => null,
                'paid_at' => $paidAt,
                'settled_at' => $providerPayload['settled_at'] ?? null,
                'metadata_json' => [
                    'order_number' => $order->order_number,
                    'commercial_truth' => [
                        'gross_paid_amount' => $grossPaidAmount,
                        'commission_percent' => $feeSnapshot['commission_percent'],
                        'merchant_entitlement_amount' => $feeSnapshot['merchant_entitlement_amount'],
                        'platform_gross_fee_amount' => $feeSnapshot['platform_gross_fee_amount'],
                        'processor_fee_amount' => $feeSnapshot['processor_fee_amount'],
                        'platform_net_revenue_amount' => $feeSnapshot['platform_net_revenue_amount'],
                    ],
                    'provider_payload' => $providerPayload,
                ],
            ]);

            $this->consumeOrderReservation($order);
            $this->walletPostingService->postSuccessfulPayment($transaction, $merchantWallet);
            $this->projectOrderPaymentStatusService->sync($order);
            $this->enqueueNotificationOutboxService->orderPaid($order);
            $this->enqueueNotificationOutboxService->merchantOrderPaid($order);

            return $transaction->fresh();
        });
    }

    private function resolveProcessorFeeAmount(array $providerPayload, PaymentAttempt $paymentAttempt): ?int
    {
        $candidates = [
            $providerPayload['processor_fee_amount'] ?? null,
            $providerPayload['provider_fee_amount'] ?? null,
            data_get($providerPayload, 'provider_payload.processor_fee_amount'),
            data_get($providerPayload, 'provider_payload.provider_fee_amount'),
            data_get($providerPayload, 'data.processor_fee_amount'),
            data_get($providerPayload, 'data.provider_fee_amount'),
            data_get($providerPayload, 'fee.amount'),
            data_get($providerPayload, 'payment_fee.amount'),
            data_get($providerPayload, 'fees.0.amount'),
            data_get($paymentAttempt->raw_response_json ?? [], 'provider_payload.processor_fee_amount'),
            data_get($paymentAttempt->raw_response_json ?? [], 'provider_payload.provider_fee_amount'),
            data_get($paymentAttempt->raw_response_json ?? [], 'latest_webhook_payload.data.processor_fee_amount'),
            data_get($paymentAttempt->raw_response_json ?? [], 'latest_webhook_payload.data.provider_fee_amount'),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }

            return max(0, (int) $candidate);
        }

        return null;
    }

    private function resolveCommissionPercent(array $providerPayload, PaymentAttempt $paymentAttempt): ?string
    {
        $candidates = [
            $paymentAttempt->commission_percent,
            $providerPayload['commission_percent'] ?? null,
            data_get($providerPayload, 'provider_payload.commission_percent'),
            data_get($providerPayload, 'data.commission_percent'),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }

            return number_format((float) $candidate, 2, '.', '');
        }

        return null;
    }

    private function consumeOrderReservation(Order $order): void
    {
        $order->loadMissing(['items.product']);

        foreach ($order->items as $item) {
            if ($item->variant_id === null) {
                continue;
            }

            $variant = ProductVariant::query()->whereKey($item->variant_id)->lockForUpdate()->first();

            if ($variant === null) {
                continue;
            }

            $product = $item->product ?? $variant->product;

            if ($product === null) {
                continue;
            }

            $stockBefore = (int) $variant->stock_on_hand;
            $reservedBefore = (int) $variant->reserved_quantity;

            $variant->forceFill([
                'stock_on_hand' => max(0, $stockBefore - (int) $item->quantity),
                'reserved_quantity' => max(0, $reservedBefore - (int) $item->quantity),
            ])->save();

            $this->stockMovementRecorder->record(
                product: $product,
                variant: $variant,
                eventType: 'stock_consumed_paid',
                quantityDelta: -1 * (int) $item->quantity,
                stockBefore: $stockBefore,
                stockAfter: (int) $variant->stock_on_hand,
                reservedBefore: $reservedBefore,
                reservedAfter: (int) $variant->reserved_quantity,
                actorUserId: null,
                referenceType: Order::class,
                referenceId: $order->id,
                metadata: [
                    'order_item_quantity' => (int) $item->quantity,
                ],
            );
        }
    }
}
