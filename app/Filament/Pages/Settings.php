<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\MerchantAccessService;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class Settings extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static string|\UnitEnum|null $navigationGroup = 'Store settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.pages.settings';

    #[Locked]
    public ?Store $store = null;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        abort_unless(static::hasVisibleSettingsCards(), 404);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.settings.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.settings.subheading');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && static::hasVisibleSettingsCards();
    }

    public static function canAccess(): bool
    {
        $canAccess = auth()->check() && static::hasVisibleSettingsCards();

        abort_unless($canAccess, 404);

        return true;
    }

    protected function getViewData(): array
    {
        $this->currentStoreOrFail();

        abort_unless(static::hasVisibleSettingsCards(), 404);

        return [
            'groups' => static::visibleSettingsGroups(),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
                && $this->store instanceof Store
                && $store->id === $this->store->id,
            404,
        );

        $this->store = $store;

        return $store;
    }

    private static function hasVisibleSettingsCards(): bool
    {
        foreach (static::visibleSettingsGroups() as $group) {
            if ($group['cards'] !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{label: string, cards: list<array{label: string, description: string, url: string, icon: string}>}>
     */
    private static function visibleSettingsGroups(): array
    {
        $access = app(MerchantAccessService::class);
        $groups = [];

        foreach (static::settingsGroups() as $group) {
            $cards = [];

            foreach ($group['cards'] as $card) {
                if (! $access->currentUserCanAccessModule($card['module'])) {
                    continue;
                }

                unset($card['module']);
                $cards[] = $card;
            }

            if ($cards === []) {
                continue;
            }

            $groups[] = [
                'label' => $group['label'],
                'cards' => $cards,
            ];
        }

        return $groups;
    }

    /**
     * @return list<array{label: string, cards: list<array{module: string, label: string, description: string, url: string, icon: string}>}>
     */
    private static function settingsGroups(): array
    {
        return [
            [
                'label' => __('Store'),
                'cards' => [
                    [
                        'module' => MerchantAccessService::MODULE_PAYMENTS,
                        'label' => __('Payments'),
                        'description' => __('Gateways and checkout methods'),
                        'url' => url('/admin/settings/payments'),
                        'icon' => 'heroicon-o-credit-card',
                    ],
                    [
                        'module' => MerchantAccessService::MODULE_DOMAINS,
                        'label' => __('Domains'),
                        'description' => __('Custom storefront URLs'),
                        'url' => url('/admin/settings/domains'),
                        'icon' => 'heroicon-o-globe-alt',
                    ],
                    [
                        'module' => MerchantAccessService::MODULE_SHIPPING,
                        'label' => __('Shipping'),
                        'description' => __('Origin, packages, and readiness'),
                        'url' => url('/admin/settings/shipping'),
                        'icon' => 'heroicon-o-truck',
                    ],
                    [
                        'module' => MerchantAccessService::MODULE_NOTIFICATIONS,
                        'label' => __('Notifications'),
                        'description' => __('Emails and system messages'),
                        'url' => url('/admin/settings/notifications'),
                        'icon' => 'heroicon-o-bell',
                    ],
                    [
                        'module' => MerchantAccessService::MODULE_STORE_SETTINGS,
                        'label' => __('Store settings'),
                        'description' => __('Name, contact, and branding'),
                        'url' => url('/admin/settings/store'),
                        'icon' => 'heroicon-o-cog-6-tooth',
                    ],
                ],
            ],
            [
                'label' => __('Account'),
                'cards' => [
                    [
                        'module' => MerchantAccessService::MODULE_BILLING,
                        'label' => __('Billing'),
                        'description' => __('Plan, invoices, and balance'),
                        'url' => url('/admin/billing'),
                        'icon' => 'heroicon-o-banknotes',
                    ],
                    [
                        'module' => MerchantAccessService::MODULE_STAFF,
                        'label' => __('Staff'),
                        'description' => __('Roles and permissions'),
                        'url' => url('/admin/settings/staff'),
                        'icon' => 'heroicon-o-user-group',
                    ],
                ],
            ],
        ];
    }
}
