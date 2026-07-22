<?php

namespace App\Support;

class StoreTimezone
{
    public const WIB = 'Asia/Jakarta';

    public const WITA = 'Asia/Makassar';

    public const WIT = 'Asia/Jayapura';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return [self::WIB, self::WITA, self::WIT];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::WIB => __('merchant.store_timezone.options.wib'),
            self::WITA => __('merchant.store_timezone.options.wita'),
            self::WIT => __('merchant.store_timezone.options.wit'),
        ];
    }

    public static function normalize(?string $timezone): string
    {
        return in_array($timezone, self::values(), true) ? $timezone : self::WIB;
    }

    public static function abbreviation(?string $timezone): string
    {
        return match (self::normalize($timezone)) {
            self::WITA => 'WITA',
            self::WIT => 'WIT',
            default => 'WIB',
        };
    }
}
