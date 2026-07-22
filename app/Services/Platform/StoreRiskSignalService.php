<?php

namespace App\Services\Platform;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreRiskFlag;
use App\Models\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class StoreRiskSignalService
{
    /**
     * @return Collection<int, StoreRiskFlag>
     */
    public function refresh(Store $store): Collection
    {
        $now = now();
        $signals = collect([
            $this->paymentFailureBurstSignal($store),
            $this->paymentFailureRateSignal($store),
            $this->refundRateSignal($store),
            $this->unshippedPaidOrdersSignal($store),
            $this->riskyProductKeywordSignal($store),
            $this->reusedContactEmailSignal($store),
            $this->reusedContactPhoneSignal($store),
        ])->filter()->values();

        $existing = StoreRiskFlag::query()
            ->where('store_id', $store->id)
            ->get()
            ->keyBy('signal_key');

        $activeKeys = [];

        foreach ($signals as $signal) {
            $activeKeys[] = $signal['signal_key'];

            /** @var StoreRiskFlag $flag */
            $flag = $existing->get($signal['signal_key']) ?? new StoreRiskFlag(['store_id' => $store->id, 'signal_key' => $signal['signal_key']]);
            $flag->store_id = $store->id;
            $flag->category = $signal['category'];
            $flag->signal_label = $signal['signal_label'];
            $flag->points = $signal['points'];
            $flag->status = StoreRiskFlag::STATUS_ACTIVE;
            $flag->observed_value = $signal['observed_value'];
            $flag->context_json = $signal['context_json'];
            $flag->explanation = $signal['explanation'];
            $flag->first_detected_at ??= $now;
            $flag->last_detected_at = $now;
            $flag->resolved_at = null;
            $flag->ignored_at = null;
            $flag->save();
        }

        foreach ($existing as $signalKey => $flag) {
            if (in_array($signalKey, $activeKeys, true)) {
                continue;
            }

            if ($flag->status === StoreRiskFlag::STATUS_ACTIVE) {
                $flag->status = StoreRiskFlag::STATUS_RESOLVED;
                $flag->resolved_at = $now;
                $flag->save();
            }
        }

        return StoreRiskFlag::query()
            ->where('store_id', $store->id)
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('points')
            ->orderBy('signal_label')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function paymentFailureBurstSignal(Store $store): ?array
    {
        $windowStartsAt = now()->subDay();
        $failedCount = PaymentAttempt::query()
            ->whereHas('paymentIntent', fn ($query) => $query->where('store_id', $store->id))
            ->whereIn('status', [PaymentAttempt::STATUS_FAILED, PaymentAttempt::STATUS_EXPIRED])
            ->where('created_at', '>=', $windowStartsAt)
            ->count();

        if ($failedCount < 5) {
            return null;
        }

        return [
            'category' => 'payments',
            'signal_key' => 'payment_failure_burst',
            'signal_label' => 'Payment failure burst',
            'points' => 20,
            'observed_value' => $failedCount.' failed or expired attempts in the last 24 hours',
            'context_json' => [
                'window' => '24h',
                'failed_attempt_count' => $failedCount,
            ],
            'explanation' => 'Recent payment attempts show a concentrated burst of failed or expired checkouts.',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function paymentFailureRateSignal(Store $store): ?array
    {
        $windowStartsAt = now()->subDays(7);
        $attempts = PaymentAttempt::query()
            ->whereHas('paymentIntent', fn ($query) => $query->where('store_id', $store->id))
            ->where('created_at', '>=', $windowStartsAt)
            ->whereIn('status', [
                PaymentAttempt::STATUS_PENDING,
                PaymentAttempt::STATUS_PAID,
                PaymentAttempt::STATUS_EXPIRED,
                PaymentAttempt::STATUS_FAILED,
            ])
            ->get(['status']);

        $total = $attempts->count();

        if ($total < 5) {
            return null;
        }

        $failed = $attempts->whereIn('status', [PaymentAttempt::STATUS_FAILED, PaymentAttempt::STATUS_EXPIRED])->count();
        $rate = $failed / max(1, $total);

        if ($rate < 0.6) {
            return null;
        }

        return [
            'category' => 'payments',
            'signal_key' => 'payment_failure_rate_high',
            'signal_label' => 'High payment failure rate',
            'points' => 20,
            'observed_value' => $failed.' of '.$total.' recent attempts failed or expired',
            'context_json' => [
                'window' => '7d',
                'attempt_count' => $total,
                'failed_attempt_count' => $failed,
                'failure_rate' => round($rate, 2),
            ],
            'explanation' => 'A large share of recent payment attempts did not complete successfully.',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function refundRateSignal(Store $store): ?array
    {
        $windowStartsAt = now()->subDays(30);
        $recentTransactions = Transaction::query()
            ->where('store_id', $store->id)
            ->whereIn('status', [Transaction::STATUS_PAID, Transaction::STATUS_PARTIALLY_REFUNDED, Transaction::STATUS_REFUNDED])
            ->where(function ($query) use ($windowStartsAt): void {
                $query->where('paid_at', '>=', $windowStartsAt)
                    ->orWhere('created_at', '>=', $windowStartsAt);
            })
            ->count();

        if ($recentTransactions < 4) {
            return null;
        }

        $recentRefunds = Refund::query()
            ->where('store_id', $store->id)
            ->whereNotIn('status', [Refund::STATUS_FAILED, Refund::STATUS_REJECTED])
            ->where(function ($query) use ($windowStartsAt): void {
                $query->where('requested_at', '>=', $windowStartsAt)
                    ->orWhere('created_at', '>=', $windowStartsAt);
            })
            ->count();

        $rate = $recentRefunds / max(1, $recentTransactions);

        if ($rate < 0.3) {
            return null;
        }

        return [
            'category' => 'payments',
            'signal_key' => 'refund_rate_high',
            'signal_label' => 'High refund rate',
            'points' => 15,
            'observed_value' => $recentRefunds.' refund record(s) across '.$recentTransactions.' recent paid transaction(s)',
            'context_json' => [
                'window' => '30d',
                'transaction_count' => $recentTransactions,
                'refund_count' => $recentRefunds,
                'refund_rate' => round($rate, 2),
            ],
            'explanation' => 'Recent refund activity is high relative to recent paid transaction volume.',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function unshippedPaidOrdersSignal(Store $store): ?array
    {
        $olderThan = now()->subDays(3);
        $count = Order::query()
            ->where('store_id', $store->id)
            ->whereIn('payment_status', [Order::PAYMENT_STATUS_PAID, Order::PAYMENT_STATUS_PARTIALLY_REFUNDED])
            ->where('created_at', '<=', $olderThan)
            ->where(function ($query): void {
                $query->whereDoesntHave('shipment')
                    ->orWhereHas('shipment', fn ($shipmentQuery) => $shipmentQuery->where('status', '!=', 'shipped'));
            })
            ->count();

        if ($count < 3) {
            return null;
        }

        return [
            'category' => 'fulfillment',
            'signal_key' => 'unshipped_paid_orders_threshold',
            'signal_label' => 'High unshipped paid orders',
            'points' => 20,
            'observed_value' => $count.' paid order(s) remain unshipped after 3 days',
            'context_json' => [
                'threshold' => 3,
                'older_than_days' => 3,
                'order_count' => $count,
            ],
            'explanation' => 'Paid orders are accumulating without shipment updates beyond the expected window.',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function riskyProductKeywordSignal(Store $store): ?array
    {
        $keywords = [
            'judi',
            'casino',
            'slot',
            'obat kuat',
            'replica',
            'counterfeit',
            'hack',
            'hacked',
        ];

        $products = Product::query()
            ->where('store_id', $store->id)
            ->get(['title', 'description_html']);

        $matched = collect();

        foreach ($products as $product) {
            $haystack = Str::lower(trim(($product->title ?? '').' '.strip_tags((string) $product->description_html)));

            foreach ($keywords as $keyword) {
                if (Str::contains($haystack, $keyword)) {
                    $matched->push($keyword);
                }
            }
        }

        $uniqueMatches = $matched->unique()->values();

        if ($uniqueMatches->isEmpty()) {
            return null;
        }

        return [
            'category' => 'product',
            'signal_key' => 'risky_product_keyword_hit',
            'signal_label' => 'Risky product keyword hit',
            'points' => 10,
            'observed_value' => 'Matched keyword(s): '.$uniqueMatches->implode(', '),
            'context_json' => [
                'matched_keywords' => $uniqueMatches->all(),
            ],
            'explanation' => 'Store product content includes terms from the current explainable risky-keyword ruleset.',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reusedContactEmailSignal(Store $store): ?array
    {
        $email = Str::lower(trim((string) $store->contact_email));

        if ($email === '') {
            return null;
        }

        $otherStoreCount = Store::query()
            ->whereKeyNot($store->id)
            ->whereRaw('LOWER(contact_email) = ?', [$email])
            ->count();

        if ($otherStoreCount === 0) {
            return null;
        }

        return [
            'category' => 'identity',
            'signal_key' => 'reused_contact_email_across_stores',
            'signal_label' => 'Reused contact email across stores',
            'points' => 15,
            'observed_value' => $email.' is also used on '.$otherStoreCount.' other store(s)',
            'context_json' => [
                'contact_email' => $email,
                'other_store_count' => $otherStoreCount,
            ],
            'explanation' => 'The current store contact email is shared with other store records on the platform.',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reusedContactPhoneSignal(Store $store): ?array
    {
        $phone = trim((string) $store->contact_phone);

        if ($phone === '') {
            return null;
        }

        $otherStoreCount = Store::query()
            ->whereKeyNot($store->id)
            ->where('contact_phone', $phone)
            ->count();

        if ($otherStoreCount === 0) {
            return null;
        }

        return [
            'category' => 'identity',
            'signal_key' => 'reused_contact_phone_across_stores',
            'signal_label' => 'Reused contact phone across stores',
            'points' => 15,
            'observed_value' => $phone.' is also used on '.$otherStoreCount.' other store(s)',
            'context_json' => [
                'contact_phone' => $phone,
                'other_store_count' => $otherStoreCount,
            ],
            'explanation' => 'The current store contact phone number is shared with other store records on the platform.',
        ];
    }
}
