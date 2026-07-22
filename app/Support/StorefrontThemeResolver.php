<?php

namespace App\Support;

use App\Models\Store;
use App\Models\StoreTheme;
use App\Services\StoreThemeService;

class StorefrontThemeResolver
{
    private const DEFAULT_THEME = 'minimal';

    public function __construct(
        private readonly StoreThemeService $themeService,
    ) {}

    public function themeKeyForStore(Store $store): string
    {
        return $this->themeKeyForTheme($this->themeService->ensureForStore($store));
    }

    public function themeKeyForTheme(StoreTheme $theme): string
    {
        return match ($this->themeService->publishedPresetKey($theme)) {
            'fashion' => 'fashion',
            'skincare' => 'skincare',
            'beauty_skincare' => 'beauty-skincare',
            'velvet_vogue' => 'velvet-vogue',
            'single_product' => 'single-product',
            default => self::DEFAULT_THEME,
        };
    }
}
