<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentOnboardingRepresentative;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MerchantPaymentOnboardingDraftService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly SyncPaymentProviderAccountLifecycleService $syncPaymentProviderAccountLifecycleService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveBusiness(Store $store, array $data, ?User $actor = null): MerchantPaymentOnboardingProfile
    {
        $providerAccount = $this->providerAccount($store);

        $profile = DB::transaction(function () use ($store, $providerAccount, $data, $actor): MerchantPaymentOnboardingProfile {
            return MerchantPaymentOnboardingProfile::query()->updateOrCreate(
                ['payment_provider_account_id' => $providerAccount->id],
                array_merge($this->baseProfileAttributes($store, $providerAccount, $actor), [
                    'entity_type' => $this->nullableString($data['entity_type'] ?? null),
                    'business_name' => $this->nullableString($data['business_name'] ?? null),
                    'legal_business_name' => $this->nullableString($data['legal_business_name'] ?? null),
                    'business_email' => $this->nullableString($data['business_email'] ?? null),
                    'ktp_number' => $this->nullableString($data['ktp_number'] ?? null),
                    'business_phone' => $this->nullableString($data['business_phone'] ?? null),
                    'business_description' => $this->nullableString($data['business_description'] ?? null),
                    'industry_category' => $this->nullableString($data['industry_category'] ?? null),
                    'country_of_incorporation' => $this->nullableString($data['country_of_incorporation'] ?? null),
                    'registration_date' => $data['registration_date'] ?? null,
                    'registration_number' => $this->nullableString($data['registration_number'] ?? null),
                    'tax_identification_number' => $this->nullableString($data['tax_identification_number'] ?? null),
                    'status' => 'draft',
                ]),
            );
        });

        $this->refreshDraftState($providerAccount->fresh(), $actor);

        return $profile->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveAddress(Store $store, array $data, ?User $actor = null): MerchantPaymentOnboardingProfile
    {
        $providerAccount = $this->providerAccount($store);

        $profile = DB::transaction(function () use ($store, $providerAccount, $data, $actor): MerchantPaymentOnboardingProfile {
            return MerchantPaymentOnboardingProfile::query()->updateOrCreate(
                ['payment_provider_account_id' => $providerAccount->id],
                array_merge($this->baseProfileAttributes($store, $providerAccount, $actor), [
                    'address_line1' => $this->nullableString($data['address_line1'] ?? null),
                    'address_line2' => $this->nullableString($data['address_line2'] ?? null),
                    'city' => $this->nullableString($data['city'] ?? null),
                    'province' => $this->nullableString($data['province'] ?? null),
                    'postal_code' => $this->nullableString($data['postal_code'] ?? null),
                    'country_code' => $this->nullableString($data['country_code'] ?? null),
                    'status' => 'draft',
                ]),
            );
        });

        $this->refreshDraftState($providerAccount->fresh(), $actor);

        return $profile->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveRepresentative(Store $store, array $data, ?User $actor = null): MerchantPaymentOnboardingRepresentative
    {
        $providerAccount = $this->providerAccount($store);
        $profile = MerchantPaymentOnboardingProfile::query()->firstOrCreate(
            ['payment_provider_account_id' => $providerAccount->id],
            array_merge($this->baseProfileAttributes($store, $providerAccount, $actor), [
                'status' => 'draft',
            ]),
        );

        $representative = DB::transaction(function () use ($store, $providerAccount, $profile, $data): MerchantPaymentOnboardingRepresentative {
            $existing = $providerAccount->onboardingRepresentatives()->orderByDesc('id')->first();

            if ($existing instanceof MerchantPaymentOnboardingRepresentative) {
                $existing->fill([
                    'merchant_payment_onboarding_profile_id' => $profile->id,
                    'full_name' => $this->nullableString($data['full_name'] ?? null),
                    'email' => $this->nullableString($data['email'] ?? null),
                    'phone' => $this->nullableString($data['phone'] ?? null),
                    'role_title' => $this->nullableString($data['role_title'] ?? null),
                    'date_of_birth' => $data['date_of_birth'] ?? null,
                    'nationality' => $this->nullableString($data['nationality'] ?? null),
                    'id_document_type' => $this->nullableString($data['id_document_type'] ?? null),
                    'id_document_number' => $this->nullableString($data['id_document_number'] ?? null),
                    'status' => 'draft',
                ])->save();

                return $existing;
            }

            return MerchantPaymentOnboardingRepresentative::query()->create([
                'store_id' => $store->id,
                'payment_provider_account_id' => $providerAccount->id,
                'merchant_payment_onboarding_profile_id' => $profile->id,
                'full_name' => $this->nullableString($data['full_name'] ?? null),
                'email' => $this->nullableString($data['email'] ?? null),
                'phone' => $this->nullableString($data['phone'] ?? null),
                'role_title' => $this->nullableString($data['role_title'] ?? null),
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'nationality' => $this->nullableString($data['nationality'] ?? null),
                'id_document_type' => $this->nullableString($data['id_document_type'] ?? null),
                'id_document_number' => $this->nullableString($data['id_document_number'] ?? null),
                'status' => 'draft',
            ]);
        });

        $this->refreshDraftState($providerAccount->fresh(), $actor);

        return $representative->fresh();
    }

    private function providerAccount(Store $store): PaymentProviderAccount
    {
        $defaults = $this->paymentCoreDefaultsService->ensureForStore($store, true);

        return $defaults['provider_account'] ?? $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function baseProfileAttributes(Store $store, PaymentProviderAccount $providerAccount, ?User $actor): array
    {
        return [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'last_updated_by_user_id' => $actor?->id,
        ];
    }

    private function refreshDraftState(PaymentProviderAccount $providerAccount, ?User $actor = null): void
    {
        if (in_array($providerAccount->onboarding_status, [
            PaymentProviderAccount::ONBOARDING_NOT_STARTED,
            PaymentProviderAccount::ONBOARDING_DRAFT,
        ], true)) {
            $this->syncPaymentProviderAccountLifecycleService->markDraft($providerAccount, $actor);

            return;
        }

        $this->syncPaymentProviderAccountLifecycleService->refreshRequirements($providerAccount, $actor, 'merchant_onboarding_draft_update');
    }

    private function nullableString(mixed $value): ?string
    {
        $normalized = is_string($value) ? trim($value) : $value;

        return filled($normalized) ? (string) $normalized : null;
    }
}
