<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Customer;
use App\Models\Store;
use App\Services\CheckoutDiscountService;
use App\Services\CheckoutSubmitService;
use App\Services\MerchantBillingService;
use App\Services\StorefrontVisitorTrackingService;
use App\Services\StorePaymentMethodAvailabilityService;
use App\Services\StoreShippingReadinessService;
use App\Support\GuestOrderTracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response as InertiaResponse;

class CheckoutController extends StorefrontController
{
    public function show(
        Request $request,
        StoreShippingReadinessService $storeShippingReadinessService,
        CheckoutDiscountService $checkoutDiscountService,
        MerchantBillingService $merchantBillingService,
        StorePaymentMethodAvailabilityService $storePaymentMethodAvailabilityService,
    ): InertiaResponse {
        $store = $this->currentStore();
        $resolvedDiscount = $checkoutDiscountService->resolveAppliedDiscount($store, $this->cart->summary($store));
        $cartSummary = $resolvedDiscount['cart_summary'];
        $shippingEvaluation = $storeShippingReadinessService->evaluate($store);
        $billingCheckoutState = $merchantBillingService->checkoutState($store);
        $checkoutPaymentMethods = $this->checkoutPaymentMethods($storePaymentMethodAvailabilityService, $store);
        $enabledPaymentMethodCodes = $storePaymentMethodAvailabilityService->checkoutAvailableMethodCodes($store);
        $selectedPaymentMethodCode = $this->selectedPaymentMethodCode($enabledPaymentMethodCodes);
        $shippingQuoteError = null;

        if (count((array) ($cartSummary['items'] ?? [])) > 0) {
            $request->attributes->set(StorefrontVisitorTrackingService::REQUEST_EVENT_ATTRIBUTE, [
                'type' => StorefrontVisitorTrackingService::EVENT_CHECKOUT_STARTED,
            ]);
        }

        try {
            $storeShippingReadinessService->assertCartCanBeQuoted($store, $cartSummary);
        } catch (ValidationException $exception) {
            $shippingQuoteError = collect($exception->errors())->flatten()->first();
        }

        if ($resolvedDiscount['removed_message'] !== null) {
            session()->flash('coupon_notice', $resolvedDiscount['removed_message']);
        }

        return $this->storefrontInertia('CheckoutShow', [
            'checkout' => $this->checkoutPayload(
                $cartSummary,
                $shippingEvaluation,
                $billingCheckoutState,
                $shippingQuoteError,
                $resolvedDiscount['applied_discount'],
                $checkoutPaymentMethods,
                $selectedPaymentMethodCode,
            ),
        ]);
    }

    public function store(
        Request $request,
        CheckoutSubmitService $checkoutSubmitService,
        GuestOrderTracking $guestOrderTracking,
        StorePaymentMethodAvailabilityService $storePaymentMethodAvailabilityService,
    ): RedirectResponse {
        $store = $this->currentStore();
        $checkoutPaymentMethods = $this->checkoutPaymentMethods($storePaymentMethodAvailabilityService, $store);
        $enabledPaymentMethodCodes = $storePaymentMethodAvailabilityService->checkoutAvailableMethodCodes($store);

        if ($enabledPaymentMethodCodes === []) {
            throw ValidationException::withMessages([
                'checkout' => 'Checkout is temporarily unavailable while this store finishes payment setup.',
            ]);
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'address_line1' => ['required', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'shipping_destination_payload' => ['required', 'string', 'max:4000'],
            'shipping_courier_code' => ['required', 'string', 'max:40'],
            'shipping_service_code' => ['required', 'string', 'max:80'],
            'shipping_quote_key' => ['nullable', 'uuid'],
            'shipping_rate_key' => ['nullable', 'string', 'size:64'],
            'payment_method_code' => ['required', 'string', Rule::in($enabledPaymentMethodCodes)],
        ], [
            'payment_method_code.required' => 'Choose an available payment method to continue.',
            'payment_method_code.in' => 'Choose an available payment method to continue.',
        ]);

        $order = $checkoutSubmitService->submit($store, $validated, [
            'utm_source' => $request->query('utm_source'),
            'utm_medium' => $request->query('utm_medium'),
            'utm_campaign' => $request->query('utm_campaign'),
            'referrer' => $request->headers->get('referer'),
            'selected_payment_method_code' => $validated['payment_method_code'],
            'analytics_visitor_hash' => $request->attributes->get('storefrontVisitorHash'),
        ]);

        $guestOrderTracking->remember($store, $order);
        $request->attributes->set(StorefrontVisitorTrackingService::REQUEST_EVENT_ATTRIBUTE, [
            'type' => StorefrontVisitorTrackingService::EVENT_CHECKOUT_COMPLETED,
            'subject_id' => $order->id,
        ]);

        return redirect()->route('storefront.orders.status', ['orderNumber' => $order->order_number])
            ->with('status', 'Order created. Complete payment using the latest instructions below.');
    }

