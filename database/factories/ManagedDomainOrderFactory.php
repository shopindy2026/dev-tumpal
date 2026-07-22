<?php

namespace Database\Factories;

use App\Models\ManagedDomain;
use App\Models\ManagedDomainOrder;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ManagedDomainOrder>
 */
class ManagedDomainOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'managed_domain_id' => null,
            'store_id' => function (array $attributes) {
                $managedDomainId = $attributes['managed_domain_id'] ?? null;

                if ($managedDomainId !== null) {
                    return ManagedDomain::query()->findOrFail($managedDomainId)->store_id;
                }

                return Store::factory();
            },
            'domain_name' => function (array $attributes) {
                $managedDomainId = $attributes['managed_domain_id'] ?? null;

                if ($managedDomainId !== null) {
                    return ManagedDomain::query()->findOrFail($managedDomainId)->domain_name;
                }

                return fake()->unique()->domainName();
            },
            'order_type' => 'initial_purchase',
            'currency' => 'IDR',
            'amount' => 175000,
            'payment_status' => 'awaiting_payment',
            'order_status' => 'draft',
            'payment_reference' => null,
            'registrar_invoice_reference' => null,
            'paid_at' => null,
            'failed_at' => null,
            'failure_reason' => null,
        ];
    }
}
