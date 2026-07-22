<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Store;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchantInventoryService
{
    public function __construct(
        private readonly StockMovementRecorder $stockMovementRecorder,
    ) {}

    /**
     * @param  array{search?: string, product?: string|int}  $filters
     * @return LengthAwarePaginator<int, ProductVariant>
     */
    public function currentStockRows(Store $store, array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $productId = (int) ($filters['product'] ?? 0);

        $query = ProductVariant::query()
            ->select('product_variants.*')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.store_id', $store->id)
            ->with([
                'product:id,store_id,title,kode_barang,track_inventory,has_variants',
            ])
            ->orderByDesc('products.updated_at')
            ->orderBy('products.title')
            ->orderBy('product_variants.id');

        if ($productId > 0) {
            $query->where('products.id', $productId);
        }

        if ($search !== '') {
            $query->where(static function (Builder $builder) use ($search): void {
                $builder
                    ->where('products.title', 'like', '%'.$search.'%')
                    ->orWhere('products.kode_barang', 'like', '%'.$search.'%')
                    ->orWhere('product_variants.sku', 'like', '%'.$search.'%')
                    ->orWhere('product_variants.option1_value', 'like', '%'.$search.'%')
                    ->orWhere('product_variants.option2_value', 'like', '%'.$search.'%');
            });
        }

        return $query->paginate(15, ['product_variants.*'], 'stock_page')->withQueryString();
    }

    /**
     * @param  array{search?: string, event?: string, actor?: string|int, product?: string|int}  $filters
     * @return LengthAwarePaginator<int, StockMovement>
     */
    public function movementHistory(Store $store, array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $event = trim((string) ($filters['event'] ?? ''));
        $actorUserId = (int) ($filters['actor'] ?? 0);
        $productId = (int) ($filters['product'] ?? 0);

        $query = StockMovement::query()
            ->where('store_id', $store->id)
            ->with([
                'product:id,title,kode_barang',
                'variant:id,product_id,sku,option1_value,option2_value,is_default',
                'actor:id,name,email',
            ])
            ->latest('id');

        if ($productId > 0) {
            $query->where('product_id', $productId);
        }

        if ($search !== '') {
            $query->where(static function (Builder $builder) use ($search): void {
                $builder
                    ->where('notes', 'like', '%'.$search.'%')
                    ->orWhereHas('product', static function (Builder $productQuery) use ($search): void {
                        $productQuery
                            ->where('title', 'like', '%'.$search.'%')
                            ->orWhere('kode_barang', 'like', '%'.$search.'%');
                    })
                    ->orWhereHas('variant', static function (Builder $variantQuery) use ($search): void {
                        $variantQuery
                            ->where('sku', 'like', '%'.$search.'%')
                            ->orWhere('option1_value', 'like', '%'.$search.'%')
                            ->orWhere('option2_value', 'like', '%'.$search.'%');
                    })
                    ->orWhereHas('actor', static function (Builder $actorQuery) use ($search): void {
                        $actorQuery
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($event !== '') {
            $query->where('event_type', $event);
        }

        if ($actorUserId > 0) {
            $query->where('actor_user_id', $actorUserId);
        }

        return $query->paginate(15, ['*'], 'history_page')->withQueryString();
    }

    public function adjustStock(
        Store $store,
        int $variantId,
        string $direction,
        int $quantity,
        ?int $actorUserId = null,
        ?string $notes = null,
    ): ProductVariant {
        return DB::transaction(function () use ($store, $variantId, $direction, $quantity, $actorUserId, $notes): ProductVariant {
            $variant = ProductVariant::query()
                ->whereKey($variantId)
                ->whereHas('product', static fn (Builder $builder): Builder => $builder->where('store_id', $store->id))
                ->with('product')
                ->lockForUpdate()
                ->firstOrFail();

            $product = $variant->product;

            if (! $product instanceof Product) {
                abort(404);
            }

            $stockBefore = (int) $variant->stock_on_hand;
            $reservedBefore = (int) $variant->reserved_quantity;
            $signedQuantity = $direction === 'add' ? $quantity : (-1 * $quantity);
            $stockAfter = $stockBefore + $signedQuantity;

            if ($stockAfter < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stock cannot go below zero.',
                ]);
            }

            $variant->forceFill([
                'stock_on_hand' => $stockAfter,
            ])->save();

            $this->stockMovementRecorder->record(
                product: $product,
                variant: $variant,
                eventType: $direction === 'add' ? 'manual_add' : 'manual_remove',
                quantityDelta: $signedQuantity,
                stockBefore: $stockBefore,
                stockAfter: (int) $variant->stock_on_hand,
                reservedBefore: $reservedBefore,
                reservedAfter: (int) $variant->reserved_quantity,
                actorUserId: $actorUserId,
                referenceType: Product::class,
                referenceId: $product->id,
                notes: $notes,
            );

            return $variant->fresh();
        });
    }
}
