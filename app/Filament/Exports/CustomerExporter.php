<?php

namespace App\Filament\Exports;

use App\Models\Customer;
use App\Services\CustomerCrmMetricsService;
use App\Services\CustomerSegmentService;
use Carbon\CarbonInterface;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

class CustomerExporter extends Exporter
{
    protected static ?string $model = Customer::class;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $metricsCache = [];

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')
                ->label('Name')
                ->state(fn (Customer $record): string => self::safeCell($record->name ?: 'Customer #'.$record->id)),
            ExportColumn::make('email')
                ->label('Email')
                ->state(fn (Customer $record): string => self::safeCell($record->email)),
            ExportColumn::make('phone')
                ->label('Phone / WhatsApp')
                ->state(fn (Customer $record): string => self::safeCell($record->phone_raw)),
            ExportColumn::make('email_status')
                ->label('Email status')
                ->state(fn (Customer $record, CustomerExporter $exporter): string => self::safeCell($exporter->emailStatusFor($record)['label'])),
            ExportColumn::make('email_opt_in')
                ->label('Email opt-in')
                ->state(fn (Customer $record): string => self::yesNo((bool) $record->email_opt_in)),
            ExportColumn::make('whatsapp_opt_in')
                ->label('WhatsApp opt-in')
                ->state(fn (Customer $record): string => self::yesNo((bool) $record->whatsapp_opt_in)),
            ExportColumn::make('segments')
                ->label('Segments')
                ->state(fn (Customer $record, CustomerExporter $exporter): string => self::safeCell(implode(', ', $exporter->segmentsFor($record)))),
            ExportColumn::make('paid_orders_count')
                ->label('Paid orders')
                ->state(fn (Customer $record, CustomerExporter $exporter): int => (int) $exporter->metricsFor($record)['paid_orders_count']),
            ExportColumn::make('total_spent')
                ->label('Total spent')
                ->state(fn (Customer $record, CustomerExporter $exporter): int => (int) $exporter->metricsFor($record)['total_spent']),
            ExportColumn::make('average_order_value')
                ->label('Average order value')
                ->state(fn (Customer $record, CustomerExporter $exporter): int => (int) $exporter->metricsFor($record)['average_order_value']),
            ExportColumn::make('first_order_at')
                ->label('First order date')
                ->state(fn (Customer $record, CustomerExporter $exporter): string => self::dateCell($exporter->metricsFor($record)['first_order_at'])),
            ExportColumn::make('last_order_at')
                ->label('Last order date')
                ->state(fn (Customer $record, CustomerExporter $exporter): string => self::dateCell($exporter->metricsFor($record)['last_order_at'])),
            ExportColumn::make('days_since_last_order')
                ->label('Days since last order')
                ->state(fn (Customer $record, CustomerExporter $exporter): ?int => $exporter->metricsFor($record)['days_since_last_order']),
            ExportColumn::make('last_discount_code')
                ->label('Last discount used')
                ->state(fn (Customer $record, CustomerExporter $exporter): string => self::safeCell($exporter->metricsFor($record)['last_discount_code'] ?? '')),
            ExportColumn::make('suppression_status')
                ->label('Suppression status')
                ->state('No suppression record'),
        ];
    }

    /**
     * @return array<ExportFormat>
     */
    public function getFormats(): array
    {
        return [ExportFormat::Csv];
    }

    public function getFileName(Export $export): string
    {
        return 'customers-'.$export->getKey();
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your customer export has completed and '.Number::format($export->successful_rows).' '.str('row')->plural($export->successful_rows).' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.Number::format($failedRowsCount).' '.str('row')->plural($failedRowsCount).' failed to export.';
        }

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    public function metricsFor(Customer $customer): array
    {
        return $this->metricsCache[$customer->id] ??= app(CustomerCrmMetricsService::class)->metricsForCustomer($customer);
    }

    /**
     * @return list<string>
     */
    private function segmentsFor(Customer $customer): array
    {
        return app(CustomerSegmentService::class)->segmentsForMetrics($this->metricsFor($customer));
    }

    /**
     * @return array{label: string, color: string, description: string}
     */
    private function emailStatusFor(Customer $customer): array
    {
        return app(CustomerSegmentService::class)->emailStatusFor($customer);
    }

    private static function dateCell(mixed $date): string
    {
        return $date instanceof CarbonInterface
            ? $date->format('Y-m-d')
            : '';
    }

    private static function yesNo(bool $value): string
    {
        return $value ? 'Yes' : 'No';
    }

    private static function safeCell(mixed $value): string
    {
        $rawValue = (string) $value;
        $value = trim($rawValue);

        if (
            $value !== ''
            && (
                preg_match('/^[\t\r]/', $rawValue) === 1
                || preg_match('/^[=+\-@]/', $value) === 1
            )
        ) {
            return "'".$value;
        }

        return $value;
    }
}
