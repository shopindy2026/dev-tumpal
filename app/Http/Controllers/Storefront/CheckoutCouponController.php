<?php

namespace App\Http\Controllers\Storefront;

use App\Services\CheckoutDiscountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CheckoutCouponController extends StorefrontController
{
    public function store(Request $request, CheckoutDiscountService $checkoutDiscountService): RedirectResponse
    {
        $validated = $request->validate([
            'coupon_code' => ['required', 'string', 'max:40'],
        ]);

        $store = $this->currentStore();

        try {
            $checkoutDiscountService->apply($store, (string) $validated['coupon_code'], $this->cart->summary($store));
        } catch (ValidationException $exception) {
            return redirect('/checkout')
                ->withErrors($exception->errors())
                ->withInput();
        }

        return redirect('/checkout')->with('status', 'Coupon applied.');
    }

    public function destroy(CheckoutDiscountService $checkoutDiscountService): RedirectResponse
    {
        $checkoutDiscountService->remove($this->currentStore());

        return redirect('/checkout')->with('status', 'Coupon removed.');
    }
}
