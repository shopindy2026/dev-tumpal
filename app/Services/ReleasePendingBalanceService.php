<?php

namespace App\Services;

use App\Models\Store;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class ReleasePendingBalanceService
{
    public function __construct(
        private readonly TransactionFinanceService $transactionFinanceService,
        private readonly WalletPostingService $walletPostingService,
    ) {
    }

    public function releaseEligibleForStore(Store $store): int
    {
        $releasedCount = 0;

        Transaction::query()
            ->where('store_id', $store->id)
            ->where('release_status', Transaction::RELEASE_PENDING)
            ->whereNotNull('expected_release_at')
            ->where('expected_release_at', '<=', now())
            ->orderBy('id')
            ->each(function (Transaction $transaction) use (&$releasedCount): void {
                if ($this->release($transaction)) {
                    $releasedCount++;
                }
            });

        return $releasedCount;
    }

    public function release(Transaction $transaction): bool
    {
        return DB::transaction(function () use ($transaction): bool {
            /** @var Transaction $lockedTransaction */
            $lockedTransaction = Transaction::query()
                ->with('refunds')
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransaction->release_status !== Transaction::RELEASE_PENDING) {
                return false;
            }

            if ($lockedTransaction->release_mode_snapshot !== 'delay_days') {
                return false;
            }

            if ($lockedTransaction->expected_release_at?->isFuture()) {
                return false;
            }

            $merchantWallet = $lockedTransaction->store->merchantWallet()->lockForUpdate()->firstOrFail();
            $releasableAmount = $this->transactionFinanceService->remainingMerchantNetAfterRefunds($lockedTransaction);

            if ($releasableAmount > 0) {
                $this->walletPostingService->releasePendingToAvailable($lockedTransaction, $merchantWallet, $releasableAmount);
            }

            $lockedTransaction->forceFill([
                'release_status' => Transaction::RELEASE_AVAILABLE,
                'released_to_available_at' => now(),
                'metadata_json' => array_merge($lockedTransaction->metadata_json ?? [], [
                    'release' => [
                        'releasable_amount' => $releasableAmount,
                        'released_at' => now()->toIso8601String(),
                    ],
                ]),
            ])->save();

            return true;
        });
    }
}
