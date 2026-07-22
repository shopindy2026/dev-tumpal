<?php

namespace App\Services;

use App\Filament\Exports\CustomerExporter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

class CustomerExportRetentionService
{
    public const DEFAULT_RETENTION_DAYS = 7;

    public function isExpired(Export $export, ?int $retentionDays = null): bool
    {
        $expiresAt = $this->expiresAt($export, $retentionDays);

        return $expiresAt !== null && $expiresAt->isPast();
    }

    public function expiresAt(Export $export, ?int $retentionDays = null): ?CarbonInterface
    {
        $baseTimestamp = $this->exportTimestamp($export);

        return $baseTimestamp?->copy()->addDays($this->normalizeRetentionDays($retentionDays));
    }

    public function pruneExpired(?int $retentionDays = null): int
    {
        $prunedCount = 0;

        $this->expiredCustomerExportsQuery($retentionDays)
            ->lazyById()
            ->each(function (Export $export) use (&$prunedCount): void {
                $export->deleteFileDirectory();
                $export->delete();

                $prunedCount++;
            });

        return $prunedCount;
    }

    /**
     * @return Builder<Export>
     */
    public function expiredCustomerExportsQuery(?int $retentionDays = null): Builder
    {
        $cutoff = now()->subDays($this->normalizeRetentionDays($retentionDays));

        return Export::query()
            ->where('exporter', CustomerExporter::class)
            ->where(function (Builder $query) use ($cutoff): void {
                $query
                    ->where('completed_at', '<=', $cutoff)
                    ->orWhere(function (Builder $query) use ($cutoff): void {
                        $query
                            ->whereNull('completed_at')
                            ->where('created_at', '<=', $cutoff);
                    });
            });
    }

    private function normalizeRetentionDays(?int $retentionDays): int
    {
        return max(1, $retentionDays ?? self::DEFAULT_RETENTION_DAYS);
    }

    private function exportTimestamp(Export $export): ?CarbonInterface
    {
        $timestamp = $export->completed_at ?? $export->created_at;

        if ($timestamp instanceof CarbonInterface) {
            return $timestamp;
        }

        if ($timestamp instanceof DateTimeInterface) {
            return CarbonImmutable::instance($timestamp);
        }

        if (is_int($timestamp) || is_float($timestamp) || (is_string($timestamp) && is_numeric($timestamp))) {
            return CarbonImmutable::createFromTimestamp((int) $timestamp);
        }

        if (is_string($timestamp) && $timestamp !== '') {
            return CarbonImmutable::parse($timestamp);
        }

        return null;
    }
}
