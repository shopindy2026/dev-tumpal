<?php

namespace App\Http\Controllers\Storefront\Customer;

use App\Http\Controllers\Storefront\StorefrontController;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\ExpirePaymentAttemptService;
use App\Services\StorefrontOrderPaymentPresentationService;
use App\Services\XenditReconcileProviderStateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Response as InertiaResponse;

class OrderController extends StorefrontController
{
    public function show(
        string $orderNumber,
        Request $request,
        ExpirePaymentAttemptService $expirePaymentAttemptService,
        StorefrontOrderPaymentPresentationService $paymentPresentationService,
        XenditReconcileProviderStateService $xenditReconcileProviderStateService,
    ): InertiaResponse {
        $customer = Auth::guard('customer')->user();
        abort_if(! $customer instanceof Customer, 403);

        $order = Order::query()
            ->with(['items', 'paymentIntent.paymentAttempts', 'shipment', 'shippingAddress', 'shippingLine', 'transactions'])
            ->where('store_id', $this->currentStore()->id)
            ->where('order_number', $orderNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $latestVisiblePaymentAttempt = $order->latestVisiblePaymentAttempt();

        if ($latestVisiblePaymentAttempt !== null) {
            $this->refreshPendingProviderState($latestVisiblePaymentAttempt, $xenditReconcileProviderStateService);
            $order->refresh();
            $order->loadMissing(['items', 'paymentIntent.paymentAttempts', 'shipment', 'shippingAddress', 'shippingLine', 'transactions']);
            $latestVisiblePaymentAttempt = $order->latestVisiblePaymentAttempt();

            if ($latestVisiblePaymentAttempt !== null) {
                $expirePaymentAttemptService->ensureExpiredIfPastDeadline($latestVisiblePaymentAttempt);
                $order->refresh();
                $order->loadMissing(['items', 'paymentIntent.paymentAttempts', 'shipment', 'shippingAddress', 'shippingLine', 'transactions']);
                $latestVisiblePaymentAttempt = $order->latestVisiblePaymentAttempt();
            }
        }

        $paymentPresentation = $paymentPresentationService->build($order, $latestVisiblePaymentAttempt, $request, false);

        return $this->storefrontInertia('AccountOrderShow', [
            'account' => [
                'pageTitle' => 'Order '.$order->order_number,
                'pageSubtitle' => $order->storefrontStatusLabel().' · '.$order->created_at->format('d M Y'),
                'customer' => $this->accountCustomerPayload($customer),
                'routes' => [
                    'dashboard' => route('storefront.account.dashboard'),
                    'orders' => route('storefront.account.orders'),
                    'trackOrder' => route('storefront.orders.track'),
                    'logout' => route('storefront.account.logout'),
                ],
            ],
            'order' => $this->orderDetailPayload($order, $latestVisiblePaymentAttempt, $paymentPresentation),
        ]);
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
