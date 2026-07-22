<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Store;
use Illuminate\Validation\ValidationException;

class CustomerAccountService
{
    public function __construct(
        private readonly LegacyCustomerAuthBackfillService $legacyCustomerAuthBackfillService,
    ) {
    }

    public function registerCustomer(Store $store, array $validated): Customer
    {
        $email = strtolower(trim((string) $validated['email']));
        $customer = $this->backfillLegacyCustomerByEmail($store, $email);

        if ($customer !== null && $customer->password !== null) {
            throw ValidationException::withMessages([
                'email' => 'An account with this email already exists.',
            ]);
        }

        $customer ??= new Customer([
            'store_id' => $store->id,
        ]);

        $customer->forceFill([
            'name' => trim((string) $validated['name']),
            'email' => $email,
            'password' => (string) $validated['password'],
            'email_verified_at' => null,
        ])->save();

        return $customer->fresh();
    }

    public function backfillLegacyCustomerByEmail(Store $store, string $email): ?Customer
    {
        return $this->legacyCustomerAuthBackfillService->backfillForStoreEmail($store, $email);
    }
}
