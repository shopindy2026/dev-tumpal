<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreTheme;

class OnboardingProgressService
{
    public function __construct(
        private readonly StorePublishService $storePublishService,
        private readonly StoreShippingReadinessService $storeShippingReadinessService,
        private readonly MerchantPaymentStatusService $merchantPaymentStatusService,
    ) {}

    /**
     * @return array{
     *     isComplete: bool,
     *     hasProduct: bool,
     *     hasThemeSelection: bool,
     *     shippingReady: bool,
     *     paymentsReady: bool,
     *     isPublished: bool,
     *     publishState: array<string, mixed>,
     *     shippingState: array<string, mixed>,
     *     paymentState: array<string, mixed>
     * }
     */
    public function evaluate(Store $store): array
    {
        $publishState = $this->storePublishService->evaluate($store);
        $shippingState = $this->storeShippingReadinessService->evaluate($store);
        $paymentState = $this->merchantPaymentStatusService->summary($store);

        $themeRecord = StoreTheme::query()
            ->where('store_id', $store->id)
            ->first();

        $hasThemeSelection = $themeRecord instanceof StoreTheme && $themeRecord->selected_at !== null;

        $hasProduct = ((int) ($publishState['product_count'] ?? 0)) > 0;
        $shippingReady = (bool) ($shippingState['isReady'] ?? false);
        $paymentStatus = (array) ($paymentState['paymentStatus'] ?? []);
        $paymentsReady = (($paymentStatus['key'] ?? null) === 'active');
        $isPublished = $store->status === 'published';

        return [
            'isComplete' => $hasProduct && $hasThemeSelection && $shippingReady && $paymentsReady && $isPublished,
            'hasProduct' => $hasProduct,
            'hasThemeSelection' => $hasThemeSelection,
            'shippingReady' => $shippingReady,
            'paymentsReady' => $paymentsReady,
            'isPublished' => $isPublished,
            'publishState' => $publishState,
            'shippingState' => $shippingState,
            'paymentState' => $paymentState,
        ];
    }

    public function isComplete(Store $store): bool
    {
        return (bool) $this->evaluate($store)['isComplete'];
    }
}
