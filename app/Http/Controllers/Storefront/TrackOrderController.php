<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Order;
use App\Support\GuestOrderTracking;
use App\Support\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

class TrackOrderController extends StorefrontController
{
    public function create(): InertiaResponse
    {
        return $this->storefrontInertia('OrderTrack', [
            'trackOrder' => [
                'routes' => [
                    'submit' => route('storefront.orders.track.submit'),
                ],
                'defaults' => [
                    'orderNumber' => old('order_number'),
                    'contact' => old('contact'),
                ],
            ],
        ]);
    }

    public function store(Request $request, GuestOrderTracking $guestOrderTracking): RedirectResponse
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string', 'max:30'],
            'contact' => ['required', 'string', 'max:190'],
        ]);

        $order = $this->lookupOrder(
            trim((string) $validated['order_number']),
            trim((string) $validated['contact']),
        );

        if ($order === null) {
            return back()
                ->withInput($request->only('order_number', 'contact'))
                ->withErrors(['contact' => 'We could not find an order that matches those details.']);
        }

        $guestOrderTracking->remember($this->currentStore(), $order);

        return redirect('/orders/'.$order->order_number);
    }

    private function lookupOrder(string $orderNumber, string $contact): ?Order
    {
        $store = $this->currentStore();
        $contact = trim($contact);

        return Order::query()
            ->with(['customer', 'paymentIntent.paymentAttempts', 'shipment', 'shippingAddress', 'shippingLine', 'items', 'transactions'])
            ->where('store_id', $store->id)
            ->where('order_number', $orderNumber)
            ->where(function ($query) use ($contact): void {
                if (str_contains($contact, '@')) {
                    $normalizedEmail = strtolower($contact);
                    $query->whereRaw('LOWER(customer_email_snapshot) = ?', [$normalizedEmail])
                        ->orWhereHas('customer', static fn ($customerQuery) => $customerQuery->whereRaw('LOWER(email) = ?', [$normalizedEmail]));

                    return;
                }

                $normalizedPhone = PhoneNormalizer::normalize($contact);
                $phoneCandidates = array_values(array_unique([$contact, $normalizedPhone]));

                $query->whereIn('customer_phone_snapshot', $phoneCandidates)
                    ->orWhereHas('customer', static fn ($customerQuery) => $customerQuery->where('phone_normalized', $normalizedPhone));
            })
            ->first();
    }
}
