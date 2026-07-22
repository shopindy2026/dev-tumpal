<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Services\MerchantAccessService;
use App\Services\StoreSettingsSaveService;
use App\Support\StoreTimezone;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class StoreSettings extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithAdminStore;
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Store settings';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'settings/store';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_STORE_SETTINGS;

    protected string $view = 'filament.pages.store-settings';

    #[Locked]
    public ?Store $store = null;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->form->fill([
            'store_name' => $this->store->name,
            'contact_email' => $this->store->contact_email,
            'contact_phone' => $this->store->contact_phone,
            'timezone' => StoreTimezone::normalize($this->store->timezone),
            'logo_file' => null,
            'remove_logo' => false,
        ]);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.store_settings.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.store_settings.subheading');
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToSettings')
                ->label('Back to Settings')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Settings::getUrl()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->schema([
                Grid::make([
                    'default' => 1,
                    'xl' => 5,
                ])->schema([
                    Section::make(__('Store profile'))
                        ->description(__('Keep the core storefront identity and contact details up to date.'))
                        ->schema([
                            TextInput::make('store_name')
                                ->label('Store name')
                                ->required()
                                ->maxLength(120)
                                ->helperText(__('Shown on your storefront.')),
                            TextInput::make('contact_email')
                                ->label('Contact email')
                                ->email()
                                ->maxLength(255)
                                ->helperText(__('Used for store contact and future notifications.')),
                            TextInput::make('contact_phone')
                                ->label('WhatsApp / phone')
                                ->maxLength(50)
                                ->helperText(__('Used for store contact and click-to-chat later.')),
                            Select::make('timezone')
                                ->label(__('merchant.store_timezone.label'))
                                ->options(StoreTimezone::options())
                                ->default(StoreTimezone::WIB)
                                ->native(false)
                                ->required()
                                ->helperText(__('merchant.store_timezone.helper')),
                            FileUpload::make('logo_file')
                                ->label('Logo')
                                ->image()
                                ->imageEditor(false)
                                ->storeFiles(false)
                                ->acceptedFileTypes([
                                    'image/jpeg',
                                    'image/png',
                                    'image/webp',
                                    'image/svg+xml',
                                ])
                                ->openable()
                                ->downloadable()
                                ->helperText($this->store?->logo_url
                                    ? __('Replace logo with a new JPG, PNG, WEBP, or SVG image.')
                                    : __('Upload a JPG, PNG, WEBP, or SVG logo.')),
                            Toggle::make('remove_logo')
                                ->label('Remove logo')
                                ->visible(fn (): bool => $this->store?->logo_url !== null),
                            Actions::make([
                                Action::make('save')
                                    ->label('Save changes')
                                    ->submit('save'),
                            ])->fullWidth(),
                        ])
                        ->columnSpan([
                            'xl' => 3,
                        ]),
                    Section::make(__('Store identity'))
                        ->description(__('Reference details for this store and its current storefront state.'))
                        ->schema([
                            Placeholder::make('identity_domain')
                                ->label('Store URL')
                                ->content(fn (): string => $this->storeUrl()),
                            Placeholder::make('store_handle')
                                ->label('Handle')
                                ->content(fn (): string => $this->store?->handle ?? 'Unknown handle'),
                            Placeholder::make('store_status')
                                ->label('Storefront status')
                                ->content(fn (): string => $this->storeStatusLabel()),
                            Placeholder::make('identity_note')
                                ->label('Where this appears')
                                ->content(__('Your store name and logo are used across the storefront and merchant-facing identity surfaces.')),
                            Placeholder::make('current_logo_preview')
                                ->label('Current logo')
                                ->content(fn (): HtmlString => new HtmlString(
                                    '<div class="flex items-center gap-3">'.
                                    '<img src="'.e((string) $this->store?->logo_url).'" alt="'.e((string) $this->store?->name).'" class="h-16 w-16 rounded-xl border border-gray-200 object-cover dark:border-white/10" />'.
                                    '<span class="text-sm text-gray-500 dark:text-gray-400">'.e(__('Shown on your storefront and store identity surfaces.')).'</span>'.
                                    '</div>'
                                ))
                                ->visible(fn (): bool => $this->store?->logo_url !== null),
                        ])
                        ->columnSpan([
                            'xl' => 2,
                        ]),
                ]),
            ]);
    }

    public function save(): void
    {
        try {
            $this->store = app(StoreSettingsSaveService::class)->save(
                $this->storeOrFail(),
                $this->form->getState(),
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        $this->form->fill([
            'store_name' => $this->store->name,
            'contact_email' => $this->store->contact_email,
            'contact_phone' => $this->store->contact_phone,
            'timezone' => StoreTimezone::normalize($this->store->timezone),
            'logo_file' => null,
            'remove_logo' => false,
        ]);

        Notification::make()
            ->success()
            ->title(__('Store settings updated'))
            ->send();

        $this->redirect('/admin/settings/store', navigate: true);
    }

    private function storeUrl(): string
    {
        $store = $this->currentStoreOrFail();

        $identityDomain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('type', 'identity')
            ->where('is_primary', true)
            ->value('hostname');

        if (! is_string($identityDomain) || $identityDomain === '') {
            return __('Not available');
        }

        $scheme = app()->environment('local') ? 'http' : 'https';

        return "{$scheme}://{$identityDomain}";
    }

    private function storeStatusLabel(): string
    {
        return match ($this->store?->status) {
            'published' => __('Published'),
            'coming_soon' => __('Coming soon'),
            'inactive' => __('Inactive'),
            default => $this->store?->status ? __(ucfirst(str_replace('_', ' ', $this->store->status))) : __('Not available'),
        };
    }

    private function storeOrFail(): Store
    {
        return $this->currentStoreOrFail();
    }

    private function currentStoreOrFail(): Store
    {
        if (! $this->store instanceof Store) {
            abort(404);
        }

        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
                && $store->id === $this->store->id,
            404,
        );

        $this->store = $store;

        return $store;
    }
}
