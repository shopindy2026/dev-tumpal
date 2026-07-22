<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\ResolveNotificationTemplateService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Support\Enums\Size;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;

class EditNotificationTemplate extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settings/notifications/templates/{template}/edit';

    protected string $view = 'filament.pages.edit-notification-template';

    #[Locked]
    public ?Store $store = null;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $editor = null;

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        $middleware = static::getRouteMiddleware($panel);

        if ($configuration) {
            $middleware = [
                ...$middleware,
                "page-configuration:{$configuration->getKey()}",
            ];
        }

        Route::get(static::getRoutePath($panel), static::class)
            ->middleware($middleware)
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->where('template', '[A-Za-z0-9\-_]+(?:--[A-Za-z0-9\-_]+){2}')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $template): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $state = [
            'subject' => old('subject'),
            'body' => old('body'),
            'is_active' => old('is_active'),
        ];

        $this->editor = app(ResolveNotificationTemplateService::class)->editor(
            $this->store,
            $template,
            array_filter($state, static fn ($value): bool => $value !== null),
        );

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Edit notification template';
    }

    public function getSubheading(): ?string
    {
        return 'Customize this message for your store.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToTemplates')
                ->label('Back to Templates')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(NotificationTemplates::getUrl()),
        ];
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();

        return [
            'store' => $store,
            'editor' => $this->editor,
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }
}
