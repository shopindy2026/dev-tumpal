<?php

namespace App\Services\Merchant\Analytics;

use App\Models\Refund;
use App\Services\MerchantAccessService;
use App\Support\AdminStoreResolver;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MerchantAnalyticsCsvService
{
    public const REPORT_DAILY = 'daily';

    public const REPORT_PRODUCTS = 'products';

    public const REPORT_PAYMENTS = 'payments';

    public const REPORT_REFUNDS = 'refunds';

    public function __construct(
        private readonly MerchantAnalyticsQueryService $queryService,
        private readonly AdminStoreResolver $storeResolver,
        private readonly MerchantAccessService $accessService,
    ) {}

    /**
     * @return array<string, string>
     */
    public function reportOptions(): array
    {
        return [
            self::REPORT_DAILY => __('merchant.analytics.export.reports.daily'),
            self::REPORT_PRODUCTS => __('merchant.analytics.export.reports.products'),
            self::REPORT_PAYMENTS => __('merchant.analytics.export.reports.payments'),
            self::REPORT_REFUNDS => __('merchant.analytics.export.reports.refunds'),
        ];
    }

    public function download(int $storeId, MerchantAnalyticsPeriod $period, string $report): StreamedResponse
    {
        abort_unless($this->accessService->currentUserCanAccessModule(MerchantAccessService::MODULE_FINANCE), 404);

        $store = $this->storeResolver->resolve(auth()->user());
        abort_unless($store !== null && $store->id === $storeId, 404);
        abort_unless(array_key_exists($report, $this->reportOptions()), 422);

        $filename = 'shopindy-analitik-'.$report.'-'.$period->filenameRange().'.csv';

        return response()->streamDownload(function () use ($storeId, $period, $report): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");

            match ($report) {
                self::REPORT_PRODUCTS => $this->writeProducts($stream, $storeId, $period),
                self::REPORT_PAYMENTS => $this->writePayments($stream, $storeId, $period),
                self::REPORT_REFUNDS => $this->writeRefunds($stream, $storeId, $period),
                default => $this->writeDaily($stream, $storeId, $period),
            };

            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  resource  $stream
     */
    private function writeDaily($stream, int $storeId, MerchantAnalyticsPeriod $period): void
    {
        $this->writeRow($stream, [
            __('merchant.analytics.tables.refunds.date'),
            __('merchant.analytics.datasets.successful_payments'),
            __('merchant.analytics.metrics.refunds'),
            __('merchant.analytics.metrics.net_sales'),
        ]);

        foreach ($this->queryService->dailySummaryRows($storeId, $period) as $row) {
            $this->writeRow($stream, [$row['date'], $row['gross_paid'], $row['refunds'], $row['net_sales']]);
        }
    }

    /**
     * @param  resource  $stream
     */
    private function writeProducts($stream, int $storeId, MerchantAnalyticsPeriod $period): void
    {
        $this->writeRow($stream, [
            __('merchant.analytics.tables.products.product'),
            __('merchant.analytics.common.variant'),
            'SKU',
            __('merchant.analytics.tables.products.orders'),
            __('merchant.analytics.tables.products.units'),
            __('merchant.analytics.tables.products.gross_sales'),
            __('merchant.analytics.tables.products.average_price'),
        ]);

        foreach ($this->queryService->productRows($storeId, $period) as $row) {
            $this->writeRow($stream, [
                $row['product'],
                $row['variant'],
                $row['sku'],
                $row['orders'],
                $row['units'],
                $row['gross_item_sales'],
                $row['average_price'],
            ]);
        }
    }

    /**
     * @param  resource  $stream
     */
    private function writePayments($stream, int $storeId, MerchantAnalyticsPeriod $period): void
    {
        $this->writeRow($stream, [
            __('merchant.analytics.tables.payments.method'),
            __('merchant.analytics.tables.payments.completed'),
            __('merchant.analytics.tables.payments.paid'),
            __('merchant.analytics.tables.payments.expired'),
            __('merchant.analytics.tables.payments.failed'),
            __('merchant.analytics.tables.payments.success_rate'),
            __('merchant.analytics.tables.payments.paid_amount'),
        ]);

        foreach ($this->queryService->paymentMethodRows($storeId, $period) as $row) {
            $this->writeRow($stream, [
                $row['method'],
                $row['completed'],
                $row['paid'],
                $row['expired'],
                $row['failed'],
                $row['success_rate'],
                $row['paid_amount'],
            ]);
        }
    }

    /**
     * @param  resource  $stream
     */
    private function writeRefunds($stream, int $storeId, MerchantAnalyticsPeriod $period): void
    {
        $this->writeRow($stream, [
            __('merchant.analytics.tables.refunds.date'),
            __('merchant.analytics.tables.refunds.refund'),
            __('merchant.analytics.tables.refunds.order'),
            __('merchant.analytics.tables.refunds.method'),
            __('merchant.analytics.tables.refunds.provider'),
            __('merchant.analytics.tables.refunds.amount'),
        ]);

        foreach ($this->queryService->refundRows($storeId, $period) as $refund) {
            $this->writeRow($stream, [
                $refund->processed_at?->setTimezone($period->timezone)->toIso8601String(),
                $refund->refund_number,
                $refund->transaction?->order?->order_number,
                $refund->refund_mode === Refund::MODE_MANUAL
                    ? __('merchant.analytics.common.manual')
                    : __('merchant.analytics.common.provider'),
                $refund->provider_code,
                (int) $refund->succeeded_amount,
            ]);
        }
    }

    /**
     * @param  resource  $stream
     * @param  list<mixed>  $cells
     */
    private function writeRow($stream, array $cells): void
    {
        fputcsv($stream, array_map(fn (mixed $cell): string|int|float => $this->safeCell($cell), $cells));
    }

    private function safeCell(mixed $value): string|int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        $value = str_replace(["\r", "\n", "\t"], ' ', (string) $value);

        return preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
