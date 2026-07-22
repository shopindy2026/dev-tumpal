<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class StorefrontCart
{
    /**
     * @return array{items: array<int, array<string, mixed>>, item_count: int, subtotal_amount: int, coupon_code: ?string, has_price_changes: bool, has_unavailable_items: bool, shipment_total_weight_grams: int, all_items_have_weight: bool}
     */
    public function summary(Store $store): array
    {
        $state = $this->state($store);
        $resolvedItems = $this->resolveItems($store, $state['items']);

        if ($resolvedItems['was_pruned']) {
            $this->persistState($store, [
                'items' => $resolvedItems['raw_items'],
                'coupon_code' => $state['coupon_code'],
            ]);
        }

        $items = $resolvedItems['items'];
        $itemCount = collect($items)->sum('quantity');
        $subtotalAmount = collect($items)->sum('line_total_amount');
        $shipmentTotalWeightGrams = (int) collect($items)->sum(
            static fn (array $item): int => max(0, (int) ($item['weight_grams'] ?? 0)) * max(1, (int) $item['quantity'])
        );

        return [
            'items' => $items,
            'item_count' => $itemCount,
            'subtotal_amount' => $subtotalAmount,
            'coupon_code' => $state['coupon_code'],
            'has_price_changes' => collect($items)->contains(static fn (array $item): bool => $item['has_price_change']),
            'has_unavailable_items' => collect($items)->contains(static fn (array $item): bool => ! $item['is_available']),
            'shipment_total_weight_grams' => $shipmentTotalWeightGrams,
            'all_items_have_weight' => collect($items)->every(static fn (array $item): bool => (int) ($item['weight_grams'] ?? 0) > 0),
        ];
    }

    public function add(Store $store, Product $product, ProductVariant $variant, int $quantity = 1): void
    {
        $state = $this->state($store);
        $quantity = max(1, min(99, $quantity));
        $lineKey = $this->existingLineKey($state['items'], $product->id, $variant->id);
        $snapshotPriceAmount = $this->variantPriceAmount($product, $variant);

        if ($lineKey === null) {
            $lineKey = Str::lower(Str::random(24));
            $state['items'][$lineKey] = [
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'quantity' => $quantity,
                'snapshot_price_amount' => $snapshotPriceAmount,
            ];
        } else {
            $currentQuantity = (int) ($state['items'][$lineKey]['quantity'] ?? 0);
            $state['items'][$lineKey]['quantity'] = max(1, min(99, $currentQuantity + $quantity));
            $state['items'][$lineKey]['snapshot_price_amount'] = $snapshotPriceAmount;
        }

        $this->persistState($store, $state);
    }

    public function updateQuantity(Store $store, string $lineKey, int $quantity): void
    {
        $state = $this->state($store);

        if (! isset($state['items'][$lineKey])) {
            return;
        }

        if ($quantity <= 0) {
            unset($state['items'][$lineKey]);
            $this->persistState($store, $state);

            return;
        }

        $state['items'][$lineKey]['quantity'] = max(1, min(99, $quantity));
        $this->persistState($store, $state);
    }

    public function remove(Store $store, string $lineKey): void
    {
        $state = $this->state($store);
        unset($state['items'][$lineKey]);
        $this->persistState($store, $state);
    }

    public function setCouponCode(Store $store, ?string $couponCode): void
    {
        $state = $this->state($store);
        $normalizedCode = trim((string) $couponCode);
        $state['coupon_code'] = $normalizedCode === '' ? null : Str::upper($normalizedCode);
        $this->persistState($store, $state);
    }

    public function clear(Store $store): void
    {
        session()->forget($this->sessionKey($store));
    }

    private function existingLineKey(array $items, int $productId, int $variantId): ?string
    {
        foreach ($items as $lineKey => $item) {
            if ((int) ($item['product_id'] ?? 0) === $productId && (int) ($item['variant_id'] ?? 0) === $variantId) {
                return (string) $lineKey;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $rawItems
     * @return array{items: array<int, array<string, mixed>>, raw_items: array<string, array<string, int>>, was_pruned: bool}
     */
    private function resolveItems(Store $store, array $rawItems): array
    {
        $normalizedItems = collect($rawItems)
            ->mapWithKeys(static function (mixed $item, mixed $lineKey): array {
                if (! is_array($item)) {
                    return [];
                }

                $productId = (int) ($item['product_id'] ?? 0);
                $variantId = (int) ($item['variant_id'] ?? 0);
                $quantity = (int) ($item['quantity'] ?? 1);
                $snapshotPriceAmount = (int) ($item['snapshot_price_amount'] ?? 0);

                if ($productId <= 0 || $variantId <= 0 || $quantity <= 0) {
                    return [];
                }

                return [
                    (string) $lineKey => [
                        'product_id' => $productId,
                        'variant_id' => $variantId,
                        'quantity' => max(1, min(99, $quantity)),
                        'snapshot_price_amount' => max(0, $snapshotPriceAmount),
                    ],
                ];
            });

        $variantIds = $normalizedItems->pluck('variant_id')->unique()->values()->all();

        /** @var Collection<int, ProductVariant> $variants */
        $variants = ProductVariant::query()
            ->with(['images', 'product.images'])
            ->whereIn('id', $variantIds)
            ->whereHas('product', static fn ($query) => $query->where('store_id', $store->id))
            ->get()
            ->keyBy('id');

        $items = [];
        $validRawItems = [];
        $wasPruned = false;

        foreach ($normalizedItems as $lineKey => $item) {
            $variant = $variants->get($item['variant_id']);

            if ($variant === null || $variant->product === null) {
                $wasPruned = true;

                continue;
            }

            $product = $variant->product;
            $currentPriceAmount = $this->variantPriceAmount($product, $variant);
            $availableQuantity = max(0, (int) $variant->stock_on_hand - (int) $variant->reserved_quantity);
            $resolvedImage = $variant->resolvedImages()->first();
            $variantLabel = $variant->label();
            $isDefaultVariant = $variantLabel === 'Default';

            $items[] = [
                'line_key' => (string) $lineKey,
                'product_id' => $product->id,
                'product_title' => $product->title,
                'product_slug' => $product->slug,
                'product_status' => $product->status,
                'variant_id' => $variant->id,
                'variant_label' => $isDefaultVariant ? null : $variantLabel,
                'quantity' => $item['quantity'],
                'snapshot_price_amount' => $item['snapshot_price_amount'],
                'price_amount' => $currentPriceAmount,
                'compare_at_price_amount' => $product->compare_at_price_amount,
                'weight_grams' => (int) ((int) $variant->weight_grams > 0 ? $variant->weight_grams : $product->weight_grams),
                'length_mm' => $product->length_mm,
                'width_mm' => $product->width_mm,
                'height_mm' => $product->height_mm,
                'line_total_amount' => $currentPriceAmount * $item['quantity'],
                'available_quantity' => $availableQuantity,
                'is_available' => $product->status === 'active' && $availableQuantity > 0,
                'has_price_change' => $item['snapshot_price_amount'] !== $currentPriceAmount,
                'image_url' => $resolvedImage?->url,
                'image_alt' => $resolvedImage?->alt_text ?: $product->title,
            ];

            $validRawItems[(string) $lineKey] = $item;
        }

        if (count($validRawItems) !== $normalizedItems->count()) {
            $wasPruned = true;
        }

        return [
            'items' => $items,
            'raw_items' => $validRawItems,
            'was_pruned' => $wasPruned,
        ];
    }

    private function variantPriceAmount(Product $product, ProductVariant $variant): int
    {
        return (int) ($variant->price_amount ?? $product->price_amount);
    }

    /**
     * @return array{items: array<string, array<string, int>>, coupon_code: ?string}
     */
    private function state(Store $store): array
    {
        $state = session()->get($this->sessionKey($store), []);

        return [
            'items' => is_array($state['items'] ?? null) ? $state['items'] : [],
            'coupon_code' => isset($state['coupon_code']) && trim((string) $state['coupon_code']) !== ''
                ? Str::upper(trim((string) $state['coupon_code']))
                : null,
        ];
    }

    /**
     * @param  array{items: array<string, array<string, int>>, coupon_code: ?string}  $state
     */
    private function persistState(Store $store, array $state): void
    {
        session()->put($this->sessionKey($store), [
            'items' => $state['items'],
            'coupon_code' => $state['coupon_code'],
        ]);
    }

    private function sessionKey(Store $store): string
    {
        return 'storefront_cart.store_'.$store->id;
    }
}
