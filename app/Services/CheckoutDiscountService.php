<?php

namespace App\Services;

use App\Models\Store;
use App\Support\StorefrontCart;
use Illuminate\Validation\ValidationException;

class CheckoutDiscountService
{
    public const REMOVED_MESSAGE = 'Your discount code was removed because your checkout no longer meets the requirements.';

    public function __construct(
        private readonly StorefrontCart $cart,
        private readonly DiscountValidationService $discountValidationService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $cartSummary
     * @return array{cart_summary: array<string, mixed>, applied_discount: ?array<string, mixed>, removed_message: ?string}
     */
    public function resolveAppliedDiscount(Store $store, array $cartSummary): array
    {
        $code = $this->discountValidationService->normalizeCode($cartSummary['coupon_code'] ?? null);

        if ($code === null) {
            return [
                'cart_summary' => $cartSummary,
                'applied_discount' => null,
                'removed_message' => null,
            ];
        }

        try {
            $appliedDiscount = $this->discountValidationService->validateForCheckout($store, $code, (int) ($cartSummary['subtotal_amount'] ?? 0));
        } catch (ValidationException) {
            $this->cart->setCouponCode($store, null);

            return [
                'cart_summary' => $this->cart->summary($store),
                'applied_discount' => null,
                'removed_message' => self::REMOVED_MESSAGE,
            ];
        }

        return [
            'cart_summary' => $cartSummary,
            'applied_discount' => $appliedDiscount,
            'removed_message' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $cartSummary
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function apply(Store $store, string $couponCode, array $cartSummary): array
    {
        $appliedDiscount = $this->discountValidationService->validateForCheckout($store, $couponCode, (int) ($cartSummary['subtotal_amount'] ?? 0));
        $this->cart->setCouponCode($store, $couponCode);

        return $appliedDiscount;
    }

    public function remove(Store $store): void
    {
        $this->cart->setCouponCode($store, null);
    }

    public function revalidateAfterCartMutation(Store $store): ?string
    {
        $resolved = $this->resolveAppliedDiscount($store, $this->cart->summary($store));

        return $resolved['removed_message'];
    }

    /**
     * @param  array<string, mixed>  $cartSummary
     * @return array<string, mixed>|null
     *
     * @throws ValidationException
     */
    public function resolveForOrderOrFail(Store $store, array $cartSummary): ?array
    {
        $code = $this->discountValidationService->normalizeCode($cartSummary['coupon_code'] ?? null);

        if ($code === null) {
            return null;
        }

        try {
            return $this->discountValidationService->validateForCheckout($store, $code, (int) ($cartSummary['subtotal_amount'] ?? 0), true);
        } catch (ValidationException) {
            $this->cart->setCouponCode($store, null);
            session()->flash('coupon_notice', self::REMOVED_MESSAGE);

            throw ValidationException::withMessages([
                'checkout' => self::REMOVED_MESSAGE,
            ]);
        }
    }
}
