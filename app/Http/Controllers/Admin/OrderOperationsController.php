<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ShipmentLabelDocument;
use App\Services\EnterprisePickupService;
use App\Services\EnterpriseShipmentCancellationService;
use App\Services\EnterpriseShipmentTrackingService;
use App\Services\MerchantFulfillmentService;
use App\Services\RetryOrderPaymentService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderOperationsController extends Controller
{
    public function retryPayment(Request $request, int $order, AdminStoreResolver $adminStoreResolver, RetryOrderPaymentService $retryOrderPaymentService): RedirectResponse
    {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $orderRecord = Order::query()
            ->where('store_id', $store->id)
            ->whereKey($order)
            ->firstOrFail();

        try {
            $retryOrderPaymentService->retry($orderRecord, $request->user()?->id);

            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('status', 'A fresh payment attempt is ready.');
        } catch (ValidationException $exception) {
            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('error', (string) (Arr::first(Arr::flatten($exception->errors())) ?? 'A new payment link could not be generated.'));
        } catch (\Throwable $exception) {
            report($exception);

            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('error', 'A new payment link could not be generated right now.');
        }
    }

    public function markPacked(Request $request, int $order, AdminStoreResolver $adminStoreResolver, MerchantFulfillmentService $merchantFulfillmentService): RedirectResponse
    {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $orderRecord = Order::query()
            ->with(['shipment', 'items', 'paymentIntent.paymentAttempts', 'transactions'])
            ->where('store_id', $store->id)
            ->whereKey($order)
            ->firstOrFail();

        try {
            $merchantFulfillmentService->markPacked($orderRecord, $store);

            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('status', 'Order marked as packed.');
        } catch (ValidationException $exception) {
            return $this->redirectToOrderContext($request, $orderRecord)
                ->withErrors($exception->errors());
        }
    }

    public function saveTracking(Request $request, int $order, AdminStoreResolver $adminStoreResolver, MerchantFulfillmentService $merchantFulfillmentService): RedirectResponse
    {
        return $this->updateShipmentTracking(
            $request,
            $order,
            $adminStoreResolver,
            $merchantFulfillmentService,
            $request->boolean('mark_as_shipped'),
        );
    }

    public function markShipped(Request $request, int $order, AdminStoreResolver $adminStoreResolver, MerchantFulfillmentService $merchantFulfillmentService): RedirectResponse
    {
        return $this->updateShipmentTracking(
            $request,
            $order,
            $adminStoreResolver,
            $merchantFulfillmentService,
            true,
        );
    }

    public function printPackingSlip(Request $request, int $order, AdminStoreResolver $adminStoreResolver): View
    {
        return $this->printDocument($request, $order, $adminStoreResolver, 'packing-slip');
    }

    public function printAddressLabel(Request $request, int $order, AdminStoreResolver $adminStoreResolver): View
    {
        return $this->printDocument($request, $order, $adminStoreResolver, 'address-label');
    }

    public function requestEnterprisePickup(
        Request $request,
        int $order,
        AdminStoreResolver $adminStoreResolver,
        EnterprisePickupService $pickupService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());
        abort_unless($store !== null, 403);
        $validated = $request->validate([
            'pickup_date' => ['required', 'date', 'after_or_equal:today'],
            'pickup_time' => ['required', 'date_format:H:i'],
            'pickup_vehicle' => ['required', 'string', 'in:Motor,Mobil,Truk'],
        ]);

        try {
            $pickupService->createRequest($store, [$order], $validated, $request->user()?->id);

            return $this->redirectToOrderContext($request, Order::query()->where('store_id', $store->id)->findOrFail($order))
                ->with('status', 'AWB generation and pickup request were queued.');
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        } catch (\Throwable $exception) {
            report($exception);

            return $this->redirectToOrderContext($request, Order::query()->where('store_id', $store->id)->findOrFail($order))
                ->with('error', 'The pickup could not be queued. No duplicate request was created; review the delivery and try again.');
        }
    }

    public function refreshEnterpriseShipment(
        Request $request,
        int $order,
        AdminStoreResolver $adminStoreResolver,
        EnterpriseShipmentTrackingService $trackingService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());
        abort_unless($store !== null, 403);
        $orderRecord = Order::query()->with('shipment')->where('store_id', $store->id)->findOrFail($order);
        abort_unless($orderRecord->shipment !== null, 404);
        try {
            $trackingService->sync($orderRecord->shipment);
        } catch (ValidationException $exception) {
            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('error', (string) (Arr::first(Arr::flatten($exception->errors())) ?? 'Delivery status could not be refreshed.'));
        } catch (\Throwable $exception) {
            report($exception);

            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('error', 'The courier could not be reached. The saved delivery state was not overwritten.');
        }

        return $this->redirectToOrderContext($request, $orderRecord)->with('status', 'Delivery status refreshed.');
    }

    public function cancelEnterpriseShipment(
        Request $request,
        int $order,
        AdminStoreResolver $adminStoreResolver,
        EnterpriseShipmentCancellationService $cancellationService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());
        abort_unless($store !== null, 403);
        $orderRecord = Order::query()->with('shipment')->where('store_id', $store->id)->findOrFail($order);
        abort_unless($orderRecord->shipment !== null, 404);
        try {
            $cancellationService->cancel($orderRecord->shipment);
        } catch (ValidationException $exception) {
            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('error', (string) (Arr::first(Arr::flatten($exception->errors())) ?? 'Courier shipment could not be canceled.'));
        } catch (\Throwable $exception) {
            report($exception);

            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('error', 'The cancellation result could not be confirmed. Refresh or reconcile it before trying again.');
        }

        return $this->redirectToOrderContext($request, $orderRecord)->with('status', 'Courier shipment canceled.');
    }

    public function downloadEnterpriseLabel(
        Request $request,
        int $order,
        int $label,
        AdminStoreResolver $adminStoreResolver,
    ): StreamedResponse {
        $store = $adminStoreResolver->resolve($request->user());
        abort_unless($store !== null, 403);
        $document = ShipmentLabelDocument::query()
            ->where('store_id', $store->id)
            ->whereKey($label)
            ->whereHas('shipments.order', fn ($query) => $query->where('orders.id', $order)->where('orders.store_id', $store->id))
            ->firstOrFail();
        abort_unless($document->status === 'generated' && filled($document->storage_disk) && filled($document->storage_path), 404);

        return Storage::disk((string) $document->storage_disk)
            ->download((string) $document->storage_path, 'shipping-label-'.$order.'.pdf');
    }

    private function updateShipmentTracking(
        Request $request,
        int $order,
        AdminStoreResolver $adminStoreResolver,
        MerchantFulfillmentService $merchantFulfillmentService,
        bool $markShipped,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $validated = $request->validate([
            'courier_name' => ['nullable', 'string', 'max:80'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => [
                'nullable',
                'url',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $scheme = parse_url((string) $value, PHP_URL_SCHEME);

                    if ($scheme !== null && ! in_array(strtolower($scheme), ['http', 'https'], true)) {
                        $fail('Tracking URL must use HTTP or HTTPS.');
                    }
                },
            ],
            'notes' => ['nullable', 'string'],
        ]);

        $orderRecord = Order::query()
            ->with(['shipment', 'items', 'paymentIntent.paymentAttempts', 'transactions'])
            ->where('store_id', $store->id)
            ->whereKey($order)
            ->firstOrFail();

        try {
            if ($markShipped) {
                $merchantFulfillmentService->saveTracking($orderRecord, $validated, true, $store);

                return $this->redirectToOrderContext($request, $orderRecord)
                    ->with('status', 'Tracking details were saved and the order was marked as shipped.');
            }

            $merchantFulfillmentService->saveTracking($orderRecord, $validated, false, $store);

            return $this->redirectToOrderContext($request, $orderRecord)
                ->with('status', 'Tracking details were saved.');
        } catch (ValidationException $exception) {
            return $this->redirectToOrderContext($request, $orderRecord)
                ->withErrors($exception->errors());
        }
    }

    private function printDocument(Request $request, int $order, AdminStoreResolver $adminStoreResolver, string $type): View
    {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            abort(403);
        }

        $orderRecord = Order::query()
            ->with(['items.variant', 'shippingAddress', 'shippingLine', 'shipment'])
            ->where('store_id', $store->id)
            ->whereKey($order)
            ->firstOrFail();

        return view(match ($type) {
            'packing-slip' => 'filament.pages.order-print-packing-slip',
            default => 'filament.pages.order-print-address-label',
        }, [
            'store' => $store,
            'order' => $orderRecord,
            'shipment' => $orderRecord->shipment,
        ]);
    }

    private function redirectToOrderContext(Request $request, Order $order): RedirectResponse
    {
        return redirect(
            $request->input('return_to') === 'delivery'
                ? '/admin/deliveries/'.$order->id
                : '/admin/orders/'.$order->id
        );
    }
}
