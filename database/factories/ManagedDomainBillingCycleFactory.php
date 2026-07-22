<?php

namespace Database\Factories;

use App\Models\ManagedDomain;
use App\Models\ManagedDomainBillingCycle;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ManagedDomainBillingCycle>
 */
class ManagedDomainBillingCycleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'managed_domain_id' => ManagedDomain::factory(),
            'store_id' => function (array $attributes) {
                $managedDomainId = $attributes['managed_domain_id'] ?? null;

                if ($managedDomainId !== null) {
                    return ManagedDomain::query()->findOrFail($managedDomainId)->store_id;
                }

                return Store::factory();
            },
            'cycle_type' => 'renewal',
            'period_start_at' => now()->subDays(335),
            'period_end_at' => now()->addDays(30),
            'renewal_due_at' => now()->addDays(21),
            'reminder_status' => 'pending',
            'billing_status' => 'open',
            'retry_count' => 0,
            'last_retry_at' => null,
            'next_retry_at' => null,
            'closed_at' => null,
        ];
    }
}
