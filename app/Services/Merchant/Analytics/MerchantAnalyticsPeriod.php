<?php

namespace App\Services\Merchant\Analytics;

use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Throwable;

final readonly class MerchantAnalyticsPeriod
{
    public const PRESET_TODAY = 'today';

    public const PRESET_YESTERDAY = 'yesterday';

    public const PRESET_LAST_7_DAYS = 'last_7_days';

    public const PRESET_LAST_30_DAYS = 'last_30_days';

    public const PRESET_LAST_90_DAYS = 'last_90_days';

    public const PRESET_MONTH_TO_DATE = 'month_to_date';

    public const PRESET_CUSTOM = 'custom';

    public const COMPARE_PREVIOUS = 'previous_period';

    public const COMPARE_NONE = 'none';

    private const MAX_DAYS = 366;

    private function __construct(
        public string $preset,
        public string $timezone,
        public CarbonImmutable $start,
        public CarbonImmutable $endExclusive,
        public CarbonImmutable $localStart,
        public CarbonImmutable $localEndExclusive,
        public string $comparison,
        public bool $customInputWasValid,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function presetOptions(): array
    {
        return [
            self::PRESET_TODAY => __('merchant.analytics.presets.today'),
            self::PRESET_YESTERDAY => __('merchant.analytics.presets.yesterday'),
            self::PRESET_LAST_7_DAYS => __('merchant.analytics.presets.last_7_days'),
            self::PRESET_LAST_30_DAYS => __('merchant.analytics.presets.last_30_days'),
            self::PRESET_LAST_90_DAYS => __('merchant.analytics.presets.last_90_days'),
            self::PRESET_MONTH_TO_DATE => __('merchant.analytics.presets.month_to_date'),
            self::PRESET_CUSTOM => __('merchant.analytics.presets.custom'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function comparisonOptions(): array
    {
        return [
            self::COMPARE_PREVIOUS => __('merchant.analytics.comparison_options.previous'),
            self::COMPARE_NONE => __('merchant.analytics.comparison_options.none'),
        ];
    }

    /**
     * @return array{preset:string,start_date:null,end_date:null,comparison:string}
     */
    public static function defaultFilterInput(): array
    {
        return [
            'preset' => self::PRESET_LAST_30_DAYS,
            'start_date' => null,
            'end_date' => null,
            'comparison' => self::COMPARE_PREVIOUS,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $filters
     */
    public static function fromFilters(
        ?array $filters,
        ?CarbonImmutable $now = null,
        string $timezone = StoreTimezone::WIB,
    ): self {
        $filters ??= [];
        $today = ($now ?? CarbonImmutable::now('UTC'))->setTimezone($timezone)->startOfDay();
        $preset = (string) ($filters['preset'] ?? self::PRESET_LAST_30_DAYS);
        $comparison = ($filters['comparison'] ?? self::COMPARE_PREVIOUS) === self::COMPARE_NONE
            ? self::COMPARE_NONE
            : self::COMPARE_PREVIOUS;

        if (! array_key_exists($preset, self::presetOptions())) {
            $preset = self::PRESET_LAST_30_DAYS;
        }

        $customInputWasValid = true;

        if ($preset === self::PRESET_CUSTOM) {
            [$localStart, $localEndExclusive, $customInputWasValid] = self::customRange($filters, $today, $timezone);

            if (! $customInputWasValid) {
                $preset = self::PRESET_LAST_30_DAYS;
            }
        }

        if ($preset !== self::PRESET_CUSTOM) {
            [$localStart, $localEndExclusive] = self::presetRange($preset, $today);
        }

        return self::fromLocalRange(
            $preset,
            $timezone,
            $localStart,
            $localEndExclusive,
            $comparison,
            $customInputWasValid,
        );
    }

    public static function between(
        CarbonImmutable $start,
        CarbonImmutable $endInclusive,
        string $timezone = 'UTC',
    ): self {
        $localStart = $start->setTimezone($timezone)->startOfDay();
        $localEndExclusive = $endInclusive->setTimezone($timezone)->addDay()->startOfDay();

        return self::fromLocalRange(
            self::PRESET_CUSTOM,
            $timezone,
            $localStart,
            $localEndExclusive,
            self::COMPARE_NONE,
            true,
        );
    }

    public function endInclusive(): CarbonImmutable
    {
        return $this->localEndExclusive->subSecond();
    }

    public function dayCount(): int
    {
        return $this->localStart->diffInDays($this->localEndExclusive);
    }

    public function hasComparison(): bool
    {
        return $this->comparison === self::COMPARE_PREVIOUS;
    }

    public function previous(): self
    {
        $days = $this->dayCount();
        $previousEnd = $this->localStart;

        return self::fromLocalRange(
            self::PRESET_CUSTOM,
            $this->timezone,
            $previousEnd->subDays($days),
            $previousEnd,
            self::COMPARE_NONE,
            true,
        );
    }

    public function label(): string
    {
        return $this->localStart->format('d M Y').' – '.$this->endInclusive()->format('d M Y');
    }

    public function filenameRange(): string
    {
        return $this->localStart->toDateString().'-'.$this->endInclusive()->toDateString();
    }

    public function contains(CarbonImmutable $timestamp): bool
    {
        return $timestamp->greaterThanOrEqualTo($this->start)
            && $timestamp->lessThan($this->endExclusive);
    }

    public function localize(CarbonImmutable $timestamp): CarbonImmutable
    {
        return $timestamp->setTimezone($this->timezone);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{CarbonImmutable, CarbonImmutable, bool}
     */
    private static function customRange(array $filters, CarbonImmutable $today, string $timezone): array
    {
        $start = self::parseDate($filters['start_date'] ?? null, $timezone);
        $end = self::parseDate($filters['end_date'] ?? null, $timezone);

        if (! $start instanceof CarbonImmutable || ! $end instanceof CarbonImmutable) {
            [$fallbackStart, $fallbackEnd] = self::presetRange(self::PRESET_LAST_30_DAYS, $today);

            return [$fallbackStart, $fallbackEnd, false];
        }

        $start = $start->startOfDay();
        $end = $end->startOfDay();
        $days = $start->diffInDays($end) + 1;

        if ($start->greaterThan($end) || $end->greaterThan($today) || $days > self::MAX_DAYS) {
            [$fallbackStart, $fallbackEnd] = self::presetRange(self::PRESET_LAST_30_DAYS, $today);

            return [$fallbackStart, $fallbackEnd, false];
        }

        return [$start, $end->addDay(), true];
    }

    private static function parseDate(mixed $value, string $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, $timezone);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private static function presetRange(string $preset, CarbonImmutable $today): array
    {
        return match ($preset) {
            self::PRESET_TODAY => [$today, $today->addDay()],
            self::PRESET_YESTERDAY => [$today->subDay(), $today],
            self::PRESET_LAST_7_DAYS => [$today->subDays(6), $today->addDay()],
            self::PRESET_LAST_90_DAYS => [$today->subDays(89), $today->addDay()],
            self::PRESET_MONTH_TO_DATE => [$today->startOfMonth(), $today->addDay()],
            default => [$today->subDays(29), $today->addDay()],
        };
    }

    private static function fromLocalRange(
        string $preset,
        string $timezone,
        CarbonImmutable $localStart,
        CarbonImmutable $localEndExclusive,
        string $comparison,
        bool $customInputWasValid,
    ): self {
        return new self(
            $preset,
            $timezone,
            $localStart->utc(),
            $localEndExclusive->utc(),
            $localStart,
            $localEndExclusive,
            $comparison,
            $customInputWasValid,
        );
    }
}
