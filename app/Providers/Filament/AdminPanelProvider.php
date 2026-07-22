<?php

namespace App\Providers\Filament;

use App\Http\Middleware\AuthenticateMerchantPanel;
use App\Http\Middleware\EnsureCentralAppHost;
use App\Http\Middleware\EnsureUserHasStore;
use App\Http\Responses\FilamentLogoutResponse;
use App\Services\MerchantAuthAppearanceService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Filament\Enums\DatabaseNotificationsPosition;
use Filament\Enums\UserMenuPosition;
use Filament\Forms\Components\Field;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Infolists\Components\Entry;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function register(): void
    {
        parent::register();

        $this->app->bind(LogoutResponseContract::class, FilamentLogoutResponse::class);
    }

    public function boot(): void
    {
        Action::configureUsing(fn (Action $action): Action => $action->translateLabel());
        ActionGroup::configureUsing(fn (ActionGroup $actionGroup): ActionGroup => $actionGroup->translateLabel());
        Entry::configureUsing(fn (Entry $entry): Entry => $entry->translateLabel());
        Field::configureUsing(fn (Field $field): Field => $field->translateLabel());
        Column::configureUsing(fn (Column $column): Column => $column->translateLabel());
        BaseFilter::configureUsing(fn (BaseFilter $filter): BaseFilter => $filter->translateLabel());
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->sidebarWidth('13.75rem')
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->databaseNotifications(position: DatabaseNotificationsPosition::Topbar)
            ->maxContentWidth(Width::Full)
            ->brandName(fn (): string => $this->merchantAdminAppearance()['brand']['name'])
            ->brandLogo(fn (): ?string => $this->merchantAdminAppearance()['brand']['logo'] ?: null)
            ->brandLogoHeight('2rem')
            ->favicon(fn (): ?string => $this->merchantAdminFavicon())
            ->colors(fn (): array => [
                'primary' => Color::hex($this->merchantAdminAppearance()['theme']['primaryColor']),
            ])
            ->navigationGroups([
                NavigationGroup::make(__('merchant.navigation.groups.store')),
                NavigationGroup::make(__('merchant.navigation.groups.sales')),
                NavigationGroup::make(__('merchant.navigation.groups.catalog')),
                NavigationGroup::make(__('merchant.navigation.groups.finance')),
                NavigationGroup::make(__('merchant.navigation.groups.storefront')),
                NavigationGroup::make(__('merchant.navigation.groups.store_settings')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn (): string => (string) view('filament.partials.merchant-admin-banners'),
            )
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->middleware([
                EnsureCentralAppHost::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                AuthenticateMerchantPanel::class,
                EnsureUserHasStore::class,
            ]);
    }

    /**
     * @return array{
     *     brand: array{name: string, logo: string, icon: string},
     *     theme: array{primaryColor: string}
     * }
     */
    private function merchantAdminAppearance(): array
    {
        return app(MerchantAuthAppearanceService::class)->resolve();
    }

    private function merchantAdminFavicon(): ?string
    {
        $brand = $this->merchantAdminAppearance()['brand'];
        $favicon = $brand['icon'] ?: $brand['logo'];

        if ($favicon === '') {
            return null;
        }

        $separator = str_contains($favicon, '?') ? '&' : '?';

        return $favicon.$separator.'v='.substr(hash('sha256', $favicon), 0, 12);
    }
}
