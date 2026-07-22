<?php

namespace App\Services\Platform\Analytics;

class PlatformAnalyticsDefinitionsService
{
    /**
     * @return array{title:string,lines:list<string>}
     */
    public function note(string $context): array
    {
        return match ($context) {
            'stores' => [
                'title' => 'Help note',
                'lines' => [
                    'The date filter controls every widget on this page.',
                    'Published stores are counted as stores that are currently in published status and were created in the selected range. A dedicated publish timestamp is not tracked separately yet.',
                    'First-product stores count the date of a store\'s first product record.',
                    'First-order stores count the date of a store\'s first paid customer order.',
                    'This page is growth and activation only. It does not include traffic analytics or merchant GMV.',
                ],
            ],
            'revenue' => [
                'title' => 'Help note',
                'lines' => [
                    'The date filter controls every widget on this page.',
                    'Revenue here means platform subscription billing only. It does not include merchant order revenue or GMV.',
                    'Active paying stores are stores with paid subscription coverage at the end of the selected reporting range.',
                    'Monthly billing run-rate is a derived monthly equivalent from stores with paid subscription coverage at the report end date.',
                    'Churn counts stores whose subscription entered checkout-blocked billing state in the selected range.',
                    '30-day paid retention uses stores whose first paid subscription coverage started at least 30 days before the report end date and checks whether they still have paid coverage at that report end date.',
                ],
            ],
            default => [
                'title' => 'Help note',
                'lines' => [
                    'The date filter controls every widget on this page.',
                    'Published stores are counted as stores that are currently in published status and were created in the selected range. A dedicated publish timestamp is not tracked separately yet.',
                    'First-order stores count the date of a store\'s first paid customer order.',
                    'Monthly billing run-rate is a derived platform subscription metric. It is not merchant GMV or customer-order revenue.',
                    'Churn counts stores whose subscription entered checkout-blocked billing state in the selected range.',
                    'Traffic analytics, AI insights, and predictive metrics are intentionally excluded because those seams are not tracked here.',
                ],
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    public function metricLabels(): array
    {
        return [
            'stores_created' => 'Stores created',
            'published_stores' => 'Published stores',
            'first_product_stores' => 'First-product stores',
            'first_order_stores' => 'First-order stores',
            'active_paying_stores' => 'Active paying stores',
            'monthly_run_rate' => 'Current monthly billing run-rate',
            'churned_stores' => 'Churned stores in period',
        ];
    }
}
