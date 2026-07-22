<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreMenu;
use App\Models\StorePage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EnsureStoreNavigationDefaultsService
{
    /**
     * @var array<string, string>
     */
    private const DEFAULT_PAGES = [
        'shipping' => 'Shipping Policy',
        'returns' => 'Returns & Refunds',
        'privacy' => 'Privacy Policy',
        'terms' => 'Terms & Conditions',
        'contact' => 'Contact',
    ];

    public function ensureForStore(Store $store): void
    {
        DB::transaction(function () use ($store): void {
            StoreMenu::query()->firstOrCreate([
                'store_id' => $store->id,
                'key' => 'main',
            ]);

            StoreMenu::query()->firstOrCreate([
                'store_id' => $store->id,
                'key' => 'footer',
            ]);

            $now = Carbon::now();

            foreach (self::DEFAULT_PAGES as $type => $title) {
                StorePage::query()->firstOrCreate(
                    [
                        'store_id' => $store->id,
                        'type' => $type,
                    ],
                    [
                        'is_enabled' => true,
                        'title' => $title,
                        'content_html' => null,
                        'updated_at' => $now,
                    ],
                );
            }
        });
    }
}
