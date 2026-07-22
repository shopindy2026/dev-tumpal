<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\ReturnItem;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateReturnService
{
    /**
     * @param  array<int|string, array<string, mixed>>  $itemRows
     */
    public function create(Order $order, User $user, array $itemRows, ?string $reason = null, ?string $notes = null): OrderReturn
    {
        $this->assertOrderEligible($order);
        $this->assertUserCanCreateReturnForOrder($user, $order);

        return DB::transaction(function () use ($order, $user, $itemRows, $reason, $notes): OrderReturn {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->with(['items.variant'])
                ->where('store_id', $order->store_id)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $alreadyReturnedByItem = ReturnItem::query()
                ->selectRaw('return_items.order_item_id, COALESCE(SUM(return_items.quantity), 0) as returned_quantity')
                ->join('returns', 'returns.id', '=', 'return_items.return_id')
                ->where('returns.order_id', $lockedOrder->id)
                ->where('returns.status', '!=', OrderReturn::STATUS_CANCELED)
                ->groupBy('return_items.order_item_id')
                ->pluck('returned_quantity', 'return_items.order_item_id');

            $selectedItems = [];

            foreach ($lockedOrder->items as $item) {
                $row = $this->resolveItemRow($itemRows, $item);
                $requestedQuantity = max(0, (int) ($row['quantity'] ?? 0));

                if ($requestedQuantity === 0) {
                    continue;
                }

                $remainingQuantity = max(0, (int) $item->quantity - (int) ($alreadyReturnedByItem[$item->id] ?? 0));

                if ($requestedQuantity > $remainingQuantity) {
                    throw ValidationException::withMessages([
                        'items.'.$item->id.'.quantity' => 'Return quantity cannot exceed the remaining returnable quantity.',
                    ]);
                }

                $selectedItems[] = [
                    'order_item' => $item,
                    'quantity' => $requestedQuantity,
                    'reason' => filled($row['reason'] ?? null) ? trim((string) $row['reason']) : null,
                    'notes' => filled($row['notes'] ?? null) ? trim((string) $row['notes']) : null,
                    'restock_to_sellable' => (bool) ($row['restock_to_sellable'] ?? false),
                ];
            }

            if ($selectedItems === []) {
                throw ValidationException::withMessages([
                    'items' => 'Choose at least one item quantity to create a return.',
                ]);
            }

            $returnRecord = OrderReturn::query()->create([
                'store_id' => $lockedOrder->store_id,
                'order_id' => $lockedOrder->id,
                'created_by_user_id' => $user->id,
                'return_number' => 'RTN-'.strtoupper(Str::random(12)),
                'status' => OrderReturn::STATUS_OPEN,
                'reason' => $reason,
                'notes' => $notes,
                'requested_at' => now(),
                'processed_at' => null,
                'closed_at' => null,
            ]);

            foreach ($selectedItems as $selectedItem) {
                /** @var OrderItem $orderItem */
                $orderItem = $selectedItem['order_item'];

                ReturnItem::query()->create([
                    'return_id' => $returnRecord->id,
                    'order_item_id' => $orderItem->id,
                    'quantity' => $selectedItem['quantity'],
                    'reason' => $selectedItem['reason'],
                    'notes' => $selectedItem['notes'],
                    'restock_to_sellable' => $selectedItem['restock_to_sellable'],
                    'processed_at' => null,
                ]);
            }

            return $returnRecord->fresh(['items.orderItem.variant', 'order']);
        });
    }

    private function assertOrderEligible(Order $order): void
    {
        if (! in_array((string) $order->payment_status, [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            Order::PAYMENT_STATUS_REFUNDED,
        ], true)) {
            throw ValidationException::withMessages([
                'order' => 'Returns can be created only after the order has been paid.',
            ]);
        }
    }

    private function assertUserCanCreateReturnForOrder(User $user, Order $order): void
    {
        abort_unless(
            $user->storeUsers()
                ->where('store_id', $order->store_id)
                ->exists(),
            404,
        );
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $itemRows
     * @return array<string, mixed>
     */
    private function resolveItemRow(array $itemRows, OrderItem $item): array
    {
        return Arr::get($itemRows, $item->id, []);
    }
}
