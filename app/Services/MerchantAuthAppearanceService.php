<?php

namespace App\Services;

use App\Models\PlatformSiteSetting;
use Illuminate\Support\Facades\Cache;

class MerchantAuthAppearanceService
{
    public const CACHE_KEY = 'merchant-auth-appearance:v3';

    private const CACHE_TTL_SECONDS = 3600;

    private const SETTING_KEYS = [
        'brand.brand_name_id',
        'brand.brand_logo',
        'brand.brand_icon',
        'theme.primary_color',
        'theme.primary_foreground_color',
        'theme.primary_glow_color',
        'theme.accent_color',
        'theme.accent_foreground_color',
    ];

    public function __construct(
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    /**
     * @return array{
     *     brand: array{name: string, logo: string, icon: string},
     *     theme: array{
     *         primaryColor: string,
     *         primaryForegroundColor: string,
     *         primaryGlowColor: string,
     *         accentColor: string,
     *         accentForegroundColor: string
     *     }
     * }
     */
    public function resolve(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->loadAppearance(),
        );
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{
     *     brand: array{name: string, logo: string, icon: string},
     *     theme: array{
     *         primaryColor: string,
     *         primaryForegroundColor: string,
     *         primaryGlowColor: string,
     *         accentColor: string,
     *         accentForegroundColor: string
     *     }
     * }
     */
    private function loadAppearance(): array
    {
        $settings = PlatformSiteSetting::query()
            ->whereIn('key', self::SETTING_KEYS)
            ->pluck('value', 'key');
        $platformLogo = $this->mediaStorageService->resolveUrl($settings->get('brand.brand_logo')) ?? '';
        $platformIcon = $this->mediaStorageService->resolveUrl($settings->get('brand.brand_icon')) ?? '';

        return [
            'brand' => [
                'name' => (string) $settings->get('brand.brand_name_id', 'Tokoku'),
                'logo' => $this->sameOriginPlatformAssetUrl($platformLogo),
                'icon' => $this->sameOriginPlatformAssetUrl($platformIcon),
            ],
            'theme' => [
                'primaryColor' => (string) $settings->get('theme.primary_color', '#4f46e5'),
                'primaryForegroundColor' => (string) $settings->get('theme.primary_foreground_color', '#ffffff'),
                'primaryGlowColor' => (string) $settings->get('theme.primary_glow_color', '#a855f7'),
                'accentColor' => (string) $settings->get('theme.accent_color', '#f3e8ff'),
                'accentForegroundColor' => (string) $settings->get('theme.accent_foreground_color', '#581c87'),
            ],
        ];
    }

    private function sameOriginPlatformAssetUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $urlHost = parse_url($url, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (is_string($path)
            && str_starts_with($path, '/storage/platform/')
            && is_string($urlHost)
            && is_string($appHost)
            && strtolower($urlHost) === strtolower($appHost)) {
            return $path;
        }

        return $url;
    }
}
