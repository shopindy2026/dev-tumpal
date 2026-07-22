<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\Platform\Landing\PlatformLandingPricingService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class CmsPricing extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Pricing content';

    protected static string | \UnitEnum | null $navigationGroup = 'CMS';

    protected static ?int $navigationSort = 28;

    protected static ?string $slug = 'cms/pricing';

    protected string $view = 'filament.platform.pages.cms.pricing';

    /** @var array<string, mixed> */
    public array $formData = [];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->formData = app(PlatformLandingPricingService::class)->content();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Pricing content';
    }

    public function getSubheading(): ?string
    {
        return 'Manage pricing page content while keeping pricing truth aligned with platform settings.';
    }

    public function savePricingContent(): void
    {
        $result = app(PlatformLandingPricingService::class)->save($this->formData, $this->requirePlatformAdmin());
        $this->formData = $result['content'];

        if ($result['changed']) {
            Notification::make()->success()->title('Pricing content saved.')->send();
        }
    }

    protected function getViewData(): array
    {
        return [
            'pricingTruth' => app(PlatformLandingPricingService::class)->truthSummary(),
        ];
    }
}
