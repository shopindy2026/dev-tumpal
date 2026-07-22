<?php

namespace App\Services;

use App\Models\MerchantWallet;
use App\Models\PayoutRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProcessPayoutService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly WalletPostingService $walletPostingService,
        private readonly XenditCreatePayoutService $xenditCreatePayoutService,
        private readonly XenditGetPayoutStatusService $xenditGetPayoutStatusService,
    ) {
    }

    public function approveAndProcess(PayoutRequest $payoutRequest, ?User $platformUser = null): void
    {
        DB::transaction(function () use ($payoutRequest, $platformUser): void {
            /** @var PayoutRequest $lockedPayoutRequest */
            $lockedPayoutRequest = PayoutRequest::query()->whereKey($payoutRequest->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedPayoutRequest->status, [
                PayoutRequest::STATUS_COMPLETED,
                PayoutRequest::STATUS_FAILED,
                PayoutRequest::STATUS_REJECTED,
                PayoutRequest::STATUS_CANCELED,
            ], true)) {
                return;
            }

            if ($lockedPayoutRequest->approved_at === null) {
                $lockedPayoutRequest->forceFill([
                    'status' => PayoutRequest::STATUS_APPROVED,
                    'approved_at' => now(),
                    'raw_response_json' => array_merge($lockedPayoutRequest->raw_response_json ?? [], [
                        'platform_approval' => $platformUser === null ? null : [
                            'user_id' => $platformUser->id,
                            'name' => $platformUser->name,
                            'email' => $platformUser->email,
                            'approved_at' => now()->toIso8601String(),
                        ],
                    ]),
                ])->save();
            }
        });

        $this->process($payoutRequest);
    }

    public function process(PayoutRequest $payoutRequest, array $providerPayload = []): void
    {
        if ($payoutRequest->provider_code !== EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            return;
        }

        $providerStatusPayload = null;

        DB::transaction(function () use ($payoutRequest, $providerPayload, &$providerStatusPayload): void {
            /** @var PayoutRequest $lockedPayoutRequest */
            $lockedPayoutRequest = PayoutRequest::query()->whereKey($payoutRequest->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedPayoutRequest->status, [PayoutRequest::STATUS_COMPLETED, PayoutRequest::STATUS_REJECTED, PayoutRequest::STATUS_CANCELED], true)) {
                return;
            }

            if ($lockedPayoutRequest->provider_payout_id !== null) {
                if ($lockedPayoutRequest->status !== PayoutRequest::STATUS_PROCESSING) {
                    $lockedPayoutRequest->forceFill([
                        'status' => PayoutRequest::STATUS_PROCESSING,
                        'processing_at' => $lockedPayoutRequest->processing_at ?? now(),
                    ])->save();
                }

                return;
            }

            $defaults = $this->paymentCoreDefaultsService->ensureForStore($lockedPayoutRequest->store, true);
            $providerAccount = $defaults['provider_account'];

            if ($providerAccount === null) {
                throw new \RuntimeException('Store payment provider account is unavailable.');
            }

            if (! $providerAccount->isReadyForPayouts()) {
                throw new \RuntimeException('Store payment provider account has not completed provider onboarding yet.');
            }

            $providerPayout = $this->xenditCreatePayoutService->create($lockedPayoutRequest, $providerAccount);

            $providerStatusPayload = array_merge(
                $providerPayout['raw_response_json'],
                $providerPayload,
                [
                    'provider_payout_id' => $providerPayout['provider_payout_id'],
                    'xendit_for_user_id' => $providerPayout['xendit_for_user_id'],
                    'reference_id' => $providerPayout['request_payload_json']['reference_id'] ?? $lockedPayoutRequest->payout_number,
                ],
            );

            $lockedPayoutRequest->forceFill([
                'provider_payout_id' => $providerPayout['provider_payout_id'],
                'xendit_for_user_id' => $providerPayout['xendit_for_user_id'],
                'status' => PayoutRequest::STATUS_PROCESSING,
                'processing_at' => $lockedPayoutRequest->processing_at ?? $this->resolveStatusTimestamp($providerStatusPayload) ?? now(),
                'failure_code' => null,
                'failure_reason' => null,
                'request_payload_json' => array_merge($lockedPayoutRequest->request_payload_json ?? [], $providerPayout['request_payload_json'], [
                    'xendit_for_user_id' => $providerPayout['xendit_for_user_id'],
                ]),
                'raw_response_json' => array_merge($lockedPayoutRequest->raw_response_json ?? [], $providerPayout['raw_response_json'], [
                    'provider_payload' => $providerPayload,
                ]),
            ])->save();
        });

        if (is_array($providerStatusPayload)) {
            $this->applyProviderStatus($payoutRequest->fresh(), $providerStatusPayload);
        }
    }

    public function refreshStatus(PayoutRequest $payoutRequest): void
    {
        if (! filled($payoutRequest->provider_payout_id)) {
            return;
        }

        $providerStatus = $this->xenditGetPayoutStatusService->get($payoutRequest);
        $this->applyProviderStatus($payoutRequest, $providerStatus);
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    public function applyProviderStatus(PayoutRequest $payoutRequest, array $providerPayload): void
    {
        $status = strtoupper((string) ($providerPayload['status'] ?? ''));

        match ($status) {
            'SUCCEEDED' => $this->markCompleted($payoutRequest, $providerPayload),
            'FAILED', 'REVERSED' => $this->markFailed($payoutRequest, $providerPayload),
            'CANCELLED', 'CANCELED' => $this->markCanceled($payoutRequest, $providerPayload),
            'ACCEPTED', 'REQUESTED', 'APPROVED', 'PENDING', 'PROCESSING', 'IN_PROGRESS' => $this->markProcessing($payoutRequest, $providerPayload),
            default => null,
        };
    }

    public function reject(PayoutRequest $payoutRequest, string $reason, ?User $platformUser = null): void
    {
        DB::transaction(function () use ($payoutRequest, $reason, $platformUser): void {
            /** @var PayoutRequest $lockedPayoutRequest */
            $lockedPayoutRequest = PayoutRequest::query()->whereKey($payoutRequest->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedPayoutRequest->status, [PayoutRequest::STATUS_COMPLETED, PayoutRequest::STATUS_REJECTED, PayoutRequest::STATUS_CANCELED], true)) {
                return;
            }

            /** @var MerchantWallet $wallet */
            $wallet = MerchantWallet::query()
                ->whereKey($lockedPayoutRequest->merchant_wallet_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->walletPostingService->releasePayoutHold(
                $lockedPayoutRequest,
                $wallet,
                'Rejected',
            );

            $lockedPayoutRequest->forceFill([
                'status' => PayoutRequest::STATUS_REJECTED,
                'failed_at' => now(),
                'failure_reason' => $reason,
                'raw_response_json' => array_merge($lockedPayoutRequest->raw_response_json ?? [], [
                    'platform_rejection' => [
                        'reason' => $reason,
                        'rejected_at' => now()->toIso8601String(),
                        'user_id' => $platformUser?->id,
                        'name' => $platformUser?->name,
                        'email' => $platformUser?->email,
                    ],
                ]),
            ])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    private function markProcessing(PayoutRequest $payoutRequest, array $providerPayload): void
    {
        DB::transaction(function () use ($payoutRequest, $providerPayload): void {
            /** @var PayoutRequest $lockedPayoutRequest */
            $lockedPayoutRequest = PayoutRequest::query()->whereKey($payoutRequest->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedPayoutRequest->status, [PayoutRequest::STATUS_COMPLETED, PayoutRequest::STATUS_REJECTED, PayoutRequest::STATUS_CANCELED], true)) {
                return;
            }

            $lockedPayoutRequest->forceFill([
                'provider_payout_id' => (string) ($providerPayload['provider_payout_id'] ?? $providerPayload['id'] ?? $lockedPayoutRequest->provider_payout_id),
                'xendit_for_user_id' => $providerPayload['xendit_for_user_id']
                    ?? $providerPayload['for_user_id']
                    ?? $providerPayload['user_id']
                    ?? $lockedPayoutRequest->xendit_for_user_id,
                'status' => PayoutRequest::STATUS_PROCESSING,
                'processing_at' => $lockedPayoutRequest->processing_at ?? $this->resolveStatusTimestamp($providerPayload) ?? now(),
                'failure_code' => $providerPayload['failure_code'] ?? $lockedPayoutRequest->failure_code,
                'raw_response_json' => array_merge($lockedPayoutRequest->raw_response_json ?? [], [
                    'status_refresh' => $providerPayload,
                ]),
            ])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    private function markCompleted(PayoutRequest $payoutRequest, array $providerPayload): void
    {
        DB::transaction(function () use ($payoutRequest, $providerPayload): void {
            /** @var PayoutRequest $lockedPayoutRequest */
            $lockedPayoutRequest = PayoutRequest::query()->whereKey($payoutRequest->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayoutRequest->status === PayoutRequest::STATUS_COMPLETED) {
                return;
            }

            /** @var MerchantWallet $wallet */
            $wallet = MerchantWallet::query()
                ->whereKey($lockedPayoutRequest->merchant_wallet_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->walletPostingService->completePayoutRequest($lockedPayoutRequest, $wallet);

            $lockedPayoutRequest->forceFill([
                'provider_payout_id' => (string) ($providerPayload['provider_payout_id'] ?? $providerPayload['id'] ?? $lockedPayoutRequest->provider_payout_id),
                'xendit_for_user_id' => $providerPayload['xendit_for_user_id']
                    ?? $providerPayload['for_user_id']
                    ?? $providerPayload['user_id']
                    ?? $lockedPayoutRequest->xendit_for_user_id,
                'status' => PayoutRequest::STATUS_COMPLETED,
                'processing_at' => $lockedPayoutRequest->processing_at ?? $this->resolveStatusTimestamp($providerPayload) ?? now(),
                'completed_at' => $lockedPayoutRequest->completed_at ?? $this->resolveStatusTimestamp($providerPayload) ?? now(),
                'failed_at' => null,
                'failure_code' => null,
                'failure_reason' => null,
                'raw_response_json' => array_merge($lockedPayoutRequest->raw_response_json ?? [], [
                    'completion_payload' => $providerPayload,
                ]),
            ])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    private function markFailed(PayoutRequest $payoutRequest, array $providerPayload): void
    {
        DB::transaction(function () use ($payoutRequest, $providerPayload): void {
            /** @var PayoutRequest $lockedPayoutRequest */
            $lockedPayoutRequest = PayoutRequest::query()->whereKey($payoutRequest->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedPayoutRequest->status, [PayoutRequest::STATUS_FAILED, PayoutRequest::STATUS_REJECTED, PayoutRequest::STATUS_CANCELED], true)) {
                return;
            }

            /** @var MerchantWallet $wallet */
            $wallet = MerchantWallet::query()
                ->whereKey($lockedPayoutRequest->merchant_wallet_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->walletPostingService->releasePayoutHold(
                $lockedPayoutRequest,
                $wallet,
                'Failed',
            );

            $lockedPayoutRequest->forceFill([
                'provider_payout_id' => (string) ($providerPayload['provider_payout_id'] ?? $providerPayload['id'] ?? $lockedPayoutRequest->provider_payout_id),
                'xendit_for_user_id' => $providerPayload['xendit_for_user_id']
                    ?? $providerPayload['for_user_id']
                    ?? $providerPayload['user_id']
                    ?? $lockedPayoutRequest->xendit_for_user_id,
                'status' => PayoutRequest::STATUS_FAILED,
                'failed_at' => $lockedPayoutRequest->failed_at ?? $this->resolveStatusTimestamp($providerPayload) ?? now(),
                'failure_code' => $providerPayload['failure_code'] ?? $lockedPayoutRequest->failure_code,
                'failure_reason' => (string) ($providerPayload['failure_message'] ?? $providerPayload['failure_reason'] ?? 'Payout failed at the provider.'),
                'raw_response_json' => array_merge($lockedPayoutRequest->raw_response_json ?? [], [
                    'failure_payload' => $providerPayload,
                ]),
            ])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    private function markCanceled(PayoutRequest $payoutRequest, array $providerPayload): void
    {
        DB::transaction(function () use ($payoutRequest, $providerPayload): void {
            /** @var PayoutRequest $lockedPayoutRequest */
            $lockedPayoutRequest = PayoutRequest::query()->whereKey($payoutRequest->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedPayoutRequest->status, [PayoutRequest::STATUS_CANCELED, PayoutRequest::STATUS_REJECTED], true)) {
                return;
            }

            /** @var MerchantWallet $wallet */
            $wallet = MerchantWallet::query()
                ->whereKey($lockedPayoutRequest->merchant_wallet_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->walletPostingService->releasePayoutHold(
                $lockedPayoutRequest,
                $wallet,
                'Canceled',
            );

            $lockedPayoutRequest->forceFill([
                'provider_payout_id' => (string) ($providerPayload['provider_payout_id'] ?? $providerPayload['id'] ?? $lockedPayoutRequest->provider_payout_id),
                'xendit_for_user_id' => $providerPayload['xendit_for_user_id']
                    ?? $providerPayload['for_user_id']
                    ?? $providerPayload['user_id']
                    ?? $lockedPayoutRequest->xendit_for_user_id,
                'status' => PayoutRequest::STATUS_CANCELED,
                'failed_at' => $lockedPayoutRequest->failed_at ?? $this->resolveStatusTimestamp($providerPayload) ?? now(),
                'failure_code' => $providerPayload['failure_code'] ?? $lockedPayoutRequest->failure_code,
                'failure_reason' => (string) ($providerPayload['failure_message'] ?? $providerPayload['failure_reason'] ?? 'Payout was canceled before completion.'),
                'raw_response_json' => array_merge($lockedPayoutRequest->raw_response_json ?? [], [
                    'canceled_payload' => $providerPayload,
                ]),
            ])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    private function resolveStatusTimestamp(array $providerPayload): ?\Illuminate\Support\Carbon
    {
        foreach (['completed_at', 'processed_at', 'updated', 'created'] as $key) {
            $value = $providerPayload[$key] ?? null;

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            try {
                return \Illuminate\Support\Carbon::parse($value);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }
}
