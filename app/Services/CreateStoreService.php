<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateStoreService
{
    public function __construct(
        private readonly HandleSuggestionService $handleSuggestionService,
        private readonly StoreHandlePolicy $storeHandlePolicy,
        private readonly EnsureStoreNavigationDefaultsService $navigationDefaultsService,
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly EnsureStoreNotificationDefaultsService $ensureStoreNotificationDefaultsService,
    ) {}

    /**
     * @throws ValidationException
     */
    public function createForUser(User $user, string $storeName, string $handle): Store
    {
        $normalizedHandle = $this->handleSuggestionService->normalize($handle);
        $trimmedName = trim($storeName);

        if ($user->storeUsers()->exists()) {
            throw ValidationException::withMessages([
                'store_name' => 'You already have a store.',
            ]);
        }

        if ($trimmedName === '') {
            throw ValidationException::withMessages([
                'store_name' => 'Store name is required.',
            ]);
        }

        if (mb_strlen($trimmedName) > 120) {
            throw ValidationException::withMessages([
                'store_name' => 'Store name must not be greater than 120 characters.',
            ]);
        }

        if ($normalizedHandle === '') {
            throw ValidationException::withMessages([
                'store_handle' => 'Store URL must contain letters or numbers.',
            ]);
        }

        if (mb_strlen($normalizedHandle) > 80) {
            throw ValidationException::withMessages([
                'store_handle' => 'Store URL must not be greater than 80 characters.',
            ]);
        }

        if ($this->storeHandlePolicy->isReserved($normalizedHandle)) {
            throw ValidationException::withMessages([
                'store_handle' => 'This store URL is unavailable.',
            ]);
        }

        if (! $this->handleSuggestionService->isAvailable($normalizedHandle)) {
            throw ValidationException::withMessages([
                'store_handle' => 'Already taken.',
            ]);
        }

        try {
            return DB::transaction(function () use ($user, $trimmedName, $normalizedHandle): Store {
                // TODO: Replace hardcoded defaults once onboarding collects category/mode.
                $store = Store::query()->create([
                    'name' => $trimmedName,
                    'handle' => $normalizedHandle,
                    'category_primary' => 'other',
                    'storefront_mode' => 'catalog',
                    'status' => 'coming_soon',
                    'contact_email' => null,
                    'contact_phone' => null,
                    'logo_path' => null,
                    'hero_product_id' => null,
                ]);

                StoreDomain::query()->create([
                    'store_id' => $store->id,
                    'hostname' => $this->handleSuggestionService->identityHostname($normalizedHandle),
                    'type' => 'identity',
                    'is_primary' => true,
                    'status' => 'active',
                    'is_apex' => false,
                ]);

                StoreUser::query()->create([
                    'store_id' => $store->id,
                    'user_id' => $user->id,
                    'role' => 'admin',
                    'permissions_json' => null,
                ]);

                $this->navigationDefaultsService->ensureForStore($store);
                $this->paymentCoreDefaultsService->ensureForStore($store, false);
                $this->ensureStoreNotificationDefaultsService->ensureForStore($store);

                return $store;
            });
        } catch (QueryException $exception) {
            if ($this->isIdentityOrHandleUniqueConstraintViolation($exception)) {
                throw ValidationException::withMessages([
                    'store_handle' => 'Already taken.',
                ]);
            }

            throw $exception;
        }
    }

    private function isIdentityOrHandleUniqueConstraintViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        foreach ([
            'stores.handle',
            'store_domains.hostname',
            'stores_handle_unique',
            'store_domains_hostname_unique',
            'duplicate entry',
            'unique constraint failed: stores.handle',
            'unique constraint failed: store_domains.hostname',
        ] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }
}
