<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;

class StockMovementRecorder
{
    public function record(
        Product $product,
        ?ProductVariant $variant,
        string $eventType,
        int $quantityDelta,
        int $stockBefore,
        int $stockAfter,
        int $reservedBefore = 0,
        int $reservedAfter = 0,
        ?int $actorUserId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null,
        array $metadata = [],
    ): StockMovement {
        return StockMovement::query()->create([
            'store_id' => $product->store_id,
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'actor_user_id' => $actorUserId,
            'event_type' => $eventType,
            'quantity_delta' => $quantityDelta,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $reservedAfter,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
            'metadata_json' => $metadata === [] ? null : $metadata,
        ]);
    }
}
