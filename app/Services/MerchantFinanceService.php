<?php

namespace App\Services;

use App\Models\PayoutRequest;
use App\Models\Refund;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\WalletLedgerEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MerchantFinanceService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly MerchantPaymentStatusService $merchantPaymentStatusService,
        private readonly ReleasePendingBalanceService $releasePendingBalanceService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function walletOverview(Store $store): array
    {
        $this->releasePendingBalanceService->releaseEligibleForStore($store);

        $defaults = $this->paymentCoreDefaultsService->ensureForStore($store, true);
        $wallet = $defaults['merchant_wallet']->fresh();
        $paymentStatus = data_get(
            $this->merchantPaymentStatusService->summary($store),
            'paymentStatus',
            ['key' => 'draft', 'label' => 'Draft', 'color' => 'gray', 'description' => 'Complete the business profile before submitting for approval.'],
        );
        $manualReviewAmount = (int) Transaction::query()
            ->where('store_id', $store->id)
            ->where('release_status', Transaction::RELEASE_MANUAL_REVIEW)
            ->sum(DB::raw('COALESCE(merchant_entitlement_amount, net_amount)'));

        $recentEntries = WalletLedgerEntry::query()
            ->with('reference')
            ->where('store_id', $store->id)
            ->latest('created_at')
            ->limit(5)
            ->get();

        $availableBalance = (int) $wallet->available_balance;
        $minimumPayoutAmount = CreatePayoutRequestService::PLATFORM_MINIMUM_PAYOUT_AMOUNT;
        $canRequestPayout = $availableBalance >= $minimumPayoutAmount && $paymentStatus['key'] === 'active';
        $payoutBlockReason = match (true) {
            $availableBalance <= 0 => __('merchant.finance.block_reason.no_balance'),
            $availableBalance < $minimumPayoutAmount => __('merchant.finance.block_reason.minimum', ['amount' => $this->money($minimumPayoutAmount)]),
            $paymentStatus['key'] !== 'active' => __('merchant.finance.block_reason.payment_inactive'),
            default => null,
        };

        return [
            'wallet' => $wallet,
            'paymentStatus' => $paymentStatus,
            'manualReviewAmount' => $manualReviewAmount,
            'canRequestPayout' => $canRequestPayout,
            'payoutBlockReason' => $payoutBlockReason,
            'recentActivity' => $recentEntries->map(fn (WalletLedgerEntry $entry): array => $this->presentEntry($entry))->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, WalletLedgerEntry>
     */
    public function ledger(Store $store, array $filters = []): LengthAwarePaginator
    {
        $this->releasePendingBalanceService->releaseEligibleForStore($store);

        $query = $this->ledgerTableQuery($store);

        $this->applyLedgerFilters($query, $filters);

        return $query->paginate(15)->withQueryString();
    }

    /**
     * @return Builder<WalletLedgerEntry>
     */
    public function ledgerTableQuery(Store $store): Builder
    {
        $this->releasePendingBalanceService->releaseEligibleForStore($store);

        return WalletLedgerEntry::query()
            ->with('reference')
            ->where('store_id', $store->id)
            ->latest('created_at');
    }

    /**
     * @param  Builder<WalletLedgerEntry>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<WalletLedgerEntry>
     */
    public function applyLedgerFilters(Builder $query, array $filters): Builder
    {
        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }

        if (filled($filters['type'] ?? null)) {
            $this->applyLedgerTypeFilter($query, (string) $filters['type']);
        }

        if (filled($filters['status'] ?? null)) {
            $this->applyLedgerStatusFilter($query, (string) $filters['status']);
        }

        if (filled($filters['keyword'] ?? null)) {
            $this->applyLedgerKeywordSearch($query, (string) $filters['keyword']);
        }

        return $query;
    }

    /**
     * @param  Builder<WalletLedgerEntry>  $query
     * @return Builder<WalletLedgerEntry>
     */
    public function applyLedgerTypeFilter(Builder $query, string $filter): Builder
    {
        $types = $this->typesForFilter($filter);

        if ($types === []) {
            return $query;
        }

        return $query->whereIn('type', $types);
    }

    /**
     * @param  Builder<WalletLedgerEntry>  $query
     * @return Builder<WalletLedgerEntry>
     */
    public function applyLedgerStatusFilter(Builder $query, string $status): Builder
    {
        $types = $this->typesForStatus($status);

        if ($types === []) {
            return $query;
        }

        return $query->whereIn('type', $types);
    }

    /**
     * @param  Builder<WalletLedgerEntry>  $query
     * @return Builder<WalletLedgerEntry>
     */
    public function applyLedgerKeywordSearch(Builder $query, string $keyword): Builder
    {
        $keyword = trim($keyword);

        if ($keyword === '') {
            return $query;
        }

        $like = '%'.$keyword.'%';

        return $query->where(function (Builder $builder) use ($like): void {
            $builder
                ->where('entry_number', 'like', $like)
                ->orWhere('provider_reference_id', 'like', $like)
                ->orWhere('notes', 'like', $like)
                ->orWhereHasMorph('reference', [Transaction::class], fn (Builder $morph) => $morph
                    ->where('transaction_number', 'like', $like)
                    ->orWhere('provider_reference_id', 'like', $like)
                    ->orWhere('provider_payment_request_id', 'like', $like))
                ->orWhereHasMorph('reference', [Refund::class], fn (Builder $morph) => $morph
                    ->where('refund_number', 'like', $like)
                    ->orWhere('provider_refund_id', 'like', $like))
                ->orWhereHasMorph('reference', [PayoutRequest::class], fn (Builder $morph) => $morph
                    ->where('payout_number', 'like', $like)
                    ->orWhere('provider_payout_id', 'like', $like)
                    ->orWhere('bank_account_name', 'like', $like));
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function presentEntry(WalletLedgerEntry $entry): array
    {
        $reference = $entry->reference;
        $commissionPercent = $reference instanceof Transaction && $reference->commission_percent !== null
            ? number_format((float) $reference->commission_percent, 2, '.', '')
            : null;

        $referenceLabel = match (true) {
            $reference instanceof Transaction => $reference->transaction_number,
            $reference instanceof Refund => $reference->refund_number,
            $reference instanceof PayoutRequest => $reference->payout_number,
            default => $entry->entry_number,
        };

        $status = match ($entry->type) {
            'payment_received_pending' => ['label' => __('merchant.finance.ledger.status_pending'), 'color' => 'warning'],
            'payout_request_hold' => ['label' => __('merchant.finance.ledger.status_payout_pending'), 'color' => 'warning'],
            'refund_processed_pending' => ['label' => __('merchant.finance.ledger.status_completed'), 'color' => 'warning'],
            'refund_processed_available' => ['label' => __('merchant.finance.ledger.status_completed'), 'color' => 'danger'],
            'refund_processed_on_hold' => ['label' => __('merchant.finance.ledger.status_completed'), 'color' => 'warning'],
            'payout_failed_released' => ['label' => __('merchant.finance.ledger.status_failed'), 'color' => 'danger'],
            'payout_rejected_released', 'payout_canceled_released' => ['label' => __('merchant.finance.ledger.status_payout_failed'), 'color' => 'danger'],
            'payout_completed_withdrawn' => ['label' => __('merchant.finance.ledger.status_paid_out'), 'color' => 'success'],
            default => ['label' => __('merchant.finance.ledger.status_completed'), 'color' => 'success'],
        };

        return [
            'entry' => $entry,
            'timestamp' => $entry->created_at,
            'typeLabel' => $this->labelForType($entry->type),
            'reference' => $referenceLabel,
            'commissionPercent' => $commissionPercent,
            'grossAmount' => $reference instanceof Transaction ? (int) $reference->gross_amount : null,
            'platformFeeAmount' => $reference instanceof Transaction ? $reference->platformGrossFeeAmount() : null,
            'merchantEntitlementAmount' => $reference instanceof Transaction ? $reference->merchantEntitlementAmount() : null,
            'platformNetRevenueAmount' => $reference instanceof Transaction ? $reference->platformNetRevenueAmount() : null,
            'movementAmount' => (int) $entry->amount,
            'status' => $status,
            'notes' => $entry->notes,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function typeFilterOptions(): array
    {
        return [
            '' => __('merchant.finance.ledger.filter_all_activity'),
            'payments' => __('merchant.finance.ledger.filter_payments'),
            'releases' => __('merchant.finance.ledger.filter_releases'),
            'refunds' => __('merchant.finance.ledger.filter_refunds'),
            'payouts' => __('merchant.finance.ledger.filter_payouts'),
            'holds' => __('merchant.finance.ledger.filter_holds'),
            'adjustments' => __('merchant.finance.ledger.filter_adjustments'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function statusFilterOptions(): array
    {
        return [
            '' => __('merchant.finance.ledger.filter_all_statuses'),
            'pending' => __('merchant.finance.ledger.filter_pending'),
            'completed' => __('merchant.finance.ledger.filter_completed'),
            'failed' => __('merchant.finance.ledger.filter_failed'),
            'on_hold' => __('merchant.finance.ledger.filter_on_hold'),
            'manual_review' => __('merchant.finance.ledger.filter_manual_review'),
        ];
    }

    /**
     * @return list<string>
     */
    private function typesForFilter(string $filter): array
    {
        return match ($filter) {
            'payments' => ['payment_received_pending'],
            'releases' => ['pending_released_available'],
            'refunds' => ['refund_processed_pending', 'refund_processed_available', 'refund_processed_on_hold'],
            'payouts' => ['payout_request_hold', 'payout_completed_withdrawn', 'payout_failed_released', 'payout_rejected_released', 'payout_canceled_released'],
            'holds' => ['payout_request_hold', 'refund_processed_on_hold'],
            'adjustments' => [],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private function typesForStatus(string $status): array
    {
        return match ($status) {
            'pending' => ['payment_received_pending'],
            'completed' => ['pending_released_available', 'refund_processed_pending', 'refund_processed_available', 'refund_processed_on_hold', 'payout_completed_withdrawn'],
            'failed' => ['payout_failed_released', 'payout_rejected_released', 'payout_canceled_released', 'refund_negative_balance_adjustment'],
            'on_hold' => ['payout_request_hold', 'refund_processed_on_hold'],
            'manual_review' => [],
            default => [],
        };
    }

    private function labelForType(string $type): string
    {
        return match ($type) {
            'payment_received_pending' => __('merchant.finance.ledger.type_payment_received'),
            'pending_released_available' => __('merchant.finance.ledger.type_pending_released'),
            'refund_processed_pending', 'refund_processed_available', 'refund_processed_on_hold' => __('merchant.finance.ledger.type_refund_processed'),
            'payout_request_hold' => __('merchant.finance.ledger.type_payout_requested'),
            'payout_completed_withdrawn' => __('merchant.finance.ledger.type_paid_out'),
            'payout_failed_released', 'payout_rejected_released', 'payout_canceled_released' => __('merchant.finance.ledger.type_payout_failed'),
            default => ucfirst(str_replace('_', ' ', $type)),
        };
    }

    private function money(int $amount): string
    {
        return 'IDR '.number_format($amount);
    }
}
