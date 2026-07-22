<?php

namespace App\Services\Platform\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PlatformAnalyticsFilterService
{
    public const PRESET_LAST_7_DAYS = 'last_7_days';
    public const PRESET_LAST_30_DAYS = 'last_30_days';
    public const PRESET_LAST_90_DAYS = 'last_90_days';
    public const PRESET_MONTH_TO_DATE = 'month_to_date';
    public const PRESET_QUARTER_TO_DATE = 'quarter_to_date';
    public const PRESET_YEAR_TO_DATE = 'year_to_date';
    public const PRESET_CUSTOM = 'custom';

    /**
     * @return array<string, string>
     */
    public function presetOptions(): array
    {
        return [
            self::PRESET_LAST_7_DAYS => 'Last 7 days',
            self::PRESET_LAST_30_DAYS => 'Last 30 days',
            self::PRESET_LAST_90_DAYS => 'Last 90 days',
            self::PRESET_MONTH_TO_DATE => 'Month to date',
            self::PRESET_QUARTER_TO_DATE => 'Quarter to date',
            self::PRESET_YEAR_TO_DATE => 'Year to date',
            self::PRESET_CUSTOM => 'Custom range',
        ];
    }

    /**
     * @return array{preset:string,start_date:?string,end_date:?string}
     */
    public function defaultFilterInput(): array
    {
        return [
            'preset' => self::PRESET_LAST_30_DAYS,
            'start_date' => null,
            'end_date' => null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $filters
     * @return array{
     *     preset:string,
     *     start_date:?string,
     *     end_date:?string,
     *     start:Carbon,
     *     end:Carbon,
     *     label:string,
     *     grain:string,
     *     bucket_step:string,
     *     bucket_count:int,
     *     is_custom:bool,
     *     applied_input:array{preset:string,start_date:?string,end_date:?string}
     * }
     */
    public function normalize(?array $filters): array
    {
        $filters = is_array($filters) ? $filters : [];
        $defaults = $this->defaultFilterInput();
        $preset = (string) ($filters['preset'] ?? $defaults['preset']);

        if (! array_key_exists($preset, $this->presetOptions())) {
            $preset = $defaults['preset'];
        }

        $now = now();
        $customStart = $this->parseDate($filters['start_date'] ?? null)?->startOfDay();
        $customEnd = $this->parseDate($filters['end_date'] ?? null)?->endOfDay();

        if ($preset === self::PRESET_CUSTOM && $customStart instanceof Carbon && $customEnd instanceof Carbon) {
            $start = $customStart->copy();
            $end = $customEnd->copy();
        } else {
            [$start, $end] = $this->presetRange($preset, $now);
        }

        if ($start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        if ($end->gt($now)) {
            $end = $now->copy()->endOfDay();
        }

        if ($start->gt($end)) {
            $start = $end->copy()->startOfDay();
        }

        $days = max(1, $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $grain = $days <= 31 ? 'daily' : ($days <= 120 ? 'weekly' : 'monthly');

        return [
            'preset' => $preset,
            'start_date' => $customStart?->toDateString(),
            'end_date' => $customEnd?->toDateString(),
            'start' => $start,
            'end' => $end,
            'label' => $this->rangeLabel($preset, $start, $end),
            'grain' => $grain,
            'bucket_step' => $grain,
            'bucket_count' => $days,
            'is_custom' => $preset === self::PRESET_CUSTOM,
            'applied_input' => [
                'preset' => $preset,
                'start_date' => $preset === self::PRESET_CUSTOM ? $start->toDateString() : $customStart?->toDateString(),
                'end_date' => $preset === self::PRESET_CUSTOM ? $end->toDateString() : $customEnd?->toDateString(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $filters
     * @return Collection<int, array{index:int,start:Carbon,end:Carbon,label:string,key:string}>
     */
    public function buckets(?array $filters): Collection
    {
        $normalized = $this->normalize($filters);
        $start = $normalized['start']->copy()->startOfDay();
        $end = $normalized['end']->copy()->endOfDay();
        $grain = $normalized['grain'];
        $buckets = collect();
        $cursor = $start->copy();
        $index = 0;

        while ($cursor->lte($end)) {
            $bucketStart = $cursor->copy();
            $bucketEnd = match ($grain) {
                'monthly' => $cursor->copy()->endOfMonth()->endOfDay(),
                'weekly' => $cursor->copy()->addDays(6)->endOfDay(),
                default => $cursor->copy()->endOfDay(),
            };

            if ($bucketEnd->gt($end)) {
                $bucketEnd = $end->copy();
            }

            $buckets->push([
                'index' => $index,
                'start' => $bucketStart,
                'end' => $bucketEnd,
                'label' => $this->bucketLabel($grain, $bucketStart, $bucketEnd),
                'key' => $bucketStart->toDateString(),
            ]);

            $cursor = match ($grain) {
                'monthly' => $bucketStart->copy()->addMonth()->startOfMonth(),
                'weekly' => $bucketStart->copy()->addWeek()->startOfDay(),
                default => $bucketStart->copy()->addDay()->startOfDay(),
            };
            $index++;
        }

        return $buckets;
    }

    /**
     * @param  array<string, mixed>|null  $filters
     */
    public function label(?array $filters): string
    {
        return $this->normalize($filters)['label'];
    }

    /**
     * @param  array<string, mixed>|null  $filters
     */
    public function grain(?array $filters): string
    {
        return $this->normalize($filters)['grain'];
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{Carbon, Carbon}
     */
    private function presetRange(string $preset, Carbon $now): array
    {
        return match ($preset) {
            self::PRESET_LAST_7_DAYS => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            self::PRESET_LAST_90_DAYS => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            self::PRESET_MONTH_TO_DATE => [$now->copy()->startOfMonth()->startOfDay(), $now->copy()->endOfDay()],
            self::PRESET_QUARTER_TO_DATE => [$now->copy()->startOfQuarter()->startOfDay(), $now->copy()->endOfDay()],
            self::PRESET_YEAR_TO_DATE => [$now->copy()->startOfYear()->startOfDay(), $now->copy()->endOfDay()],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        };
    }

    private function rangeLabel(string $preset, Carbon $start, Carbon $end): string
    {
        return match ($preset) {
            self::PRESET_LAST_7_DAYS => 'Last 7 days',
            self::PRESET_LAST_30_DAYS => 'Last 30 days',
            self::PRESET_LAST_90_DAYS => 'Last 90 days',
            self::PRESET_MONTH_TO_DATE => 'Month to date',
            self::PRESET_QUARTER_TO_DATE => 'Quarter to date',
            self::PRESET_YEAR_TO_DATE => 'Year to date',
            default => $start->format('d M Y').' - '.$end->format('d M Y'),
        };
    }

    private function bucketLabel(string $grain, Carbon $start, Carbon $end): string
    {
        return match ($grain) {
            'monthly' => $start->format('M Y'),
            'weekly' => $start->format('d M').' - '.$end->format('d M'),
            default => $start->format('d M'),
        };
    }
}
