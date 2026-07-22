<?php

namespace App\Services;

use App\Models\BillingOverride;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class MerchantBillingService
{
    public function __construct(
        private readonly MerchantBillingLifecycleService $merchantBillingLifecycleService,
        private readonly SystemSettingsService $systemSettingsService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Store $store): array
    {
        $subscription = $this->merchantBillingLifecycleService->syncForStore($store);
        $subscription->loadMissing('subscriptionPlan');

        $outstandingInvoice = $this->outstandingInvoice($subscription);
        $recentInvoices = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->latest('issued_at')
            ->limit(5)
            ->get();
        $banner = $this->bannerFromSubscription($subscription, $outstandingInvoice);
        $phase = $subscription->current_phase;
        $currentPrice = $this->currentPriceForPhase($subscription->subscriptionPlan, $phase);

        $prepayOptions = $this->prepayOptions($subscription);

        return [
            'subscription' => $subscription,
            'phase' => [
                'key' => $phase,
                'label' => $this->phaseLabel($phase),
                'headline' => $this->phaseHeadline($subscription),
                'pricing_label' => $this->pricingLabel($phase),
                'current_price_amount' => $currentPrice,
                'month_position' => $this->introMonthPosition($subscription),
            ],
            'status' => [
                'key' => $banner['status_key'] ?? $subscription->status,
                'label' => $this->statusLabel($subscription, $banner),
                'color' => $this->statusColor($subscription, $banner),
                'description' => $this->statusDescription($subscription, $outstandingInvoice, $banner),
            ],
            'checkout' => [
                'blocked' => in_array($subscription->status, [StoreSubscription::STATUS_BLOCKED, StoreSubscription::STATUS_SUSPENDED], true) && ! ($banner['override_active'] ?? false),
                'at_risk' => ($banner['tone'] ?? null) === 'warning' || ($banner['override_active'] ?? false),
                'risk_label' => $this->checkoutRiskLabel($subscription, $banner),
                'generic_block_message' => 'Checkout is temporarily unavailable for this store.',
            ],
            'next_invoice_at' => $subscription->next_invoice_at,
            'outstandingInvoice' => $outstandingInvoice,
            'recentInvoices' => $recentInvoices,
            'prepayOptions' => $prepayOptions,
            'banner' => $banner,
            'support' => [
                'headline' => $this->supportHeadline($subscription, $banner),
                'body' => $this->supportBody($subscription, $banner),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SubscriptionInvoice>
     */
    public function paginateInvoices(Store $store, array $filters = []): LengthAwarePaginator
    {
        $this->merchantBillingLifecycleService->syncForStore($store);

        $query = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->latest('issued_at');

        if (filled($filters['search'] ?? null)) {
            $query->where('invoice_number', 'like', '%'.trim((string) $filters['search']).'%');
        }

        if (in_array((string) ($filters['status'] ?? ''), [
            SubscriptionInvoice::STATUS_UNPAID,
            SubscriptionInvoice::STATUS_PAID,
            SubscriptionInvoice::STATUS_PAST_DUE,
            SubscriptionInvoice::STATUS_VOIDED,
            SubscriptionInvoice::STATUS_EXPIRED,
        ], true)) {
            $query->where('status', (string) $filters['status']);
        }

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('issued_at', '>=', (string) $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('issued_at', '<=', (string) $filters['date_to']);
        }

        return $query->paginate(15)->withQueryString();
    }

    /**
     * @return array<string, mixed>
     */
    public function invoiceDetail(SubscriptionInvoice $invoice): array
    {
        $invoice->loadMissing(['storeSubscription.subscriptionPlan', 'prepayOrder']);
        $subscription = $this->merchantBillingLifecycleService->sync($invoice->storeSubscription);
        $invoice = $invoice->fresh(['storeSubscription.subscriptionPlan', 'prepayOrder']);
        $banner = $this->bannerFromSubscription($subscription, $this->outstandingInvoice($subscription));

        return [
            'invoice' => $invoice,
            'subscription' => $subscription,
            'amountBreakdown' => [
                'subtotal_amount' => (int) $invoice->subtotal_amount,
                'discount_amount' => (int) $invoice->discount_amount,
                'total_amount' => (int) $invoice->total_amount,
                'currency' => $invoice->currency,
            ],
            'payment' => [
                'is_payable' => $invoice->isPayable(),
                'payment_link_url' => $invoice->payment_link_url,
                'status_label' => $invoice->statusLabel(),
                'status_color' => $invoice->statusColor(),
            ],
            'banner' => $banner,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function prepayContext(Store $store, ?int $selectedMonths = null): array
    {
        $subscription = $this->merchantBillingLifecycleService->syncForStore($store);
        $subscription->loadMissing('subscriptionPlan');
        $options = $this->prepayOptions($subscription);
        $allowedMonths = collect($options)->pluck('months')->all();
        $selectedMonths = in_array($selectedMonths, $allowedMonths, true)
            ? $selectedMonths
            : ($allowedMonths[0] ?? 0);

        return [
            'subscription' => $subscription,
            'currentPhaseLabel' => $this->phaseLabel($subscription->current_phase),
            'currentStatusLabel' => $subscription->labelForStatus(),
            'nextInvoiceAt' => $subscription->next_invoice_at,
            'outstandingInvoice' => $this->outstandingInvoice($subscription),
            'options' => $options,
            'selectedMonths' => $selectedMonths,
            'selectedPreview' => $selectedMonths > 0 ? $this->prepayPreview($subscription, $selectedMonths) : null,
        ];
    }

    /**
     * @return array{blocked: bool, override_active: bool, banner: ?array<string, mixed>, message: ?string}
     */
    public function checkoutState(Store $store): array
    {
        $subscription = $this->merchantBillingLifecycleService->syncForStore($store);
        $invoice = $this->outstandingInvoice($subscription);
        $banner = $this->bannerFromSubscription($subscription, $invoice);
        $blocked = in_array($subscription->status, [StoreSubscription::STATUS_BLOCKED, StoreSubscription::STATUS_SUSPENDED], true) && ! ($banner['override_active'] ?? false);

        return [
            'blocked' => $blocked,
            'override_active' => (bool) ($banner['override_active'] ?? false),
            'banner' => $banner,
            'message' => $blocked ? 'Checkout is temporarily unavailable for this store.' : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function banner(Store $store): ?array
    {
        $subscription = $this->merchantBillingLifecycleService->syncForStore($store);

        return $this->bannerFromSubscription($subscription, $this->outstandingInvoice($subscription));
    }

    public function prepayPreview(StoreSubscription $subscription, int $months): array
    {
        $subscription->loadMissing('subscriptionPlan');
        $plan = $subscription->subscriptionPlan;
        $startsFromPeriod = $this->prepayCoverageStart($subscription);
        $cursor = $startsFromPeriod->copy();
        $grossAmount = 0;

        for ($i = 0; $i < $months; $i++) {
            $phase = $this->merchantBillingLifecycleService->phaseAt($subscription, $cursor);
            $grossAmount += $plan->monthlyAmountForPhase($phase);
            $cursor = $cursor->copy()->addMonth();
        }

        $discountBps = $this->systemSettingsService->prepayDiscountBps($months);
        $discountAmount = intdiv($grossAmount * $discountBps, 10000);
        $netAmount = max(0, $grossAmount - $discountAmount);
        $discountPercentage = $discountBps / 100;

        return [
            'months' => $months,
            'label' => $months.' months',
            'discount_bps' => $discountBps,
            'discount_percentage' => $discountPercentage,
            'gross_amount' => $grossAmount,
            'discount_amount' => $discountAmount,
            'net_amount' => $netAmount,
            'starts_from_period' => $startsFromPeriod,
            'covers_until_period' => $startsFromPeriod->copy()->addMonths($months),
            'discount_label' => $discountPercentage > 0
                ? rtrim(rtrim(number_format($discountPercentage, 2, '.', ''), '0'), '.').'% off'
                : 'No extra discount',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function prepayOptions(StoreSubscription $subscription): array
    {
        return collect($this->systemSettingsService->allowedPrepayMonths())
            ->map(fn (int $months) => $this->prepayPreview($subscription, $months))
            ->values()
            ->all();
    }

    private function outstandingInvoice(StoreSubscription $subscription): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()
            ->where('store_subscription_id', $subscription->id)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->orderByRaw('CASE WHEN invoice_kind = ? THEN 0 ELSE 1 END', [SubscriptionInvoice::KIND_RECURRING])
            ->orderBy('due_at')
            ->first();
    }

    private function currentPriceForPhase(SubscriptionPlan $plan, string $phase): int
    {
        return match ($phase) {
            StoreSubscription::PHASE_TRIAL => 0,
            default => $plan->monthlyAmountForPhase($phase),
        };
    }

    private function phaseLabel(string $phase): string
    {
        return match ($phase) {
            StoreSubscription::PHASE_TRIAL => 'Trial',
            StoreSubscription::PHASE_INTRO => 'Intro',
            default => 'Standard',
        };
    }

    private function phaseHeadline(StoreSubscription $subscription): string
    {
        return match ($subscription->current_phase) {
            StoreSubscription::PHASE_TRIAL => 'Trial: ends on '.$subscription->trial_ends_at?->format('d M Y'),
            StoreSubscription::PHASE_INTRO => 'Intro pricing: month '.$this->introMonthPosition($subscription).' of 3',
            default => 'Standard pricing: active from '.$subscription->intro_ends_at?->format('d M Y'),
        };
    }

    private function introMonthPosition(StoreSubscription $subscription): int
    {
        if ($subscription->current_phase !== StoreSubscription::PHASE_INTRO) {
            return 0;
        }

        $month = 1;
        $cursor = $subscription->trial_ends_at?->copy();

        while ($cursor instanceof Carbon && $cursor->copy()->addMonth()->lte(now()) && $month < 3) {
            $cursor = $cursor->copy()->addMonth();
            $month++;
        }

        return $month;
    }

    private function pricingLabel(string $phase): string
    {
        return match ($phase) {
            StoreSubscription::PHASE_TRIAL => 'Free trial',
            StoreSubscription::PHASE_INTRO => 'Intro pricing',
            default => 'Standard pricing',
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function bannerFromSubscription(StoreSubscription $subscription, ?SubscriptionInvoice $invoice): ?array
    {
        $override = $this->merchantBillingLifecycleService->activeOverride($subscription);
        $overrideActive = $override instanceof BillingOverride;
        $now = now();

        if ($overrideActive && $invoice instanceof SubscriptionInvoice && $invoice->status === SubscriptionInvoice::STATUS_PAST_DUE) {
            return [
                'tone' => 'info',
                'title' => __('Billing override active'),
                'body' => __('A temporary billing override is keeping checkout available while payment is still outstanding.'),
                'status_key' => 'override_active',
                'override_active' => true,
                'primary_action_label' => __('Pay invoice'),
                'primary_action_href' => '/admin/billing/invoices/'.$invoice->id,
            ];
        }

        if ($subscription->status === StoreSubscription::STATUS_SUSPENDED) {
            return [
                'tone' => 'danger',
                'title' => __('Subscription suspended'),
                'body' => __('Billing has been unpaid beyond the covered period. Pay the outstanding invoice to reactivate from the payment date.'),
                'status_key' => 'suspended',
                'override_active' => false,
                'primary_action_label' => __('View invoice'),
                'primary_action_href' => $invoice ? '/admin/billing/invoices/'.$invoice->id : '/admin/billing',
            ];
        }

        if ($subscription->status === StoreSubscription::STATUS_BLOCKED) {
            return [
                'tone' => 'danger',
                'title' => __('Checkout blocked'),
                'body' => __('Checkout is currently blocked because billing is overdue. Pay the outstanding invoice to re-enable checkout.'),
                'status_key' => 'blocked',
                'override_active' => false,
                'primary_action_label' => __('View invoice'),
                'primary_action_href' => $invoice ? '/admin/billing/invoices/'.$invoice->id : '/admin/billing',
            ];
        }

        if ($subscription->status === StoreSubscription::STATUS_PAST_DUE && $invoice instanceof SubscriptionInvoice) {
            return [
                'tone' => 'warning',
                'title' => __('Past due, still in grace'),
                'body' => __('Billing is overdue. Checkout will be blocked after :date if payment is not received.', [
                    'date' => $subscription->grace_ends_at?->format('d M Y'),
                ]),
                'status_key' => 'past_due',
                'override_active' => false,
                'primary_action_label' => __('Pay invoice'),
                'primary_action_href' => '/admin/billing/invoices/'.$invoice->id,
            ];
        }

        if ($invoice instanceof SubscriptionInvoice && $invoice->due_at instanceof Carbon && $invoice->due_at->gt($now) && $invoice->due_at->diffInDays($now) <= 3) {
            return [
                'tone' => 'warning',
                'title' => __('Payment due soon'),
                'body' => __('Your current billing invoice is due on :date. Pay it before the due date to avoid interruption.', [
                    'date' => $invoice->due_at->format('d M Y'),
                ]),
                'status_key' => 'due_soon',
                'override_active' => false,
                'primary_action_label' => __('Pay invoice'),
                'primary_action_href' => '/admin/billing/invoices/'.$invoice->id,
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $banner
     */
    private function statusLabel(StoreSubscription $subscription, ?array $banner): string
    {
        return match (true) {
            ($banner['status_key'] ?? null) === 'override_active' => __('Billing override active'),
            $subscription->status === StoreSubscription::STATUS_SUSPENDED => __('Subscription suspended'),
            $subscription->status === StoreSubscription::STATUS_BLOCKED => __('Checkout blocked'),
            $subscription->status === StoreSubscription::STATUS_PAST_DUE => __('Past due'),
            $subscription->current_phase === StoreSubscription::PHASE_TRIAL => __('Trial active'),
            $subscription->current_phase === StoreSubscription::PHASE_INTRO => __('Intro pricing active'),
            default => __('Standard billing active'),
        };
    }

    /**
     * @param  array<string, mixed>|null  $banner
     */
    private function statusColor(StoreSubscription $subscription, ?array $banner): string
    {
        return match (true) {
            ($banner['status_key'] ?? null) === 'override_active' => 'info',
            $subscription->status === StoreSubscription::STATUS_SUSPENDED => 'danger',
            $subscription->status === StoreSubscription::STATUS_BLOCKED => 'danger',
            $subscription->status === StoreSubscription::STATUS_PAST_DUE => 'warning',
            $subscription->current_phase === StoreSubscription::PHASE_TRIAL => 'gray',
            default => 'success',
        };
    }

    /**
     * @param  array<string, mixed>|null  $banner
     */
    private function statusDescription(StoreSubscription $subscription, ?SubscriptionInvoice $invoice, ?array $banner): string
    {
        if (($banner['status_key'] ?? null) === 'override_active') {
            return __('An override is temporarily protecting checkout while the current invoice is still unpaid.');
        }

        if ($subscription->status === StoreSubscription::STATUS_BLOCKED) {
            return __('Checkout is blocked until the overdue subscription invoice is paid.');
        }

        if ($subscription->status === StoreSubscription::STATUS_SUSPENDED) {
            return __('Subscription is suspended. Paying the overdue invoice restarts billing from the payment date.');
        }

        if ($subscription->status === StoreSubscription::STATUS_PAST_DUE) {
            return __('Billing is overdue and still inside the grace window.');
        }

        if ($invoice instanceof SubscriptionInvoice && $invoice->isPayable()) {
            return __('A billing invoice is open for this store. Pay it before the due date to avoid interruption.');
        }

        return __('Billing is currently covered and checkout is not blocked by subscription status.');
    }

    /**
     * @param  array<string, mixed>|null  $banner
     */
    private function checkoutRiskLabel(StoreSubscription $subscription, ?array $banner): string
    {
        if (($banner['status_key'] ?? null) === 'override_active') {
            return __('Checkout protected by override');
        }

        return match ($subscription->status) {
            StoreSubscription::STATUS_SUSPENDED => __('Subscription suspended'),
            StoreSubscription::STATUS_BLOCKED => __('Checkout blocked'),
            StoreSubscription::STATUS_PAST_DUE => __('Checkout at risk'),
            default => $banner !== null ? __('Checkout at risk') : __('Checkout not at risk'),
        };
    }

    /**
     * @param  array<string, mixed>|null  $banner
     */
    private function supportHeadline(StoreSubscription $subscription, ?array $banner): string
    {
        if (($banner['status_key'] ?? null) === 'override_active') {
            return __('Billing override is temporary');
        }

        return match ($subscription->status) {
            StoreSubscription::STATUS_SUSPENDED => __('Pay the overdue invoice to reactivate billing'),
            StoreSubscription::STATUS_BLOCKED => __('Pay the overdue invoice to restore checkout'),
            StoreSubscription::STATUS_PAST_DUE => __('Resolve the overdue invoice before grace ends'),
            default => __('Prepay or pay invoices on time to avoid interruption'),
        };
    }

    /**
     * @param  array<string, mixed>|null  $banner
     */
    private function supportBody(StoreSubscription $subscription, ?array $banner): string
    {
        if (($banner['status_key'] ?? null) === 'override_active') {
            return __('Checkout is currently allowed because an override is active, but the outstanding invoice still needs payment before the override ends.');
        }

        return match ($subscription->status) {
            StoreSubscription::STATUS_SUSPENDED => __('Customers can still browse, but checkout stays blocked. When you pay, billing restarts from the payment date.'),
            StoreSubscription::STATUS_BLOCKED => __('Customers can still browse, but checkout stays blocked until billing is brought current.'),
            StoreSubscription::STATUS_PAST_DUE => __('Customers can still browse and checkout is still inside grace, but the overdue invoice must be paid before the grace deadline.'),
            default => __('You can pay outstanding invoices or prepay ahead to reduce billing interruption risk.'),
        };
    }

    private function prepayCoverageStart(StoreSubscription $subscription): Carbon
    {
        $outstandingRecurring = SubscriptionInvoice::query()
            ->where('store_subscription_id', $subscription->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->oldest('billing_period_starts_at')
            ->first();

        if ($outstandingRecurring instanceof SubscriptionInvoice && $outstandingRecurring->billing_period_starts_at instanceof Carbon) {
            return $outstandingRecurring->billing_period_starts_at->copy();
        }

        $coverageEnd = $this->merchantBillingLifecycleService->coverageEnd($subscription);

        if ($coverageEnd instanceof Carbon) {
            return $coverageEnd->copy();
        }

        return $subscription->trial_ends_at->copy();
    }
}
