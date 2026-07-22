<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Store;
use App\Models\User;

class LegacyCustomerAuthBackfillService
{
    public function backfillForStoreEmail(Store $store, string $email): ?Customer
    {
        $normalizedEmail = strtolower($email);

        $customer = Customer::query()
            ->where('store_id', $store->id)
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        if ($customer !== null) {
            return $this->backfillCustomer($customer);
        }

        $legacyUser = $this->resolveLegacyUserByEmail($normalizedEmail);

        if ($legacyUser === null || $legacyUser->storeUsers()->exists()) {
            return null;
        }

        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'user_id' => $legacyUser->id,
            'name' => $legacyUser->name,
            'email' => $normalizedEmail,
            'email_verified_at' => $legacyUser->email_verified_at,
            'password' => $legacyUser->password,
            'remember_token' => $legacyUser->remember_token,
            'phone_raw' => null,
            'phone_normalized' => null,
        ]);

        return $customer->fresh();
    }

    public function backfillCustomer(Customer $customer): Customer
    {
        if ($customer->password !== null) {
            return $customer;
        }

        $legacyUser = $this->resolveLegacyUser($customer);

        if ($legacyUser === null) {
            return $customer;
        }

        $customer->forceFill([
            'name' => $customer->name ?: $legacyUser->name,
            'password' => $legacyUser->password,
            'remember_token' => $customer->remember_token ?: $legacyUser->remember_token,
            'email_verified_at' => $customer->email_verified_at ?: $legacyUser->email_verified_at,
        ])->save();

        return $customer->fresh();
    }

    private function resolveLegacyUser(Customer $customer): ?User
    {
        if ($customer->user_id !== null) {
            return $customer->user()->first();
        }

        if ($customer->email === null || trim($customer->email) === '') {
            return null;
        }

        return $this->resolveLegacyUserByEmail((string) $customer->email);
    }

    private function resolveLegacyUserByEmail(string $email): ?User
    {
        return User::query()
            ->whereRaw('LOWER(email) = ?', [strtolower($email)])
            ->first();
    }
}
