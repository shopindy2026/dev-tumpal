<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\CheckoutDiscountService;
use App\Services\StorefrontVisitorTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class CartController extends StorefrontController
{
    public function show(): Response
    {
        return $this->storefrontInertia('CartShow');
    }

    public function add(Request $request, CheckoutDiscountService $checkoutDiscountService): JsonResponse|RedirectResponse
    {
        $store = $this->currentStore();

        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'redirect_to' => ['nullable', 'in:cart,checkout,back'],
        ]);

        $product = Product::query()
            ->with('variants')
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->whereKey((int) $validated['product_id'])
            ->firstOrFail();

        $variant = $this->resolveVariant($product, $validated['variant_id'] ?? null);
        $availableQuantity = max(0, (int) $variant->stock_on_hand - (int) $variant->reserved_quantity);

        if ($availableQuantity <= 0) {
            throw ValidationException::withMessages([
                'variant_id' => 'This product is currently out of stock.',
            ]);
        }

        $this->cart->add($store, $product, $variant, (int) ($validated['quantity'] ?? 1));
        $request->attributes->set(StorefrontVisitorTrackingService::REQUEST_EVENT_ATTRIBUTE, [
            'type' => StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART,
            'subject_id' => $product->id,
        ]);
        $couponNotice = $checkoutDiscountService->revalidateAfterCartMutation($store);
        $status = ($validated['redirect_to'] ?? 'back') === 'checkout' ? 'Ready for checkout' : 'Added to cart';

        if ($request->expectsJson()) {
            return $this->cartMutationJsonResponse($store, $status, $couponNotice);
        }

        $redirect = match ($validated['redirect_to'] ?? 'back') {
            'cart' => redirect('/cart')->with('status', 'Added to cart'),
            'checkout' => redirect('/checkout')->with('status', 'Ready for checkout'),
            default => redirect()->back()
                ->with('status', 'Added to cart')
                ->with('open_cart', true),
        };

        if ($couponNotice !== null) {
            $redirect->with('coupon_notice', $couponNotice);
        }

        return $redirect;
    }

    public function update(Request $request, string $lineKey, CheckoutDiscountService $checkoutDiscountService): JsonResponse|RedirectResponse
    {
        $store = $this->currentStore();

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:99'],
            'redirect_to' => ['nullable', 'in:cart,back'],
        ]);

        $this->cart->updateQuantity($store, $lineKey, (int) $validated['quantity']);
        $couponNotice = $checkoutDiscountService->revalidateAfterCartMutation($store);

        if ($request->expectsJson()) {
            return $this->cartMutationJsonResponse($store, 'Cart updated', $couponNotice);
        }

        $redirect = $this->cartMutationRedirect($request, 'Cart updated');

        if ($couponNotice !== null) {
            $redirect->with('coupon_notice', $couponNotice);
        }

        return $redirect;
    }

    public function remove(Request $request, string $lineKey, CheckoutDiscountService $checkoutDiscountService): JsonResponse|RedirectResponse
    {
        $request->validate([
            'redirect_to' => ['nullable', 'in:cart,back'],
        ]);

        $store = $this->currentStore();
        $this->cart->remove($store, $lineKey);
        $couponNotice = $checkoutDiscountService->revalidateAfterCartMutation($store);

        if ($request->expectsJson()) {
            return $this->cartMutationJsonResponse($store, 'Item removed', $couponNotice);
        }

        $redirect = $this->cartMutationRedirect($request, 'Item removed');

        if ($couponNotice !== null) {
            $redirect->with('coupon_notice', $couponNotice);
        }

        return $redirect;
    }

    private function cartMutationRedirect(Request $request, string $status): RedirectResponse
    {
        if ($request->input('redirect_to') === 'back') {
            return redirect()->back()
                ->with('status', $status)
                ->with('open_cart', true);
        }

        return redirect('/cart')->with('status', $status);
    }

    private function cartMutationJsonResponse(Store $store, string $status, ?string $couponNotice): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'couponNotice' => $couponNotice,
            'cart' => $this->cart->summary($store),
        ]);
    }

    private function resolveVariant(Product $product, mixed $variantId): ProductVariant
    {
        if ($product->has_variants) {
            if ($variantId === null || (int) $variantId <= 0) {
                throw ValidationException::withMessages([
                    'variant_id' => 'Choose a variant before adding this product.',
                ]);
            }

            return $product->variants->firstWhere('id', (int) $variantId)
                ?? throw ValidationException::withMessages([
                    'variant_id' => 'Selected variant is invalid for this product.',
                ]);
        }

        $variant = $product->variants->sortByDesc('is_default')->first();

        if ($variant === null) {
            throw ValidationException::withMessages([
                'product_id' => 'This product is missing a default variant.',
            ]);
        }

        return $variant;
    }
}
