<?php

namespace App\Services;

use App\Models\Customer;

class CustomerSegmentService
{
    /**
     * @return list<string>
     */
    public function segmentsFor(Customer $customer): array
    {
        return $this->segmentsForMetrics(
            app(CustomerCrmMetricsService::class)->metricsForCustomer($customer),
        );
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @return list<string>
     */
    public function segmentsForMetrics(array $metrics): array
    {
        $paidOrdersCount = (int) ($metrics['paid_orders_count'] ?? 0);
        $daysSinceLastOrder = $metrics['days_since_last_order'] ?? null;
        $segments = [];

        if (app(CustomerCrmMetricsService::class)->isVip($metrics)) {
            $segments[] = 'VIP';
        }

        if ($paidOrdersCount === 0) {
            $segments[] = __('New customer');
        } elseif ($paidOrdersCount === 1) {
            $segments[] = __('First-time buyer');
        } else {
            $segments[] = __('Repeat buyer');
        }

        if (is_int($daysSinceLastOrder) && $daysSinceLastOrder >= 60) {
            $segments[] = __('Inactive 60+ days');
        } elseif (is_int($daysSinceLastOrder) && $daysSinceLastOrder >= 30) {
            $segments[] = __('Inactive 30+ days');
        }

        return $segments;
    }

    /**
     * @return array{label: string, color: string, description: string}
     */
    public function emailStatusFor(Customer $customer): array
    {
        if (trim((string) $customer->email) === '') {
            return [
                'label' => __('Email unavailable'),
                'color' => 'gray',
                'description' => __('No email address is available for this customer.'),
            ];
        }

        if (! (bool) $customer->email_opt_in) {
            return [
                'label' => __('Opted out'),
                'color' => 'danger',
                'description' => __('Customer email marketing is disabled for this profile.'),
            ];
        }

        return [
            'label' => __('Email eligible'),
            'color' => 'success',
            'description' => __('Customer can receive merchant email automations when retention is enabled.'),
        ];
    }

    public function colorForSegment(string $segment): string
    {
        return match ($segment) {
            'VIP' => 'warning',
            'Repeat buyer', __('Repeat buyer') => 'success',
            'First-time buyer', __('First-time buyer') => 'info',
            'Inactive 60+ days', __('Inactive 60+ days') => 'danger',
            'Inactive 30+ days', __('Inactive 30+ days') => 'warning',
            default => 'gray',
        };
    }
}
