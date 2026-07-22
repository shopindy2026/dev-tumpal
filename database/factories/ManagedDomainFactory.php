<?php

namespace Database\Factories;

use App\Models\ManagedDomain;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ManagedDomain>
 */
class ManagedDomainFactory extends Factory
{
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'domain_name' => fake()->unique()->domainName(),
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'draft',
            'is_storefront_ready' => false,
            'activated_at' => null,
            'registration_expires_at' => null,
            'last_synced_at' => null,
            'failure_reason' => null,
        ];
    }
}
