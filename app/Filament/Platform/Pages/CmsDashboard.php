<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\PlatformFaqItem;
use App\Models\PlatformFeatureCard;
use App\Models\PlatformLogoItem;
use App\Models\PlatformTestimonial;
use App\Services\Platform\Landing\PlatformLandingFaqService;
use App\Services\Platform\Landing\PlatformLandingLibraryService;
use App\Services\Platform\Landing\PlatformLandingNavigationService;
use App\Services\Platform\Landing\PlatformLandingPageService;
use App\Services\Platform\Landing\PlatformLandingSettingsService;
use Filament\Pages\Page;

class CmsDashboard extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'CMS';

    protected static string | \UnitEnum | null $navigationGroup = 'CMS';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'cms';

    protected string $view = 'filament.platform.pages.cms.dashboard';

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        app(PlatformLandingPageService::class)->ensureDefaults();
        app(PlatformLandingNavigationService::class)->ensureDefaults();
        app(PlatformLandingLibraryService::class)->ensureDefaults();
        app(PlatformLandingFaqService::class)->ensureDefaults();
        app(PlatformLandingSettingsService::class)->editableSettings();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Platform CMS';
    }

    public function getSubheading(): ?string
    {
        return 'Manage public marketing pages, navigation, reusable content, FAQ, and global site settings.';
    }

    protected function getViewData(): array
    {
        return [
            'overview' => app(PlatformLandingPageService::class)->overview(),
            'reusableCounts' => [
                'faq' => PlatformFaqItem::query()->count(),
                'testimonials' => PlatformTestimonial::query()->count(),
                'logos' => PlatformLogoItem::query()->count(),
                'features' => PlatformFeatureCard::query()->count(),
            ],
        ];
    }
}
