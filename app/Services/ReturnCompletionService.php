<?php

namespace App\Services;

use App\Models\OrderReturn;
use App\Models\ProductVariant;
use App\Models\ReturnItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnCompletionService
{
    public function __construct(
        private readonly StockMovementRecorder $stockMovementRecorder,
    ) {}

    public function complete(OrderReturn $returnRecord, ?int $actorUserId = null): void
    {
        DB::transaction(function () use ($returnRecord, $actorUserId): void {
            /** @var OrderReturn $lockedReturn */
            $lockedReturn = OrderReturn::query()
                ->with(['items.orderItem.product'])
                ->whereKey($returnRecord->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((string) $lockedReturn->status === OrderReturn::STATUS_CANCELED) {
                throw ValidationException::withMessages([
                    'return' => 'Canceled returns cannot be completed.',
                ]);
            }

            if ((string) $lockedReturn->status === OrderReturn::STATUS_COMPLETED) {
                return;
            }

            foreach ($lockedReturn->items as $returnItem) {
                /** @var ReturnItem $returnItem */
                if ($returnItem->processed_at !== null) {
                    continue;
                }

                $orderItem = $returnItem->orderItem;

                if ($returnItem->restock_to_sellable && $orderItem?->variant_id !== null) {
                    $variant = ProductVariant::query()->whereKey($orderItem->variant_id)->lockForUpdate()->first();

                    if ($variant instanceof ProductVariant) {
                        $product = $orderItem->product ?? $variant->product;
                        $stockBefore = (int) $variant->stock_on_hand;
                        $reservedBefore = (int) $variant->reserved_quantity;

                        $variant->forceFill([
                            'stock_on_hand' => $stockBefore + (int) $returnItem->quantity,
                        ])->save();

                        if ($product !== null) {
                            $this->stockMovementRecorder->record(
                                product: $product,
                                variant: $variant,
                                eventType: 'restocked_return',
                                quantityDelta: (int) $returnItem->quantity,
                                stockBefore: $stockBefore,
                                stockAfter: (int) $variant->stock_on_hand,
                                reservedBefore: $reservedBefore,
                                reservedAfter: (int) $variant->reserved_quantity,
                                actorUserId: $actorUserId,
                                referenceType: OrderReturn::class,
                                referenceId: $lockedReturn->id,
                                metadata: [
                                    'return_item_id' => $returnItem->id,
                                    'order_item_id' => $orderItem->id,
                                ],
                            );
                        }
                    }
                }

                $returnItem->forceFill([
                    'processed_at' => now(),
                ])->save();
            }

            $lockedReturn->forceFill([
                'status' => OrderReturn::STATUS_COMPLETED,
                'processed_at' => now(),
                'closed_at' => now(),
            ])->save();
        });
    }

    public function cancel(OrderReturn $returnRecord): void
    {
        DB::transaction(function () use ($returnRecord): void {
            /** @var OrderReturn $lockedReturn */
            $lockedReturn = OrderReturn::query()->whereKey($returnRecord->id)->lockForUpdate()->firstOrFail();

            if ((string) $lockedReturn->status === OrderReturn::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'return' => 'Completed returns cannot be canceled.',
                ]);
            }

            $lockedReturn->forceFill([
                'status' => OrderReturn::STATUS_CANCELED,
                'closed_at' => now(),
            ])->save();
        });
    }
}
