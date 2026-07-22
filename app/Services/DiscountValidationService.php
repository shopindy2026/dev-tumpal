<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\Store;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DiscountValidationService
{
    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateForCheckout(Store $store, string $couponCode, int $subtotalAmount, bool $lockForUpdate = false): array
    {
        $normalizedCode = $this->normalizeCode($couponCode);

        if ($normalizedCode === null) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code is invalid.',
            ]);
        }

        $query = Discount::query()
            ->where('store_id', $store->id)
            ->where('code', $normalizedCode);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $discount = $query->first();

        if (! $discount instanceof Discount) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code is invalid.',
            ]);
        }

        if ($discount->status !== Discount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code is invalid.',
            ]);
        }

        if ($discount->starts_at?->isFuture()) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code is not active yet.',
            ]);
        }

        if ($discount->ends_at?->isPast()) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code has expired.',
            ]);
        }

        if ($discount->minimum_subtotal !== null && $subtotalAmount < (int) $discount->minimum_subtotal) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code requires a higher subtotal.',
            ]);
        }

        if ($discount->usage_limit_total !== null && $discount->redemptions()->count() >= (int) $discount->usage_limit_total) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code has reached its usage limit.',
            ]);
        }

        if ($discount->applies_to !== 'items_subtotal') {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code cannot be applied to your current checkout.',
            ]);
        }

        $discountAmount = $this->calculateDiscountAmount($discount, $subtotalAmount);

        if ($discountAmount <= 0) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This code cannot be applied to your current checkout.',
            ]);
        }

        return [
            'discount' => $discount,
            'code' => $normalizedCode,
            'type' => $discount->type,
            'value' => (int) $discount->value,
            'amount' => $discountAmount,
            'subtotal_before_discount' => $subtotalAmount,
            'subtotal_after_discount' => max(0, $subtotalAmount - $discountAmount),
        ];
    }

    public function normalizeCode(?string $couponCode): ?string
    {
        $normalized = Str::upper(trim((string) $couponCode));

        return $normalized === '' ? null : $normalized;
    }

    private function calculateDiscountAmount(Discount $discount, int $subtotalAmount): int
    {
        if ($discount->type === Discount::TYPE_PERCENT) {
            return (int) floor($subtotalAmount * ((int) $discount->value / 100));
        }

        return min($subtotalAmount, (int) $discount->value);
    }
}
