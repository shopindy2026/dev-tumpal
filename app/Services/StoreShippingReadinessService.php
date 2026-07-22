<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreShippingSetting;
use Illuminate\Validation\ValidationException;

class StoreShippingReadinessService
{
    public function __construct(
        private readonly StoreShippingSettingsService $settingsService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function evaluate(Store $store): array
    {
        $settings = $this->settingsService->ensureForStore($store);
        $blockingItems = collect();

        if (! $settings->domestic_shipping_enabled) {
            $blockingItems->push($this->blocker('shipping_disabled', 'Shipping is disabled', 'Enable domestic shipping before customers can select shipping at checkout.'));
        }

        if ($settings->enterprise_delivery_enabled) {
            if (! config('services.rajaongkir_delivery.enabled') || blank(config('services.rajaongkir_delivery.api_key'))) {
                $blockingItems->push($this->blocker('enterprise_provider_unavailable', 'Managed delivery is unavailable', 'Enterprise delivery is not configured by Shopindy yet.'));
            }

            if (config('services.rajaongkir_delivery.environment', 'sandbox') === 'production' && $settings->enterprise_certified_at === null) {
                $blockingItems->push($this->blocker(
                    'enterprise_certification',
                    'Managed delivery certification is pending',
                    'Complete end-to-end certification for JNE, IDExpress, SiCepat, J&T Express, and Ninja Express before production checkout is enabled.',
                ));
            }

            foreach ([
                'origin_email' => 'Add the sender email required for managed delivery.',
                'delivery_origin_destination_id' => 'Select an Enterprise delivery origin.',
            ] as $field => $description) {
                if (blank($settings->{$field})) {
                    $blockingItems->push($this->blocker($field, 'Managed delivery origin is incomplete', $description));
                }
            }
        }

        foreach ([
            'origin_contact_name' => 'Add a shipping contact name.',
            'origin_phone' => 'Add a shipping contact phone number.',
            'origin_address_line_1' => 'Add a shipping origin address.',
            'origin_postal_code' => 'Add a shipping origin postal code.',
            'origin_province_id' => 'Select an origin province.',
            'origin_city_id' => 'Select an origin city.',
            'origin_district_id' => 'Select an origin district.',
            'origin_subdistrict_id' => 'Select an origin subdistrict.',
        ] as $field => $description) {
            if (blank($settings->{$field})) {
                $blockingItems->push($this->blocker($field, $this->fieldLabel($field), $description));
            }
        }

        $activeProducts = $store->products()->where('status', 'active');
        $missingWeightCount = (clone $activeProducts)
            ->where('weight_grams', '<=', 0)
            ->where(function ($query): void {
                $query->whereDoesntHave('variants')
                    ->orWhereHas('variants', fn ($variantQuery) => $variantQuery->whereNull('weight_grams')->orWhere('weight_grams', '<=', 0));
            })
            ->count();

        if ($missingWeightCount > 0) {
            $blockingItems->push($this->blocker(
                'missing_product_weights',
                'Product weight is missing',
                sprintf('%d active product%s still need valid weight for shipping calculation.', $missingWeightCount, $missingWeightCount === 1 ? '' : 's')
            ));
        }

        $missingDimensionCount = 0;
        if ($settings->enterprise_delivery_enabled) {
            $missingDimensionCount = (clone $activeProducts)
                ->where(function ($query): void {
                    $query->whereNull('length_mm')->orWhere('length_mm', '<=', 0)
                        ->orWhereNull('width_mm')->orWhere('width_mm', '<=', 0)
                        ->orWhereNull('height_mm')->orWhere('height_mm', '<=', 0);
                })
                ->count();

            if ($missingDimensionCount > 0) {
                $blockingItems->push($this->blocker(
                    'missing_product_dimensions',
                    'Product dimensions are missing',
                    sprintf('%d active product%s still need length, width, and height for managed delivery.', $missingDimensionCount, $missingDimensionCount === 1 ? '' : 's'),
                ));
            }
        }

        $rateTestPassed = $settings->last_rate_test_succeeded_at !== null;
        $providerIssue = filled($settings->last_rate_test_error);

        if ($settings->enterprise_delivery_enabled && ! $rateTestPassed && ! $providerIssue) {
            $blockingItems->push($this->blocker('enterprise_rate_test', 'Managed delivery rate test is required', 'Run a successful Enterprise regular-delivery rate test.'));
        }

        if ($providerIssue) {
            $blockingItems->push($this->blocker('provider_issue', 'Provider issue', (string) $settings->last_rate_test_error));
        }

        $isReady = $blockingItems->isEmpty();
        $statusKey = $this->statusKey($settings, $isReady, $providerIssue);
        $status = $this->statusMeta($statusKey, $isReady, $providerIssue);

        return [
            'settings' => $settings,
            'originComplete' => ! $blockingItems->contains(fn (array $item): bool => str_starts_with((string) $item['key'], 'origin_') || str_starts_with((string) $item['key'], 'delivery_origin_')),
            'catalogReady' => $missingWeightCount === 0 && $missingDimensionCount === 0,
            'rateTestPassed' => $rateTestPassed,
            'providerIssue' => $providerIssue,
            'isReady' => $isReady,
            'status' => $status,
            'blockingItems' => $blockingItems->values()->all(),
            'missingWeightCount' => $missingWeightCount,
            'lastRateTestedAt' => $settings->last_rate_tested_at,
        ];
    }

    public function sync(Store $store): StoreShippingSetting
    {
        $evaluation = $this->evaluate($store);
        /** @var StoreShippingSetting $settings */
        $settings = $evaluation['settings'];

        $settings->forceFill([
            'is_ready' => $evaluation['isReady'],
            'last_readiness_check_at' => now(),
            'last_readiness_error' => $evaluation['isReady']
                ? null
                : collect($evaluation['blockingItems'])->pluck('description')->implode(' '),
        ])->save();

        return $settings->fresh();
    }

    /**
     * @param  array<string, mixed>  $cartSummary
     *
     * @throws ValidationException
     */
    public function assertCartCanBeQuoted(Store $store, array $cartSummary): void
    {
        $settings = $this->settingsService->ensureForStore($store);

        if (! $settings->domestic_shipping_enabled) {
            throw ValidationException::withMessages([
                'shipping_destination_payload' => 'Shipping is not available for this store right now.',
            ]);
        }

        $originIncomplete = $settings->enterprise_delivery_enabled
            ? blank($settings->delivery_origin_destination_id) || blank($settings->origin_email)
            : blank($settings->origin_province_id) || blank($settings->origin_city_id) || blank($settings->origin_district_id) || blank($settings->origin_subdistrict_id);

        if ($originIncomplete) {
            throw ValidationException::withMessages([
                'shipping_destination_payload' => 'Shipping is not ready because the store origin is incomplete.',
            ]);
        }

        if ((int) ($cartSummary['shipment_total_weight_grams'] ?? 0) <= 0 || ! (bool) ($cartSummary['all_items_have_weight'] ?? false)) {
            throw ValidationException::withMessages([
                'cart' => 'Shipping cannot be calculated because one or more cart items are missing valid weight.',
            ]);
        }
    }

    private function fieldLabel(string $field): string
    {
        return match ($field) {
            'origin_contact_name' => 'Contact name is missing',
            'origin_phone' => 'Phone number is missing',
            'origin_address_line_1' => 'Origin address is missing',
            'origin_postal_code' => 'Postal code is missing',
            'origin_province_id' => 'No origin province selected',
            'origin_city_id' => 'No origin city selected',
            'origin_district_id' => 'No origin district selected',
            'origin_subdistrict_id' => 'No origin subdistrict selected',
            default => 'Shipping setup is incomplete',
        };
    }

    /**
     * @return array{key:string,label:string,description:string}
     */
    private function blocker(string $key, string $label, string $description): array
    {
        return compact('key', 'label', 'description');
    }

    private function statusKey(StoreShippingSetting $settings, bool $isReady, bool $providerIssue): string
    {
        if ($isReady) {
            return 'ready';
        }

        if ($providerIssue) {
            return 'provider_issue';
        }

        if ($this->originIsEmpty($settings)) {
            return 'not_set_up';
        }

        return 'incomplete';
    }

    private function originIsEmpty(StoreShippingSetting $settings): bool
    {
        return blank($settings->origin_contact_name)
            && blank($settings->origin_phone)
            && blank($settings->origin_address_line_1)
            && blank($settings->origin_province_id)
            && blank($settings->origin_city_id)
            && blank($settings->origin_district_id)
            && blank($settings->origin_subdistrict_id);
    }

    /**
     * @return array{key:string,label:string,color:string,description:string}
     */
    private function statusMeta(string $key, bool $isReady, bool $providerIssue): array
    {
        return match ($key) {
            'ready' => [
                'key' => 'ready',
                'label' => 'Ready',
                'color' => 'success',
                'description' => 'Shipping is ready. Customers can calculate and select shipping at checkout.',
            ],
            'provider_issue' => [
                'key' => 'provider_issue',
                'label' => 'Provider issue',
                'color' => 'danger',
                'description' => 'Shipping is blocked because the latest live rate check failed.',
            ],
            'not_set_up' => [
                'key' => 'not_set_up',
                'label' => 'Not set up',
                'color' => 'gray',
                'description' => 'Shipping is not ready yet. Complete your shipping origin and product shipping data.',
            ],
            default => [
                'key' => 'incomplete',
                'label' => $providerIssue ? 'Provider issue' : 'Incomplete',
                'color' => $providerIssue ? 'danger' : 'warning',
                'description' => $isReady
                    ? 'Shipping is ready. Customers can calculate and select shipping at checkout.'
                    : 'Shipping is blocked because required origin or product weight data is missing.',
            ],
        };
    }
}
