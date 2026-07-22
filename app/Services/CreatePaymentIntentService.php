<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentIntent;
use Illuminate\Support\Str;

class CreatePaymentIntentService
{
    public function create(Order $order, ?Customer $customer = null): PaymentIntent
    {
        return PaymentIntent::query()->create([
            'store_id' => $order->store_id,
            'order_id' => $order->id,
            'customer_id' => $customer?->id,
            'intent_number' => $this->generateIntentNumber(),
            'amount' => $order->total_amount,
            'currency' => $order->currency,
            'status' => PaymentIntent::STATUS_PAYMENT_PENDING,
            'expires_at' => now()->addDay(),
            'paid_at' => null,
            'canceled_at' => null,
            'metadata_json' => [
                'order_number' => $order->order_number,
            ],
        ]);
    }

    private function generateIntentNumber(): string
    {
        return 'PI-'.strtoupper(Str::random(12));
    }
}
