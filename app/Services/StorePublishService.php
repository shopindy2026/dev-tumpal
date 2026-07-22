<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;

class StorePublishService
{
    /**
     * @return array{
     *     product_count: int,
     *     can_publish: bool,
     *     reasons: list<string>,
     *     storefront_status: string,
     *     storefront_label: string,
     *     storefront_description: string
     * }
     */
    public function evaluate(Store $store): array
    {
        $productCount = Product::query()
            ->where('store_id', $store->id)
            ->count();

        $reasons = [];

        if ($store->status === 'suspended') {
            $reasons[] = 'This store is currently suspended. Contact support to restore storefront access.';
        }

        if ($productCount < 1) {
            $reasons[] = 'Add at least one product before publishing.';
        }

        return [
            'product_count' => $productCount,
            'can_publish' => $reasons === [],
            'reasons' => $reasons,
            'storefront_status' => $store->status,
            'storefront_label' => $this->storefrontLabel($store),
            'storefront_description' => $this->storefrontDescription($store, $productCount, $reasons),
        ];
    }

    /**
     * @return array{
     *     published: bool,
     *     changed: bool,
     *     product_count: int,
     *     can_publish: bool,
     *     reasons: list<string>,
     *     storefront_status: string,
     *     storefront_label: string,
     *     storefront_description: string
     * }
     */
    public function publish(Store $store): array
    {
        $evaluation = $this->evaluate($store);

        if (! $evaluation['can_publish']) {
            return [
                ...$evaluation,
                'published' => $store->status === 'published',
                'changed' => false,
            ];
        }

        $changed = false;

        if ($store->status !== 'published') {
            $store->forceFill([
                'status' => 'published',
            ])->save();

            $store->refresh();
            $changed = true;
        }

        $publishedEvaluation = $this->evaluate($store);

        return [
            ...$publishedEvaluation,
            'published' => true,
            'changed' => $changed,
        ];
    }

    private function storefrontLabel(Store $store): string
    {
        return match ($store->status) {
            'published' => 'Published',
            'suspended' => 'Suspended',
            default => 'Coming soon',
        };
    }

    /**
     * @param  list<string>  $reasons
     */
    private function storefrontDescription(Store $store, int $productCount, array $reasons): string
    {
        return match ($store->status) {
            'published' => 'Your storefront is live and customers can browse it now. Checkout availability is controlled separately by payments and billing.',
            'suspended' => 'This storefront is unavailable because the store is suspended.',
            default => $productCount > 0 && $reasons === []
                ? 'Your storefront is ready to publish. Publishing makes browsing live; checkout readiness is still controlled separately.'
                : 'Your storefront is still in coming soon mode until the publish requirements are met.',
        };
    }
}
