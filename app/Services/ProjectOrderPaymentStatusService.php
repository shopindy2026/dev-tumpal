<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Transaction;

class ProjectOrderPaymentStatusService
{
    public function project(Order $order): string
    {
        $transaction = $order->transactions()->latest('paid_at')->first();

        if ($transaction !== null) {
            return match ($transaction->status) {
                Transaction::STATUS_REFUNDED => Order::PAYMENT_STATUS_REFUNDED,
                Transaction::STATUS_PARTIALLY_REFUNDED => Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
                Transaction::STATUS_PAID => Order::PAYMENT_STATUS_PAID,
                default => Order::PAYMENT_STATUS_PENDING,
            };
        }

        $latestVisibleAttempt = $order->latestVisiblePaymentAttempt();

        return match ($latestVisibleAttempt?->status) {
            PaymentAttempt::STATUS_PENDING => Order::PAYMENT_STATUS_PENDING,
            PaymentAttempt::STATUS_EXPIRED => Order::PAYMENT_STATUS_EXPIRED,
            default => Order::PAYMENT_STATUS_UNPAID,
        };
    }

    public function sync(Order $order): Order
    {
        $order->forceFill([
            'payment_status' => $this->project($order),
        ])->save();

        return $order->fresh();
    }
}
