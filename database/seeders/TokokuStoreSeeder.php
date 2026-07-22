<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TokokuStoreSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $merchant = User::query()->updateOrCreate(
            ['email' => 'merchant@tokoku.local'],
            [
                'name' => 'Tokoku Merchant',
                'password' => Hash::make('password'),
            ],
        );

        $store = Store::query()->updateOrCreate(
            ['handle' => 'tokoku'],
            [
                'name' => 'Tokoku',
                'category_primary' => 'fashion',
                'storefront_mode' => 'catalog',
                'status' => 'coming_soon',
                'contact_email' => null,
                'contact_phone' => null,
                'hero_product_id' => null,
            ],
        );

        StoreDomain::query()->updateOrCreate(
            ['hostname' => 'tokoku.localhost'],
            [
                'store_id' => $store->id,
                'type' => 'identity',
                'is_primary' => true,
                'status' => 'active',
                'is_apex' => false,
            ],
        );

        StoreUser::query()->updateOrCreate(
            [
                'store_id' => $store->id,
                'user_id' => $merchant->id,
            ],
            [
                'role' => 'admin',
                'permissions_json' => null,
            ],
        );
    }
}
