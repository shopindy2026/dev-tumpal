<?php

namespace App\Services;

use App\Models\ManagedDomain;
use App\Models\ManagedDomainOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CreateManagedDomainRenewalOrderService
{
    public function __construct(
        private readonly ManagedDomainLifecyclePricingService $managedDomainLifecyclePricingService,
    ) {}

    public function createPriced(
        ManagedDomain $managedDomain,
        string $orderType = 'renewal',
        ?Carbon $dueAt = null,
    ): ManagedDomainOrder {
        $quote = $this->managedDomainLifecyclePricingService->quote($managedDomain, $orderType);

        return $this->create(
            managedDomain: $managedDomain,
            amount: $quote['amount'],
            orderType: $orderType,
            dueAt: $dueAt,
            currency: $quote['currency'],
        );
    }

    public function create(
        ManagedDomain $managedDomain,
        int $amount,
        string $orderType = 'renewal',
        ?Carbon $dueAt = null,
        string $currency = 'IDR',
    ): ManagedDomainOrder {
        if (! in_array($orderType, ['renewal', 'restore'], true)) {
            throw new \RuntimeException('Managed domain renewal orders only support renewal or restore order types.');
        }

        return DB::transaction(function () use ($managedDomain, $amount, $orderType, $dueAt, $currency): ManagedDomainOrder {
            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var ManagedDomainOrder|null $existingOrder */
            $existingOrder = ManagedDomainOrder::query()
                ->where('managed_domain_id', $lockedManagedDomain->id)
                ->where('order_type', $orderType)
                ->where('payment_status', 'awaiting_payment')
                ->where('order_status', 'awaiting_payment')
                ->latest('id')
                ->first();

            if (
                $existingOrder instanceof ManagedDomainOrder
                && (int) $existingOrder->amount === $amount
                && (string) $existingOrder->currency === $currency
                && $this->sameDueAt($existingOrder->due_at, $dueAt)
            ) {
                return $existingOrder->fresh();
            }

            ManagedDomainOrder::query()
                ->where('managed_domain_id', $lockedManagedDomain->id)
                ->where('order_type', $orderType)
                ->where('payment_status', 'awaiting_payment')
                ->where('order_status', 'awaiting_payment')
                ->get()
                ->each(function (ManagedDomainOrder $openOrder): void {
                    $providerPayload = $openOrder->provider_payload_json ?? [];
                    $requestPayload = data_get($providerPayload, 'request_payload', []);

                    if (is_array($requestPayload)) {
                        $requestPayload['reference_id'] = null;
                    }

                    $openOrder->forceFill([
                        'payment_status' => 'expired',
                        'order_status' => 'expired',
                        'payment_provider' => null,
                        'payment_link_reference' => null,
                        'payment_link_url' => null,
                        'provider_payload_json' => array_merge($providerPayload, [
                            'active_reference_id' => null,
                            'request_payload' => $requestPayload,
                            'superseded_at' => now()->toIso8601String(),
                        ]),
                    ])->save();
                });

            return ManagedDomainOrder::query()->create([
                'managed_domain_id' => $lockedManagedDomain->id,
                'order_type' => $orderType,
                'currency' => $currency,
                'amount' => $amount,
                'payment_status' => 'awaiting_payment',
                'order_status' => 'awaiting_payment',
                'due_at' => $dueAt,
            ])->fresh();
        });
    }

    private function sameDueAt(?Carbon $existingDueAt, ?Carbon $requestedDueAt): bool
    {
        if ($existingDueAt === null || $requestedDueAt === null) {
            return $existingDueAt === $requestedDueAt;
        }

        return $existingDueAt->equalTo($requestedDueAt);
    }
}