    /**
     * @return list<array{family: string, methods: list<array<string, mixed>>}>
     */
    private function checkoutPaymentMethods(StorePaymentMethodAvailabilityService $storePaymentMethodAvailabilityService, Store $store): array
    {
        return $storePaymentMethodAvailabilityService->groupedForCheckout($store);
    }

    /**
     * @param  list<string>  $enabledCodes
     */
    private function selectedPaymentMethodCode(array $enabledCodes): ?string
    {
        if ($enabledCodes === []) {
            return null;
        }

        $oldSelection = old('payment_method_code');

        return is_string($oldSelection) && in_array($oldSelection, $enabledCodes, true)
            ? $oldSelection
            : $enabledCodes[0];
    }

    /**
     * @param  array<string, mixed>  $cartSummary
     * @param  array<string, mixed>  $shippingEvaluation
     * @param  array<string, mixed>  $billingCheckoutState
     * @param  array<string, mixed>|null  $checkoutDiscount
     * @param  list<array{family: string, methods: list<array<string, mixed>>}>  $checkoutPaymentMethods
     * @return array<string, mixed>
     */
    private function checkoutPayload(
        array $cartSummary,
        array $shippingEvaluation,
        array $billingCheckoutState,
        ?string $shippingQuoteError,
        ?array $checkoutDiscount,
        array $checkoutPaymentMethods,
        ?string $selectedPaymentMethodCode,
    ): array {
        $discountAmount = (int) data_get($checkoutDiscount ?? [], 'amount', 0);
        $effectiveSubtotal = max(0, (int) ($cartSummary['subtotal_amount'] ?? 0) - $discountAmount);
        $billingBlocked = (bool) data_get($billingCheckoutState, 'blocked', false);
        $billingBlockedMessage = $billingBlocked
            ? (string) data_get($billingCheckoutState, 'message', 'Checkout is temporarily unavailable for this store.')
            : null;
        $oldDestinationPayload = old('shipping_destination_payload');
        $initialDestination = is_string($oldDestinationPayload) && $oldDestinationPayload !== ''
            ? json_decode($oldDestinationPayload, true)
            : null;
        $customerUser = Auth::guard('customer')->user();
        $customerUser = $customerUser instanceof Customer && (int) $customerUser->store_id === (int) $this->currentStore()->id
            ? $customerUser
            : null;

        return [
            'cart' => $cartSummary,
            'discount' => $checkoutDiscount,
            'discountAmount' => $discountAmount,
            'effectiveSubtotal' => $effectiveSubtotal,
            'shipping' => [
                'status' => data_get($shippingEvaluation, 'status', [
                    'label' => 'Not ready',
                    'color' => 'gray',
                    'description' => 'Shipping is not available right now.',
                ]),
                'rateTestPassed' => (bool) data_get($shippingEvaluation, 'rateTestPassed', false),
                'quoteError' => $shippingQuoteError,
                'interactionBlockedMessage' => $billingBlockedMessage ?: $shippingQuoteError,
                'searchUrl' => route('storefront.checkout.destination-search'),
                'ratesUrl' => route('storefront.checkout.shipping-rates'),
                'initialDestination' => is_array($initialDestination) ? $initialDestination : null,
                'initialCourierCode' => old('shipping_courier_code'),
                'initialServiceCode' => old('shipping_service_code'),
            ],
            'billing' => [
                'state' => $billingCheckoutState,
                'blocked' => $billingBlocked,
                'blockedMessage' => $billingBlockedMessage,
            ],
            'payment' => [
                'methodGroups' => $checkoutPaymentMethods,
                'selectedMethodCode' => $selectedPaymentMethodCode,
                'hasMethods' => collect($checkoutPaymentMethods)->sum(fn (array $group): int => count($group['methods'] ?? [])) > 0,
            ],
            'customerDefaults' => [
                'email' => old('email', $customerUser?->email),
                'name' => old('name', $customerUser?->name),
                'phone' => old('phone', $customerUser?->phone_raw),
                'addressLine1' => old('address_line1'),
                'addressLine2' => old('address_line2'),
                'couponCode' => old('coupon_code', $cartSummary['coupon_code'] ?? null),
            ],
            'routes' => [
                'submit' => route('storefront.checkout.store'),
                'couponStore' => route('storefront.checkout.coupon.store'),
                'couponDestroy' => route('storefront.checkout.coupon.destroy'),
            ],
        ];
    }
}
