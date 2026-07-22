<?php

namespace App\Services;

use App\Models\MerchantAuditLog;
use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\PaymentProviderAccount;
use App\Models\PayoutRequest;
use App\Models\PlatformAuditLog;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreSupportNote;
use App\Models\StoreUser;
use App\Models\SubscriptionInvoice;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PlatformCoreOpsService
{
    public function __construct(
        private readonly MerchantPaymentStatusService $merchantPaymentStatusService,
        private readonly MerchantBillingService $merchantBillingService,
        private readonly StoreShippingReadinessService $storeShippingReadinessService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $stores = Store::query()
            ->with(['domains', 'paymentProviderAccounts', 'subscription', 'shippingSettings'])
            ->latest('created_at')
            ->get();

        return [
            'quickSummary' => [
                'totalStores' => $stores->count(),
                'publishedStores' => $stores->where('status', 'published')->count(),
                'paymentsPending' => $stores->filter(fn (Store $store): bool => $this->paymentStatusKey($store) !== 'active')->count(),
                'billingBlocked' => $stores->filter(fn (Store $store): bool => in_array($this->billingStateKey($store), ['blocked', 'suspended'], true))->count(),
                'shippingNeedsAttention' => $stores->filter(fn (Store $store): bool => $this->shippingStateKey($store) !== 'ready')->count(),
            ],
            'recentStoreActivity' => [
                'recentlyCreated' => $stores->take(5)->map(fn (Store $store): array => $this->storeRow($store))->all(),
                'recentlyPublished' => $stores->where('status', 'published')->take(5)->map(fn (Store $store): array => $this->storeRow($store))->all(),
                'recentlyPaidStores' => Order::query()
                    ->with('store')
                    ->where('payment_status', Order::PAYMENT_STATUS_PAID)
                    ->latest('updated_at')
                    ->limit(5)
                    ->get()
                    ->map(fn (Order $order): array => [
                        'storeName' => $order->store?->name ?? 'Store',
                        'storeHandle' => $order->store?->handle ?? '',
                        'orderNumber' => $order->order_number,
                        'updatedAt' => $order->updated_at,
                    ])->all(),
                'recentlyBlockedBilling' => $stores->filter(fn (Store $store): bool => in_array($this->billingStateKey($store), ['blocked', 'suspended'], true))
                    ->take(5)
                    ->map(fn (Store $store): array => $this->storeRow($store))
                    ->all(),
            ],
            'pendingOperationalAttention' => [
                [
                    'label' => 'Stores with payment setup pending',
                    'count' => $stores->filter(fn (Store $store): bool => in_array($this->paymentStatusKey($store), ['not_connected', 'pending', 'rejected'], true))->count(),
                ],
                [
                    'label' => 'Stores with overdue billing or checkout blocked',
                    'count' => $stores->filter(fn (Store $store): bool => in_array($this->billingStateKey($store), ['past_due', 'blocked', 'suspended'], true))->count(),
                ],
                [
                    'label' => 'Stores missing shipping readiness',
                    'count' => $stores->filter(fn (Store $store): bool => $this->shippingStateKey($store) !== 'ready')->count(),
                ],
                [
                    'label' => 'Stores with recent failed notifications',
                    'count' => Store::query()->whereHas('notificationOutbox', function ($query): void {
                        $query->where('status', NotificationOutbox::STATUS_FAILED)
                            ->where('created_at', '>=', now()->subDays(7));
                    })->count(),
                ],
            ],
            'shortcuts' => [
                ['label' => 'Global Search', 'url' => '/platform/search'],
                ['label' => 'Stores', 'url' => '/platform/stores'],
                ['label' => 'Support Notes', 'url' => '/platform/support'],
                ['label' => 'Audit Logs', 'url' => '/platform/audit'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function search(array $filters): array
    {
        $query = trim((string) ($filters['query'] ?? ''));
        $resultType = (string) ($filters['result_type'] ?? 'all');

        $storesQuery = Store::query()
            ->with(['domains', 'storeUsers.user', 'paymentProviderAccounts', 'subscription', 'shippingSettings'])
            ->when($query !== '', function ($builder) use ($query): void {
                $builder->where(function ($nested) use ($query): void {
                    $nested->where('name', 'like', '%'.$query.'%')
                        ->orWhere('handle', 'like', '%'.$query.'%')
                        ->orWhereHas('domains', fn ($domainQuery) => $domainQuery->where('hostname', 'like', '%'.$query.'%'))
                        ->orWhereHas('storeUsers.user', fn ($userQuery) => $userQuery->where('email', 'like', '%'.$query.'%'));
                });
            });

        $this->applyStoreFilters($storesQuery, $filters);

        $stores = $resultType === 'orders'
            ? collect()
            : $storesQuery->limit(15)->get()->map(fn (Store $store): array => $this->storeRow($store));

        $ordersQuery = Order::query()
            ->with(['store'])
            ->when($query !== '', fn ($builder) => $builder->where('order_number', 'like', '%'.$query.'%'));

        if (filled($filters['store_status'] ?? null)) {
            $ordersQuery->whereHas('store', fn ($storeQuery) => $storeQuery->where('status', (string) $filters['store_status']));
        }

        $orders = $resultType === 'stores'
            ? collect()
            : $ordersQuery->latest('created_at')->limit(15)->get()->map(fn (Order $order): array => $this->orderRow($order));

        return [
            'query' => $query,
            'resultType' => $resultType,
            'stores' => $stores->values()->all(),
            'orders' => $orders->values()->all(),
            'summary' => [
                'total' => $stores->count() + $orders->count(),
                'stores' => $stores->count(),
                'orders' => $orders->count(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Store>
     */
    public function paginateStores(array $filters): LengthAwarePaginator
    {
        $query = Store::query()
            ->with(['domains', 'storeUsers.user', 'paymentProviderAccounts', 'subscription', 'shippingSettings'])
            ->latest('created_at');

        if (filled($filters['search'] ?? null)) {
            $search = trim((string) $filters['search']);
            $query->where(function ($nested) use ($search): void {
                $nested->where('name', 'like', '%'.$search.'%')
                    ->orWhere('handle', 'like', '%'.$search.'%')
                    ->orWhereHas('domains', fn ($domainQuery) => $domainQuery->where('hostname', 'like', '%'.$search.'%'))
                    ->orWhereHas('storeUsers.user', fn ($userQuery) => $userQuery->where('email', 'like', '%'.$search.'%'));
            });
        }

        $this->applyStoreFilters($query, $filters);

        return $query->paginate(15)->withQueryString();
    }

    /**
     * @return array<string, mixed>
     */
    public function storeProfile(Store $store, ?string $orderContext = null): array
    {
        $store->loadMissing([
            'domains',
            'storeUsers.user',
            'paymentProviderAccounts',
            'shippingSettings',
            'subscription.subscriptionPlan',
            'subscriptionInvoices',
            'billingOverrides.platformAdmin',
            'notificationSettings',
            'notificationTemplates',
        ]);

        $paymentSummary = $this->merchantPaymentStatusService->summary($store);
        $billingSummary = $this->merchantBillingService->summary($store);
        $recoverableBillingInvoice = $this->recoverableBillingInvoice($store);
        $shippingEvaluation = $this->storeShippingReadinessService->evaluate($store);
        $notificationSettings = $store->notificationSettings;
        $recentOutbox = NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $recentOrders = Order::query()
            ->where('store_id', $store->id)
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(function (Order $order) use ($orderContext): array {
                return [
                    ...$this->orderRow($order),
                    'is_context' => $orderContext !== null && $order->order_number === $orderContext,
                ];
            });

        $identityDomain = $store->domains->firstWhere('type', 'identity');
        $primaryDomain = $store->domains->firstWhere('is_primary', true);
        $ownerMembership = $store->storeUsers->first(fn (StoreUser $membership): bool => $membership->role === StoreUser::ROLE_ADMIN);
        $billingOverride = $store->billingOverrides->sortByDesc('ends_at')->first();
        $latestTransaction = Transaction::query()
            ->where('store_id', $store->id)
            ->latest('paid_at')
            ->latest('id')
            ->first();
        $financeTotals = Transaction::query()
            ->where('store_id', $store->id)
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('COALESCE(SUM(gross_amount), 0) as gross_paid_total')
            ->selectRaw('COALESCE(SUM(COALESCE(merchant_entitlement_amount, net_amount)), 0) as merchant_entitlement_total')
            ->selectRaw('COALESCE(SUM(COALESCE(platform_gross_fee_amount, platform_fee_amount)), 0) as platform_gross_fee_total')
            ->selectRaw('SUM(processor_fee_amount) as processor_fee_total')
            ->selectRaw('SUM(CASE WHEN processor_fee_amount IS NOT NULL THEN 1 ELSE 0 END) as processor_fee_known_count')
            ->selectRaw('SUM(platform_net_revenue_amount) as platform_net_revenue_total')
            ->first();
        $recentRefunds = Refund::query()
            ->where('store_id', $store->id)
            ->with('transaction')
            ->latest('requested_at')
            ->limit(5)
            ->get();
        $payoutSummary = PayoutRequest::query()
            ->where('store_id', $store->id)
            ->selectRaw('COUNT(*) as payout_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN status IN (?, ?, ?) THEN amount ELSE 0 END), 0) as pending_amount', [
                PayoutRequest::STATUS_REQUESTED,
                PayoutRequest::STATUS_APPROVED,
                PayoutRequest::STATUS_PROCESSING,
            ])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as completed_amount', [
                PayoutRequest::STATUS_COMPLETED,
            ])
            ->first();
        $recentPayouts = PayoutRequest::query()
            ->where('store_id', $store->id)
            ->latest('requested_at')
            ->limit(5)
            ->get();
        $transactionCount = (int) ($financeTotals->transaction_count ?? 0);
        $processorFeeKnownCount = (int) ($financeTotals->processor_fee_known_count ?? 0);
        $fullProcessorCoverage = $transactionCount > 0 && $processorFeeKnownCount === $transactionCount;
        $latestTransactionCommissionPercent = $latestTransaction?->commission_percent !== null
            ? number_format((float) $latestTransaction->commission_percent, 2, '.', '')
            : null;

        return [
            'store' => $store,
            'identity' => [
                'name' => $store->name,
                'handle' => $store->handle,
                'status' => ucfirst((string) $store->status),
                'storefront_mode' => ucfirst(str_replace('_', ' ', (string) $store->storefront_mode)),
                'created_at' => $store->created_at,
                'primary_domain' => $primaryDomain?->hostname,
                'identity_domain' => $identityDomain?->hostname,
                'owner_contact' => $this->ownerLabel($store, $ownerMembership?->user),
            ],
            'operationalStatus' => [
                'storefront' => ucfirst((string) $store->status),
                'payments' => data_get($paymentSummary, 'paymentStatus.label', 'Unknown'),
                'billing' => data_get($billingSummary, 'status.label', 'Unknown'),
                'shipping' => data_get($shippingEvaluation, 'status.label', 'Unknown'),
                'notifications' => $this->notificationHealthLabel($recentOutbox),
            ],
            'domains' => $store->domains->sortByDesc('is_primary')->values(),
            'payments' => [
                'provider' => data_get($paymentSummary, 'providerLabel', 'Xendit'),
                'status' => data_get($paymentSummary, 'paymentStatus.label', 'Unknown'),
                'platform_review_status' => data_get($paymentSummary, 'platformReviewStatus', 'Draft'),
                'platform_review_note' => data_get($paymentSummary, 'platformReviewNote'),
                'provider_account_id' => $store->paymentProviderAccounts->sortByDesc('id')->first()?->provider_account_id,
                'subaccount_type' => data_get($paymentSummary, 'paymentAccountTruth.subaccountType', 'Owned'),
                'business_name' => data_get($paymentSummary, 'paymentAccountTruth.businessName'),
                'business_email' => data_get($paymentSummary, 'paymentAccountTruth.businessEmail'),
                'verification_status' => data_get($paymentSummary, 'paymentAccountTruth.verificationStatus', 'Unknown'),
                'capabilities_status' => data_get($paymentSummary, 'paymentAccountTruth.capabilitiesStatus', 'Unknown'),
                'webhook_mode' => data_get($paymentSummary, 'paymentAccountTruth.webhookMode', 'Unknown'),
                'payment_method_truth' => data_get($paymentSummary, 'paymentMethodTruth', []),
                'enabled_exact_methods_summary' => data_get($paymentSummary, 'paymentMethodTruth.enabled_summary', ''),
                'disabled_exact_methods_summary' => data_get($paymentSummary, 'paymentMethodTruth.disabled_summary', ''),
                'display_name_truth' => data_get($paymentSummary, 'displayNameTruth.body'),
                'last_status_note' => data_get($paymentSummary, 'paymentStatus.description'),
            ],
            'paymentFinance' => [
                'transaction_count' => $transactionCount,
                'gross_paid_total' => (int) ($financeTotals->gross_paid_total ?? 0),
                'merchant_entitlement_total' => (int) ($financeTotals->merchant_entitlement_total ?? 0),
                'platform_gross_fee_total' => (int) ($financeTotals->platform_gross_fee_total ?? 0),
                'processor_fee_total' => $fullProcessorCoverage && $financeTotals->processor_fee_total !== null
                    ? (int) $financeTotals->processor_fee_total
                    : null,
                'platform_net_revenue_total' => $fullProcessorCoverage && $financeTotals->platform_net_revenue_total !== null
                    ? (int) $financeTotals->platform_net_revenue_total
                    : null,
                'processor_fee_known_count' => $processorFeeKnownCount,
                'latest_transaction_commission_percent' => $latestTransactionCommissionPercent,
                'latest_transaction' => $latestTransaction,
                'latest_transaction_truth' => $latestTransaction ? [
                    'commission_percent' => $latestTransactionCommissionPercent,
                    'gross_amount' => (int) $latestTransaction->gross_amount,
                    'merchant_entitlement_amount' => $latestTransaction->merchantEntitlementAmount(),
                    'platform_gross_fee_amount' => $latestTransaction->platformGrossFeeAmount(),
                    'processor_fee_amount' => $latestTransaction->processorFeeAmount(),
                    'platform_net_revenue_amount' => $latestTransaction->platformNetRevenueAmount(),
                ] : null,
            ],
            'refunds' => [
                'count' => $recentRefunds->count(),
                'recent' => $recentRefunds->map(function (Refund $refund): array {
                    return [
                        'refund_number' => $refund->refund_number,
                        'refund_id' => $refund->provider_refund_id,
                        'payment_request_id' => $refund->paymentRequestId(),
                        'mode' => $refund->modeLabel(),
                        'status' => $refund->merchantStatusLabel(),
                        'status_color' => $refund->merchantStatusColor(),
                        'amount' => $refund->displayAmount(),
                        'requested_at' => $refund->requested_at,
                        'completed_at' => $refund->completedAt(),
                        'failure_code' => $refund->failure_code,
                        'failure_message' => $refund->failure_message,
                    ];
                })->all(),
            ],
            'payouts' => [
                'count' => (int) ($payoutSummary->payout_count ?? 0),
                'pending_amount' => (int) ($payoutSummary->pending_amount ?? 0),
                'completed_amount' => (int) ($payoutSummary->completed_amount ?? 0),
                'recent' => $recentPayouts->map(function (PayoutRequest $payout): array {
                    return [
                        'payout_number' => $payout->payout_number,
                        'payout_id' => $payout->payoutId(),
                        'sub_account_context' => $payout->subAccountContext(),
                        'status' => $payout->statusLabel(),
                        'merchant_status' => $payout->merchantStatusLabel(),
                        'status_color' => $payout->statusColor(),
                        'amount' => (int) $payout->amount,
                        'requested_at' => $payout->requested_at,
                        'processing_at' => $payout->processing_at,
                        'completed_at' => $payout->finalizedAt(),
                        'failure_code' => $payout->failure_code,
                        'failure_message' => $payout->failure_reason,
                    ];
                })->all(),
            ],
            'billing' => [
                'subscription_plan' => $store->subscription?->subscriptionPlan?->name ?? 'Basic merchant',
                'stage' => $store->subscription?->labelForPhase() ?? 'Trial',
                'active_until' => $store->subscription?->current_period_ends_at ?? $store->subscription?->prepaid_through_period_end,
                'past_due_days' => $store->subscription?->past_due_days ?? 0,
                'current_unpaid_invoice_id' => data_get($billingSummary, 'outstandingInvoice.id'),
                'current_unpaid_invoice' => data_get($billingSummary, 'outstandingInvoice.invoice_number'),
                'current_unpaid_invoice_amount' => data_get($billingSummary, 'outstandingInvoice.total_amount'),
                'recoverable_invoice_id' => $recoverableBillingInvoice?->id,
                'recoverable_invoice' => $recoverableBillingInvoice?->invoice_number,
                'recoverable_invoice_kind' => $recoverableBillingInvoice?->invoice_kind,
                'checkout_blocked' => (bool) data_get($billingSummary, 'checkout.blocked', false),
                'billing_override_active' => $billingOverride?->isActiveNow() ?? false,
                'billing_override' => $billingOverride,
                'payment_link_url' => data_get($billingSummary, 'outstandingInvoice.payment_link_url'),
            ],
            'shipping' => [
                'origin_summary' => $this->originSummary($store),
                'selected_couriers' => $this->selectedCouriersSummary($store),
                'readiness' => data_get($shippingEvaluation, 'status.label', 'Unknown'),
                'missing_note' => data_get($shippingEvaluation, 'status.description'),
            ],
            'notifications' => [
                'channel_toggles' => [
                    'customer_whatsapp' => (bool) $notificationSettings?->customer_whatsapp_enabled,
                    'customer_email' => (bool) $notificationSettings?->customer_email_enabled,
                    'merchant_whatsapp' => (bool) $notificationSettings?->merchant_whatsapp_enabled,
                    'merchant_email' => (bool) $notificationSettings?->merchant_email_enabled,
                ],
                'template_source' => $store->notificationTemplates->where('scope', 'store_override')->isEmpty() ? 'Using platform defaults' : 'Store overrides active',
                'outbox_counts' => [
                    'queued' => (int) ($recentOutbox[NotificationOutbox::STATUS_PENDING] ?? 0),
                    'sent' => (int) ($recentOutbox[NotificationOutbox::STATUS_SENT] ?? 0),
                    'failed' => (int) ($recentOutbox[NotificationOutbox::STATUS_FAILED] ?? 0),
                ],
            ],
            'recentOrders' => $recentOrders->all(),
            'supportNotes' => StoreSupportNote::query()
                ->where('store_id', $store->id)
                ->with('platformAdmin')
                ->latest('created_at')
                ->limit(10)
                ->get(),
            'auditSummary' => [
                'merchant' => MerchantAuditLog::query()
                    ->where('store_id', $store->id)
                    ->with('actor')
                    ->latest('created_at')
                    ->limit(8)
                    ->get(),
                'platform' => PlatformAuditLog::query()
                    ->where('store_id', $store->id)
                    ->with('actor')
                    ->latest('created_at')
                    ->limit(8)
                    ->get(),
            ],
        ];
    }

    /**
     * @return Collection<int, MerchantPaymentPlatformReview>
     */
    public function paymentKycReviews(): Collection
    {
        return MerchantPaymentPlatformReview::query()
            ->with(['store', 'paymentProviderAccount', 'onboardingProfile', 'reviewedByUser'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 WHEN status = ? THEN 1 WHEN status = ? THEN 2 ELSE 3 END', [
                MerchantPaymentPlatformReview::STATUS_PENDING,
                MerchantPaymentPlatformReview::STATUS_REJECTED,
                MerchantPaymentPlatformReview::STATUS_APPROVED,
            ])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function paymentKycReviewDetail(MerchantPaymentPlatformReview $review): array
    {
        $review->loadMissing(['store', 'paymentProviderAccount', 'onboardingProfile', 'reviewedByUser']);

        $documents = MerchantPaymentOnboardingDocument::query()
            ->where('merchant_payment_onboarding_profile_id', $review->merchant_payment_onboarding_profile_id)
            ->whereIn('document_type', [
                MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
                MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
            ])
            ->latest('id')
            ->get()
            ->groupBy('document_type')
            ->map
            ->first();

        return [
            'review' => $review,
            'store' => $review->store,
            'providerAccount' => $review->paymentProviderAccount,
            'profile' => $review->onboardingProfile,
            'ktpPhoto' => $documents->get(MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO),
            'ktpSelfiePhoto' => $documents->get(MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO),
            'providerStatusLabel' => str($review->paymentProviderAccount?->provider_status ?? PaymentProviderAccount::PROVIDER_UNKNOWN)
                ->replace('_', ' ')
                ->title()
                ->value(),
            'providerVerificationLabel' => str($review->paymentProviderAccount?->verification_status ?? PaymentProviderAccount::VERIFICATION_NOT_STARTED)
                ->replace('_', ' ')
                ->title()
                ->value(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, StoreSupportNote>
     */
    public function paginateSupportNotes(array $filters): LengthAwarePaginator
    {
        $query = StoreSupportNote::query()
            ->with(['store', 'platformAdmin'])
            ->latest('created_at');

        if (filled($filters['search'] ?? null)) {
            $search = trim((string) $filters['search']);
            $query->where(function ($nested) use ($search): void {
                $nested->where('body', 'like', '%'.$search.'%')
                    ->orWhereHas('store', fn ($storeQuery) => $storeQuery
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('handle', 'like', '%'.$search.'%'));
            });
        }

        if (filled($filters['store'] ?? null)) {
            $query->where('store_id', (int) $filters['store']);
        }

        if (filled($filters['tag'] ?? null)) {
            $query->whereJsonContains('tags_json', (string) $filters['tag']);
        }

        if (filled($filters['timeframe'] ?? null) && in_array((string) $filters['timeframe'], ['7', '30', '90'], true)) {
            $query->where('created_at', '>=', now()->subDays((int) $filters['timeframe']));
        }

        return $query->paginate(15)->withQueryString();
    }

    public function addSupportNote(Store $store, User $actor, string $body, ?array $tags = null): StoreSupportNote
    {
        return StoreSupportNote::query()->create([
            'store_id' => $store->id,
            'platform_admin_user_id' => $actor->id,
            'body' => trim($body),
            'tags_json' => collect($tags ?? [])
                ->filter(fn ($tag) => is_string($tag) && trim($tag) !== '')
                ->map(fn (string $tag) => trim($tag))
                ->values()
                ->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateAuditLogs(array $filters): LengthAwarePaginator
    {
        $merchantLogs = MerchantAuditLog::query()
            ->with(['store', 'actor'])
            ->when($this->wantsLogType($filters, 'merchant'), fn ($query) => $query)
            ->latest('created_at')
            ->get()
            ->map(fn (MerchantAuditLog $log): array => $this->normalizeAuditRow('merchant', $log));

        $platformLogs = PlatformAuditLog::query()
            ->with(['store', 'actor'])
            ->when($this->wantsLogType($filters, 'platform'), fn ($query) => $query)
            ->latest('created_at')
            ->get()
            ->map(fn (PlatformAuditLog $log): array => $this->normalizeAuditRow('platform', $log));

        $rows = collect();

        if ($this->wantsLogType($filters, 'merchant')) {
            $rows = $rows->concat($merchantLogs);
        }

        if ($this->wantsLogType($filters, 'platform')) {
            $rows = $rows->concat($platformLogs);
        }

        if (filled($filters['store'] ?? null)) {
            $rows = $rows->where('store_id', (int) $filters['store']);
        }

        if (filled($filters['actor'] ?? null)) {
            $actor = mb_strtolower(trim((string) $filters['actor']));
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower((string) $row['actor']), $actor));
        }

        if (filled($filters['action'] ?? null)) {
            $action = mb_strtolower(trim((string) $filters['action']));
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower((string) $row['action']), $action));
        }

        if (filled($filters['search'] ?? null)) {
            $search = mb_strtolower(trim((string) $filters['search']));
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower((string) $row['action']), $search)
                || str_contains(mb_strtolower((string) $row['entity']), $search)
                || str_contains(mb_strtolower((string) $row['details']), $search));
        }

        if (filled($filters['timeframe'] ?? null) && in_array((string) $filters['timeframe'], ['7', '30', '90'], true)) {
            $cutoff = now()->subDays((int) $filters['timeframe']);
            $rows = $rows->filter(fn (array $row): bool => $row['time'] instanceof Carbon && $row['time']->greaterThanOrEqualTo($cutoff));
        }

        $sorted = $rows->sortByDesc(fn (array $row) => $row['time']?->timestamp ?? 0)->values();
        $page = Paginator::resolveCurrentPage();
        $perPage = 20;

        return new Paginator(
            $sorted->forPage($page, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()],
        );
    }

    public function storeOptions(): array
    {
        return Store::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function storeTableRow(Store $store): array
    {
        return $this->storeRow($store);
    }

    public function platformPayouts(): LengthAwarePaginator
    {
        return PayoutRequest::query()->with('store')->latest('requested_at')->paginate(15);
    }

    private function applyStoreFilters($query, array $filters): void
    {
        if (filled($filters['store_status'] ?? null)) {
            $query->where('status', (string) $filters['store_status']);
        }

        if (filled($filters['domain_state'] ?? null)) {
            match ((string) $filters['domain_state']) {
                'identity_only' => $query->whereDoesntHave('domains', fn ($domainQuery) => $domainQuery->where('type', 'custom')),
                'custom_pending' => $query->whereHas('domains', fn ($domainQuery) => $domainQuery->where('type', 'custom')->where('status', '!=', 'active')),
                'custom_active' => $query->whereHas('domains', fn ($domainQuery) => $domainQuery->where('type', 'custom')->where('status', 'active')),
                default => null,
            };
        }

        if (filled($filters['payments_status'] ?? null)) {
            $value = (string) $filters['payments_status'];
            $query->where(function ($builder) use ($value): void {
                match ($value) {
                    'not_connected' => $builder
                        ->whereDoesntHave('paymentProviderAccounts')
                        ->orWhereHas('paymentProviderAccounts', fn ($paymentQuery) => $paymentQuery
                            ->whereNull('provider_account_id')
                            ->orWhere('provider_account_id', 'like', 'pending-%')),
                    'active' => $builder->whereHas('paymentProviderAccounts', fn ($paymentQuery) => $paymentQuery
                        ->where('payments_enabled', true)
                        ->where('provider_status', 'live')),
                    'rejected' => $builder->whereHas('paymentProviderAccounts', fn ($paymentQuery) => $paymentQuery
                        ->whereIn('provider_status', ['rejected', 'suspended'])
                        ->orWhereIn('verification_status', ['rejected'])),
                    'pending' => $builder->whereHas('paymentProviderAccounts', fn ($paymentQuery) => $paymentQuery
                        ->where('provider_status', '!=', 'live')
                        ->whereNotIn('provider_status', ['rejected', 'suspended'])),
                    default => null,
                };
            });
        }

        if (filled($filters['billing_state'] ?? null)) {
            $query->whereHas('subscription', fn ($subscriptionQuery) => $subscriptionQuery->where('status', (string) $filters['billing_state']));
        }

        if (filled($filters['shipping_readiness'] ?? null)) {
            $query->whereHas('shippingSettings', fn ($shippingQuery) => match ((string) $filters['shipping_readiness']) {
                'ready' => $shippingQuery->where('is_ready', true),
                'needs_attention' => $shippingQuery->where(fn ($nested) => $nested->where('is_ready', false)->orWhereNull('is_ready')),
                default => null,
            });
        }
    }

    private function paymentStatusKey(Store $store): string
    {
        return (string) data_get($this->merchantPaymentStatusService->summary($store), 'paymentStatus.key', 'not_connected');
    }

    private function billingStateKey(Store $store): string
    {
        return (string) data_get($this->merchantBillingService->summary($store), 'status.key', 'active');
    }

    private function shippingStateKey(Store $store): string
    {
        return (string) data_get($this->storeShippingReadinessService->evaluate($store), 'status.key', 'not_set_up');
    }

    /**
     * @return array<string, mixed>
     */
    private function storeRow(Store $store): array
    {
        $paymentSummary = $this->merchantPaymentStatusService->summary($store);
        $billingSummary = $this->merchantBillingService->summary($store);
        $shippingEvaluation = $this->storeShippingReadinessService->evaluate($store);
        $primaryDomain = $store->domains->firstWhere('is_primary', true)?->hostname;
        $ownerMembership = $store->storeUsers->first(fn (StoreUser $membership): bool => $membership->role === StoreUser::ROLE_ADMIN);

        return [
            'store_id' => $store->id,
            'name' => $store->name,
            'handle' => $store->handle,
            'status' => ucfirst((string) $store->status),
            'primary_domain' => $primaryDomain,
            'owner' => $this->ownerLabel($store, $ownerMembership?->user),
            'payments' => data_get($paymentSummary, 'paymentStatus.label', 'Unknown'),
            'billing' => data_get($billingSummary, 'status.label', 'Unknown'),
            'shipping' => data_get($shippingEvaluation, 'status.label', 'Unknown'),
            'created_at' => $store->created_at,
            'updated_at' => $store->updated_at,
        ];
    }

    private function recoverableBillingInvoice(Store $store): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->where('payment_provider', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->whereNotNull('payment_link_reference')
            ->latest('issued_at')
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function orderRow(Order $order): array
    {
        return [
            'store_id' => $order->store_id,
            'store_name' => $order->store?->name ?? 'Store',
            'store_handle' => $order->store?->handle ?? '',
            'order_number' => $order->order_number,
            'customer' => trim(implode(' ', array_filter([
                $order->customer?->name,
                $order->customer_email_snapshot,
            ]))),
            'payment' => $order->paymentStatusLabel(),
            'fulfillment' => $order->fulfillmentStatusLabel(),
            'total' => (int) $order->total_amount,
            'created_at' => $order->created_at,
        ];
    }

    private function ownerLabel(Store $store, ?User $adminUser): string
    {
        if ($adminUser instanceof User) {
            return trim(implode(' • ', array_filter([
                $adminUser->name,
                $adminUser->email,
            ])));
        }

        return trim(implode(' • ', array_filter([
            $store->contact_email,
            $store->contact_phone,
        ]))) ?: 'No primary contact recorded';
    }

    private function notificationHealthLabel(Collection $recentOutbox): string
    {
        if ((int) ($recentOutbox[NotificationOutbox::STATUS_FAILED] ?? 0) > 0) {
            return 'Failed messages present';
        }

        if ((int) ($recentOutbox[NotificationOutbox::STATUS_PENDING] ?? 0) > 0) {
            return 'Queued messages present';
        }

        return 'No recent delivery issues';
    }

    private function originSummary(Store $store): string
    {
        $settings = $store->shippingSettings;

        if ($settings === null) {
            return 'Origin not configured';
        }

        return trim(implode(', ', array_filter([
            $settings->origin_contact_name,
            $settings->origin_city_name,
            $settings->origin_province_name,
        ]))) ?: 'Origin not configured';
    }

    private function selectedCouriersSummary(Store $store): string
    {
        $settings = $store->shippingSettings;

        if ($settings === null || ! $settings->domestic_shipping_enabled) {
            return 'No couriers enabled';
        }

        return 'Domestic shipping enabled';
    }

    private function wantsLogType(array $filters, string $type): bool
    {
        $value = (string) ($filters['log_type'] ?? 'all');

        return $value === 'all' || $value === $type;
    }

    /**
     * @param  MerchantAuditLog|PlatformAuditLog  $log
     * @return array<string, mixed>
     */
    private function normalizeAuditRow(string $type, $log): array
    {
        return [
            'time' => $log->created_at,
            'log_type' => $type,
            'store_id' => $log->store_id,
            'store' => $log->store?->name,
            'actor' => $log->actor?->email ?? $log->actor?->name ?? 'System',
            'action' => $log->action,
            'entity' => trim(implode(' #', array_filter([$log->entity_type, $log->entity_id]))),
            'details' => json_encode($log->details_json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
    }
}
