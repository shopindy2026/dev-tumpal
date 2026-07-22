<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\ExpirePaymentAttemptService;
use App\Services\RetryOrderPaymentService;
use App\Services\StorefrontOrderPaymentPresentationService;
use App\Services\XenditReconcileProviderStateService;
use App\Support\GuestOrderTracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Response as InertiaResponse;

class OrderStatusController extends StorefrontController
{
    public function show(
        string $orderNumber,
        Request $request,
        GuestOrderTracking $guestOrderTracking,
        ExpirePaymentAttemptService $expirePaymentAttemptService,
        StorefrontOrderPaymentPresentationService $paymentPresentationService,
        XenditReconcileProviderStateService $xenditReconcileProviderStateService,
    ): InertiaResponse {
        $order = Order::query()
            ->with(['items', 'paymentIntent.paymentAttempts', 'shipment', 'shippingAddress', 'shippingLine', 'customer', 'transactions'])
            ->where('store_id', $this->currentStore()->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $customerUser = Auth::guard('customer')->user();
        $canViewAsCustomer = $customerUser instanceof Customer && (int) $order->customer_id === (int) $customerUser->id;
        $canViewAsGuest = $guestOrderTracking->canAccess($this->currentStore(), $order->order_number);

        abort_unless($canViewAsCustomer || $canViewAsGuest, 404);

        $latestVisiblePaymentAttempt = $order->latestVisiblePaymentAttempt();

        if ($latestVisiblePaymentAttempt !== null) {
            $this->refreshPendingProviderState($latestVisiblePaymentAttempt, $xenditReconcileProviderStateService);
            $order->refresh();
            $order->loadMissing(['items', 'paymentIntent.paymentAttempts', 'shipment', 'shippingAddress', 'shippingLine', 'customer', 'transactions']);
            $latestVisiblePaymentAttempt = $order->latestVisiblePaymentAttempt();

            if ($latestVisiblePaymentAttempt !== null) {
                $expirePaymentAttemptService->ensureExpiredIfPastDeadline($latestVisiblePaymentAttempt);
                $order->refresh();
                $order->loadMissing(['items', 'paymentIntent.paymentAttempts', 'shipment', 'shippingAddress', 'shippingLine', 'customer', 'transactions']);
                $latestVisiblePaymentAttempt = $order->latestVisiblePaymentAttempt();
            }
        }

        $paymentPresentation = $paymentPresentationService->build($order, $latestVisiblePaymentAttempt, $request);

        return $this->storefrontInertia('OrderStatus', [
            'order' => $this->orderDetailPayload($order, $latestVisiblePaymentAttempt, $paymentPresentation),
        ]);
    }

    public function retry(string $orderNumber, GuestOrderTracking $guestOrderTracking, RetryOrderPaymentService $retryOrderPaymentService): RedirectResponse
    {
        $order = Order::query()
            ->where('store_id', $this->currentStore()->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $customerUser = Auth::guard('customer')->user();
        $canViewAsCustomer = $customerUser instanceof Customer && (int) $order->customer_id === (int) $customerUser->id;
        $canViewAsGuest = $guestOrderTracking->canAccess($this->currentStore(), $order->order_number);

        abort_unless($canViewAsCustomer || $canViewAsGuest, 404);

        $retryOrderPaymentService->retry($order);
        $guestOrderTracking->remember($this->currentStore(), $order);

        return redirect()->route('storefront.orders.status', ['orderNumber' => $order->order_number])
            ->with('status', 'A fresh payment attempt is ready.');
    }

    private function refreshPendingProviderState(
        PaymentAttempt $paymentAttempt,
        XenditReconcileProviderStateService $xenditReconcileProviderStateService,
    ): void {
        if ($paymentAttempt->provider_code !== EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            return;
        }

        if (! in_array($paymentAttempt->status, [PaymentAttempt::STATUS_PENDING, PaymentAttempt::STATUS_MANUAL_REVIEW], true)) {
            return;
        }

        try {
            $xenditReconcileProviderStateService->reconcile([
                'payment_attempt' => $paymentAttempt,
            ]);
        } catch (\Throwable $throwable) {
            report($throwable);
        }
    }
}
