<?php

namespace App\Services;

use App\Models\BillingOverride;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MerchantBillingLifecycleService
{
    private const RECURRING_INVOICE_LEAD_DAYS = 7;

    public function __construct(
        private readonly EnsureStoreBillingDefaultsService $ensureStoreBillingDefaultsService,
        private readonly SystemSettingsService $systemSettingsService,
    ) {}

    public function syncForStore(Store $store): StoreSubscription
    {
        $subscription = $this->ensureStoreBillingDefaultsService->ensureForStore($store);

        return $this->sync($subscription);
    }

    public function sync(StoreSubscription $subscription): StoreSubscription
    {
        return DB::transaction(function () use ($subscription): StoreSubscription {
            /** @var StoreSubscription $locked */
            $locked = StoreSubscription::query()
                ->with(['subscriptionPlan', 'invoices'])
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            $plan = $locked->subscriptionPlan ?? $this->ensureStoreBillingDefaultsService->ensureDefaultPlan();
            $now = now();
            $currentPhase = $this->phaseAt($locked, $now);
            $coverageEnd = $this->coverageEnd($locked);
            $activeOverride = $this->activeOverride($locked, $now);
            $currentInvoice = $this->ensureCurrentRecurringInvoice($locked, $plan, $coverageEnd, $now);

            $status = StoreSubscription::STATUS_ACTIVE;
            $pastDueSince = null;
            $pastDueDays = 0;
            $graceEndsAt = null;
            $blockedAt = null;

            if ($currentInvoice instanceof SubscriptionInvoice && $currentInvoice->isPayable() && $now->greaterThan($currentInvoice->due_at)) {
                if ($currentInvoice->status !== SubscriptionInvoice::STATUS_PAST_DUE) {
                    $currentInvoice->forceFill([
                        'status' => SubscriptionInvoice::STATUS_PAST_DUE,
                    ])->save();
                }

                $pastDueSince = $currentInvoice->due_at->copy();
                $pastDueDays = max(1, $currentInvoice->due_at->copy()->startOfDay()->diffInDays($now->copy()->startOfDay()));
                $graceEndsAt = $currentInvoice->due_at->copy()->addDays($this->systemSettingsService->gracePeriodDays());

                if ($now->greaterThan($graceEndsAt) && ! $activeOverride) {
                    $status = $this->isSuspendedInvoice($currentInvoice, $now)
                        ? StoreSubscription::STATUS_SUSPENDED
                        : StoreSubscription::STATUS_BLOCKED;
                    $blockedAt = $graceEndsAt->copy()->addSecond();
                } elseif (! $activeOverride) {
                    $status = StoreSubscription::STATUS_PAST_DUE;
                }
            }

            $nextInvoiceAt = $this->nextInvoiceAt($locked, $currentInvoice, $coverageEnd, $now);

            $locked->forceFill([
                'subscription_plan_id' => $plan->id,
                'status' => $status,
                'current_phase' => $currentPhase,
                'next_invoice_at' => $nextInvoiceAt,
                'past_due_since' => $pastDueSince,
                'past_due_days' => $pastDueDays,
                'grace_ends_at' => $graceEndsAt,
                'blocked_at' => $blockedAt,
                'last_evaluated_at' => $now,
            ])->save();

            return $locked->fresh(['subscriptionPlan']);
        });
    }

    public function phaseAt(StoreSubscription $subscription, Carbon $moment): string
    {
        if ($moment->lt($subscription->trial_ends_at)) {
            return StoreSubscription::PHASE_TRIAL;
        }

        if ($subscription->intro_ends_at instanceof Carbon && $moment->lt($subscription->intro_ends_at)) {
            return StoreSubscription::PHASE_INTRO;
        }

        return StoreSubscription::PHASE_STANDARD;
    }

    public function nextInvoiceAt(
        StoreSubscription $subscription,
        ?SubscriptionInvoice $currentInvoice = null,
        ?Carbon $coverageEnd = null,
        ?Carbon $now = null,
    ): ?Carbon {
        $now ??= now();
        $coverageEnd ??= $this->coverageEnd($subscription);

        if ($now->lt($subscription->trial_ends_at)) {
            return $subscription->trial_ends_at?->copy();
        }

        if ($currentInvoice instanceof SubscriptionInvoice && $currentInvoice->isPayable()) {
            return $currentInvoice->due_at?->copy();
        }

        if ($coverageEnd instanceof Carbon && $coverageEnd->gt($now)) {
            return $coverageEnd->copy();
        }

        return $coverageEnd?->copy() ?? $subscription->trial_ends_at?->copy();
    }

    public function coverageEnd(StoreSubscription $subscription): ?Carbon
    {
        $dates = collect([
            $subscription->current_period_ends_at,
            $subscription->prepaid_through_period_end,
        ])->filter(fn ($value) => $value instanceof Carbon);

        /** @var Carbon|null $date */
        $date = $dates->sort()->last();

        return $date?->copy();
    }

    public function activeOverride(StoreSubscription $subscription, ?Carbon $now = null): ?BillingOverride
    {
        $now ??= now();

        return $subscription->store->billingOverrides()
            ->where('type', BillingOverride::TYPE_CHECKOUT_ENABLE)
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->latest('ends_at')
            ->first();
    }

    public function markRecurringInvoicePaid(StoreSubscription $subscription, SubscriptionInvoice $invoice): void
    {
        $paidAt = $invoice->paid_at instanceof Carbon ? $invoice->paid_at->copy() : now();
        $restartFromPaymentDate = $invoice->billing_period_ends_at instanceof Carbon
            && $paidAt->greaterThan($invoice->billing_period_ends_at);
        $periodStartsAt = $restartFromPaymentDate
            ? $paidAt
            : $invoice->billing_period_starts_at;
        $periodEndsAt = $restartFromPaymentDate
            ? $paidAt->copy()->addMonth()
            : $invoice->billing_period_ends_at;

        $subscription->forceFill([
            'current_period_starts_at' => $periodStartsAt,
            'current_period_ends_at' => $periodEndsAt,
            'past_due_since' => null,
            'past_due_days' => 0,
            'grace_ends_at' => null,
            'blocked_at' => null,
            'status' => StoreSubscription::STATUS_ACTIVE,
        ])->save();
    }

    public function applyPrepaidCoverage(StoreSubscription $subscription, Carbon $coverageEnd): void
    {
        $currentCoverage = $this->coverageEnd($subscription);
        $effectiveCoverage = $currentCoverage instanceof Carbon && $currentCoverage->gt($coverageEnd)
            ? $currentCoverage
            : $coverageEnd;

        $subscription->forceFill([
            'prepaid_through_period_end' => $effectiveCoverage,
            'past_due_since' => null,
            'past_due_days' => 0,
            'grace_ends_at' => null,
            'blocked_at' => null,
            'status' => StoreSubscription::STATUS_ACTIVE,
        ])->save();
    }

    public function voidCoveredRecurringInvoices(StoreSubscription $subscription, Carbon $from, Carbon $until): void
    {
        SubscriptionInvoice::query()
            ->where('store_subscription_id', $subscription->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->whereNotNull('billing_period_starts_at')
            ->where('billing_period_starts_at', '>=', $from)
            ->where('billing_period_starts_at', '<', $until)
            ->get()
            ->each(function (SubscriptionInvoice $invoice): void {
                $invoice->forceFill([
                    'status' => SubscriptionInvoice::STATUS_VOIDED,
                    'voided_at' => now(),
                ])->save();
            });
    }

    private function isSuspendedInvoice(SubscriptionInvoice $invoice, Carbon $now): bool
    {
        return $invoice->billing_period_ends_at instanceof Carbon
            && $now->greaterThan($invoice->billing_period_ends_at);
    }

    private function ensureCurrentRecurringInvoice(
        StoreSubscription $subscription,
        SubscriptionPlan $plan,
        ?Carbon $coverageEnd,
        Carbon $now,
    ): ?SubscriptionInvoice {
        $openInvoice = SubscriptionInvoice::query()
            ->where('store_subscription_id', $subscription->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->oldest('billing_period_starts_at')
            ->first();

        if ($openInvoice instanceof SubscriptionInvoice) {
            return $openInvoice;
        }

        $periodStart = $coverageEnd instanceof Carbon
            ? $coverageEnd->copy()
            : $subscription->trial_ends_at->copy();

        if ($periodStart->gt($now) && $now->diffInDays($periodStart) > self::RECURRING_INVOICE_LEAD_DAYS) {
            return null;
        }

        $existing = SubscriptionInvoice::query()
            ->where('store_subscription_id', $subscription->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->where('billing_period_starts_at', $periodStart)
            ->first();

        if ($existing instanceof SubscriptionInvoice) {
            return $existing;
        }

        $phase = $this->phaseAt($subscription, $periodStart->copy());
        $amount = $plan->monthlyAmountForPhase($phase);

        return SubscriptionInvoice::query()->create([
            'store_id' => $subscription->store_id,
            'store_subscription_id' => $subscription->id,
            'invoice_number' => $this->generateInvoiceNumber(),
            'invoice_kind' => SubscriptionInvoice::KIND_RECURRING,
            'phase_snapshot' => $phase,
            'price_snapshot_json' => [
                'phase' => $phase,
                'monthly_amount' => $amount,
                'currency' => $plan->currency,
            ],
            'billing_period_starts_at' => $periodStart,
            'billing_period_ends_at' => $periodStart->copy()->addMonth(),
            'subtotal_amount' => $amount,
            'discount_amount' => 0,
            'total_amount' => $amount,
            'currency' => $plan->currency,
            'status' => SubscriptionInvoice::STATUS_UNPAID,
            'payment_link_url' => null,
            'payment_link_reference' => null,
            'payment_provider' => null,
            'provider_payload_json' => null,
            'issued_at' => $now,
            'due_at' => $periodStart,
            'paid_at' => null,
            'expired_at' => null,
            'voided_at' => null,
            'notes' => 'Recurring subscription invoice.',
        ]);
    }

    private function generateInvoiceNumber(): string
    {
        return 'SUBINV-'.Str::upper(Str::random(10));
    }
}
