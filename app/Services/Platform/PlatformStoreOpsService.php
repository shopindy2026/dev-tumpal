<?php

namespace App\Services\Platform;

use App\Models\NotificationOutbox;
use App\Models\NotificationTemplate;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreSubscription;
use App\Services\MerchantBillingService;
use App\Services\MerchantPaymentStatusService;
use App\Services\StoreShippingReadinessService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;

class PlatformStoreOpsService
{
    public function __construct(
        private readonly MerchantPaymentStatusService $merchantPaymentStatusService,
        private readonly MerchantBillingService $merchantBillingService,
        private readonly StoreShippingReadinessService $storeShippingReadinessService,
        private readonly PlatformAuditService $platformAuditService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $stores = Store::query()->with(['domains', 'storeUsers.user'])->latest('created_at')->get();

        $snapshots = $stores->map(fn (Store $store): array => $this->storeSnapshot($store));

        return [
            'summary' => [
                'total_stores' => $stores->count(),
                'published_stores' => $stores->where('status', 'published')->count(),
                'payments_attention' => $snapshots->where('payments.key', '!=', 'active')->count(),
                'billing_blocked' => $snapshots->whereIn('billing.state_key', ['blocked', 'suspended'])->count(),
                'shipping_attention' => $snapshots->where('shipping.is_ready', false)->count(),
            ],
            'recent_store_activity' => [
                'created' => $stores->take(5),
                'published' => $stores->where('status', 'published')->take(5)->values(),
                'recently_paid' => Order::query()->with('store')->where('payment_status', Order::PAYMENT_STATUS_PAID)->latest()->limit(5)->get(),
                'recently_blocked' => StoreSubscription::query()->with('store')->whereIn('status', [StoreSubscription::STATUS_BLOCKED, StoreSubscription::STATUS_SUSPENDED])->latest('blocked_at')->limit(5)->get(),
            ],
            'attention' => [
                'payments_pending' => $snapshots->where('payments.key', '!=', 'active')->take(5)->values(),
                'billing_blocked' => $snapshots->whereIn('billing.state_key', ['blocked', 'suspended'])->take(5)->values(),
                'shipping_attention' => $snapshots->where('shipping.is_ready', false)->take(5)->values(),
                'notification_failures' => $snapshots->where('notifications.failed_count', '>', 0)->take(5)->values(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateStores(array $filters = []): LengthAwarePaginator
    {
        $query = Store::query()->with(['domains', 'storeUsers.user'])->latest('created_at');
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->where(function ($nested) use ($search): void {
                $nested->where('name', 'like', '%'.$search.'%')
                    ->orWhere('handle', 'like', '%'.$search.'%')
                    ->orWhere('contact_email', 'like', '%'.$search.'%')
                    ->orWhereHas('domains', fn ($domainQuery) => $domainQuery->where('hostname', 'like', '%'.$search.'%'))
                    ->orWhereHas('storeUsers.user', fn ($userQuery) => $userQuery->where('email', 'like', '%'.$search.'%'));
            });
        }

        if (filled($filters['store_status'] ?? null) && $filters['store_status'] !== 'all') {
            $query->where('status', (string) $filters['store_status']);
        }

        $rows = $query->get()
            ->map(fn (Store $store): array => $this->storeSnapshot($store))
            ->filter(fn (array $row): bool => $this->matchesStoreFilters($row, $filters))
            ->values();

        return $this->paginateCollection($rows, 15);
    }

    /**
     * @return array<string, mixed>
     */
    public function storeProfile(Store $store): array
    {
        $store->loadMissing(['domains', 'storeUsers.user', 'subscription.subscriptionPlan', 'notificationSettings']);
        $snapshot = $this->storeSnapshot($store);
        $payment = $this->merchantPaymentStatusService->summary($store);
        $billing = $this->merchantBillingService->summary($store);
        $shipping = $this->storeShippingReadinessService->evaluate($store);
        $notifications = $this->notificationSummary($store);

        return [
            'store' => $store,
            'snapshot' => $snapshot,
            'payments' => $payment,
            'billing' => $billing,
            'shipping' => $shipping,
            'notifications' => $notifications,
            'domains' => $store->domains()->latest('updated_at')->get(),
            'recentOrders' => Order::query()
                ->where('store_id', $store->id)
                ->latest()
                ->limit(8)
                ->get(),
            'supportNotes' => $store->supportNotes()->with('platformAdmin')->limit(8)->get(),
            'merchantAuditLogs' => $this->platformAuditService->recentMerchant($store, 8),
            'platformAuditLogs' => $this->platformAuditService->recentPlatform($store, 8),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function storeSnapshot(Store $store): array
    {
        $store->loadMissing(['domains', 'storeUsers.user', 'subscription.subscriptionPlan', 'notificationSettings']);

        $primaryDomain = $store->domains->firstWhere('is_primary', true);
        $identityDomain = $store->domains->firstWhere('type', 'identity');
        $owner = $store->storeUsers
            ->first(fn ($membership) => $membership->role === 'admin')
            ?->user;

        $payments = $this->merchantPaymentStatusService->summary($store);
        $billing = $this->merchantBillingService->summary($store);
        $shipping = $this->storeShippingReadinessService->evaluate($store);
        $notifications = $this->notificationSummary($store);

        return [
            'store' => $store,
            'primary_domain' => $primaryDomain?->hostname,
            'identity_domain' => $identityDomain?->hostname,
            'domain_state' => $this->domainState($store->domains),
            'owner_label' => $owner?->email ?? $store->contact_email ?? 'No primary merchant contact recorded',
            'owner_name' => $owner?->name,
            'store_status_label' => ucfirst(str_replace('_', ' ', (string) $store->status)),
            'payments' => [
                'key' => data_get($payments, 'paymentStatus.key', 'not_connected'),
                'label' => data_get($payments, 'paymentStatus.label', 'Not connected'),
                'description' => data_get($payments, 'paymentStatus.description'),
                'provider' => data_get($payments, 'providerLabel', 'Xendit'),
            ],
            'billing' => [
                'state_key' => data_get($billing, 'status.key', 'active'),
                'state_label' => data_get($billing, 'status.label', 'Active'),
                'phase_label' => data_get($billing, 'phase.label', 'Standard'),
                'checkout_blocked' => (bool) data_get($billing, 'checkout.blocked', false),
                'past_due_days' => (int) data_get($billing, 'subscription.past_due_days', 0),
                'override_active' => (bool) data_get($billing, 'banner.override_active', false),
                'unpaid_invoice' => data_get($billing, 'outstandingInvoice'),
            ],
            'shipping' => [
                'is_ready' => (bool) data_get($shipping, 'isReady', false),
                'label' => data_get($shipping, 'status.label', 'Needs attention'),
                'description' => data_get($shipping, 'status.description'),
                'settings' => data_get($shipping, 'settings'),
            ],
            'notifications' => $notifications,
            'updated_at' => $store->updated_at,
            'created_at' => $store->created_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function notificationSummary(Store $store): array
    {
        $settings = $store->notificationSettings;
        $counts = NotificationOutbox::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->where('store_id', $store->id)
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $overrideCount = NotificationTemplate::query()
            ->where('store_id', $store->id)
            ->where('scope', NotificationTemplate::SCOPE_STORE_OVERRIDE)
            ->count();

        $defaultEnabled = [
            'customer_whatsapp_enabled' => true,
            'customer_email_enabled' => true,
            'merchant_whatsapp_enabled' => true,
            'merchant_email_enabled' => true,
        ];

        return [
            'settings' => $settings,
            'customer_whatsapp_enabled' => $settings?->customer_whatsapp_enabled ?? $defaultEnabled['customer_whatsapp_enabled'],
            'customer_email_enabled' => $settings?->customer_email_enabled ?? $defaultEnabled['customer_email_enabled'],
            'merchant_whatsapp_enabled' => $settings?->merchant_whatsapp_enabled ?? $defaultEnabled['merchant_whatsapp_enabled'],
            'merchant_email_enabled' => $settings?->merchant_email_enabled ?? $defaultEnabled['merchant_email_enabled'],
            'template_source_label' => $overrideCount > 0 ? $overrideCount.' store override(s)' : 'Platform defaults only',
            'queued_count' => (int) ($counts[NotificationOutbox::STATUS_PENDING] ?? 0),
            'sent_count' => (int) ($counts[NotificationOutbox::STATUS_SENT] ?? 0),
            'failed_count' => (int) ($counts[NotificationOutbox::STATUS_FAILED] ?? 0),
        ];
    }

    private function domainState(Collection $domains): string
    {
        $customDomains = $domains->where('type', '!=', 'identity');

        if ($customDomains->isEmpty()) {
            return 'identity_only';
        }

        if ($customDomains->contains(fn (StoreDomain $domain): bool => $domain->status === 'active')) {
            return 'custom_active';
        }

        return 'custom_pending';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $row
     */
    private function matchesStoreFilters(array $row, array $filters): bool
    {
        if (($filters['payments_status'] ?? 'all') !== 'all' && ! $this->matchesPaymentsFilter($row, (string) $filters['payments_status'])) {
            return false;
        }

        if (($filters['billing_state'] ?? 'all') !== 'all' && data_get($row, 'billing.state_key') !== $filters['billing_state']) {
            return false;
        }

        if (($filters['shipping_readiness'] ?? 'all') !== 'all') {
            $expectedReady = $filters['shipping_readiness'] === 'ready';

            if ((bool) data_get($row, 'shipping.is_ready') !== $expectedReady) {
                return false;
            }
        }

        if (($filters['domain_state'] ?? 'all') !== 'all' && data_get($row, 'domain_state') !== $filters['domain_state']) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function matchesPaymentsFilter(array $row, string $filter): bool
    {
        $key = (string) data_get($row, 'payments.key', 'not_connected');

        return match ($filter) {
            'not_connected' => in_array($key, ['not_connected', 'draft'], true),
            'pending' => in_array($key, ['pending_review', 'pending_verification', 'needs_action', 'suspended'], true),
            'active' => $key === 'active',
            'rejected' => $key === 'rejected',
            default => true,
        };
    }

    private function paginateCollection(Collection $rows, int $perPage): LengthAwarePaginator
    {
        $page = max(1, (int) request()->integer('page', 1));
        $slice = $rows->forPage($page, $perPage)->values();

        return new Paginator(
            $slice,
            $rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }
}
