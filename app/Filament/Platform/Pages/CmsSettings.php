<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\MediaStorageService;
use App\Services\Platform\Landing\PlatformLandingSettingsService;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Livewire\WithFileUploads;

class CmsSettings extends Page implements HasForms
{
    use InteractsWithForms;
    use InteractsWithPlatformAdmin;
    use WithFileUploads;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-8-tooth';

    protected static ?string $navigationLabel = 'Site settings';

    protected static string|\UnitEnum|null $navigationGroup = 'CMS';

    protected static ?int $navigationSort = 23;

    protected static ?string $slug = 'cms/settings';

    protected string $view = 'filament.platform.pages.cms.settings';

    /** @var array<string, mixed> */
    public array $formData = [];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->form->fill($this->formState());
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Site settings';
    }

    public function getSubheading(): ?string
    {
        return 'Manage shared platform landing site settings and brand defaults.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('formData')
            ->schema([
                Section::make('Brand assets')
                    ->schema([
                        Grid::make([
                            'default' => 1,
                            'md' => 2,
                        ])->schema([
                            TextInput::make('brand.brand_name_id')
                                ->label('Brand name (ID)')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('brand.brand_name_en')
                                ->label('Brand name (EN)')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('brand.brand_tagline_id')
                                ->label('Brand tagline (ID)')
                                ->required(),
                            TextInput::make('brand.brand_tagline_en')
                                ->label('Brand tagline (EN)')
                                ->required(),
                            $this->platformAssetUpload('asset_uploads.brand_logo', 'Brand logo', 'Upload a PNG, JPG, WEBP, or SVG logo for the platform header and footer.')
                                ->imageEditor()
                                ->imageEditorAspectRatioOptions([null, '16:9', '4:3', '1:1'])
                                ->panelAspectRatio('3:1'),
                            $this->platformAssetPreview('current_brand_logo', 'Current brand logo', 'brand.brand_logo'),
                            $this->platformAssetUpload('asset_uploads.brand_icon', 'Brand icon / favicon', 'Upload a square PNG, JPG, WEBP, or SVG icon for browser and fallback brand surfaces.')
                                ->avatar()
                                ->imageEditor()
                                ->imageEditorAspectRatioOptions(['1:1'])
                                ->panelAspectRatio('1:1'),
                            $this->platformAssetPreview('current_brand_icon', 'Current brand icon / favicon', 'brand.brand_icon'),
                        ]),
                    ]),
                Section::make('Contact and social links')
                    ->schema([
                        Grid::make([
                            'default' => 1,
                            'md' => 2,
                        ])->schema([
                            TextInput::make('contact.contact_email')
                                ->label('Contact email')
                                ->email()
                                ->required(),
                            TextInput::make('contact.contact_phone')
                                ->label('Contact phone')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('contact.support_url')
                                ->label('Support URL')
                                ->url(),
                            TextInput::make('contact.sales_url')
                                ->label('Sales URL')
                                ->url(),
                            TextInput::make('contact.social_instagram')
                                ->label('Instagram URL')
                                ->url(),
                            TextInput::make('contact.social_linkedin')
                                ->label('LinkedIn URL')
                                ->url(),
                        ]),
                    ]),
                Section::make('Footer defaults')
                    ->schema([
                        Grid::make([
                            'default' => 1,
                            'md' => 2,
                        ])->schema([
                            TextInput::make('footer.footer_blurb_id')
                                ->label('Footer blurb (ID)')
                                ->required(),
                            TextInput::make('footer.footer_blurb_en')
                                ->label('Footer blurb (EN)')
                                ->required(),
                            TextInput::make('footer.company_address_id')
                                ->label('Address (ID)'),
                            TextInput::make('footer.company_address_en')
                                ->label('Address (EN)'),
                            TextInput::make('footer.copyright_id')
                                ->label('Copyright (ID)')
                                ->required(),
                            TextInput::make('footer.copyright_en')
                                ->label('Copyright (EN)')
                                ->required(),
                        ]),
                    ]),
                Section::make('SEO defaults')
                    ->schema([
                        Grid::make([
                            'default' => 1,
                            'md' => 2,
                        ])->schema([
                            TextInput::make('seo.default_title_id')
                                ->label('Default title (ID)')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('seo.default_title_en')
                                ->label('Default title (EN)')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('seo.default_description_id')
                                ->label('Default description (ID)'),
                            TextInput::make('seo.default_description_en')
                                ->label('Default description (EN)'),
                            $this->platformAssetUpload('asset_uploads.default_og_image', 'Default OG image', 'Upload a social sharing image. A wide 1200x630 image is recommended.')
                                ->imageEditor()
                                ->imageEditorAspectRatioOptions([null, '1200:630', '16:9'])
                                ->panelAspectRatio('2:1'),
                            $this->platformAssetPreview('current_default_og_image', 'Current default OG image', 'seo.default_og_image'),
                        ]),
                    ]),
                Section::make('Brand theme')
                    ->description('Controls the public platform site colors used by buttons, gradients, highlights, and focus rings.')
                    ->schema([
                        Grid::make([
                            'default' => 1,
                            'md' => 2,
                        ])->schema([
                            $this->platformThemeColor('theme.primary_color', 'Primary color', 'Main color for buttons, links, rings, and highlights.'),
                            $this->platformThemeColor('theme.primary_foreground_color', 'Primary text color', 'Text color used on primary buttons and gradient surfaces.'),
                            $this->platformThemeColor('theme.primary_glow_color', 'Gradient end color', 'Second color used for primary gradients and glow accents.'),
                            $this->platformThemeColor('theme.accent_color', 'Accent color', 'Soft supporting color used for subtle backgrounds.'),
                            $this->platformThemeColor('theme.accent_foreground_color', 'Accent text color', 'Text color used on accent backgrounds.'),
                        ]),
                    ]),
                Section::make('Locale settings')
                    ->schema([
                        Grid::make([
                            'default' => 1,
                            'md' => 2,
                        ])->schema([
                            Select::make('locale.default_locale')
                                ->label('Default locale')
                                ->options([
                                    'id' => 'Indonesian',
                                    'en' => 'English',
                                ])
                                ->required()
                                ->in(['id', 'en']),
                            CheckboxList::make('locale.enabled_locales')
                                ->label('Enabled locales')
                                ->options([
                                    'id' => 'Indonesian',
                                    'en' => 'English',
                                ])
                                ->columns(2)
                                ->required(),
                        ]),
                    ]),
            ]);
    }

    public function saveSettings(): void
    {
        $state = $this->form->getState();
        $assetUploads = [
            'brand_logo' => data_get($state, 'asset_uploads.brand_logo'),
            'brand_icon' => data_get($state, 'asset_uploads.brand_icon'),
            'default_og_image' => data_get($state, 'asset_uploads.default_og_image'),
        ];

        Arr::forget($state, 'asset_uploads');

        $result = app(PlatformLandingSettingsService::class)->updateSettings(
            $state,
            $this->requirePlatformAdmin(),
            $assetUploads,
        );

        $this->form->fill($this->formState($result['values']));

        if ($result['changed']) {
            Notification::make()->success()->title('Site settings saved.')->send();
        }
    }

    public function assetPreviewUrl(?string $value): ?string
    {
        return app(MediaStorageService::class)->resolveUrl($value);
    }

    private function platformAssetUpload(string $name, string $label, string $helperText): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->storeFiles(false)
            ->acceptedFileTypes([
                'image/jpeg',
                'image/png',
                'image/webp',
                'image/svg+xml',
            ])
            ->imagePreviewHeight('140')
            ->panelLayout('integrated')
            ->helperText($helperText);
    }

    private function platformThemeColor(string $name, string $label, string $helperText): ColorPicker
    {
        return ColorPicker::make($name)
            ->label($label)
            ->required()
            ->regex('/^#([a-fA-F0-9]{6}|[a-fA-F0-9]{3})$/')
            ->helperText($helperText);
    }

    private function platformAssetPreview(string $name, string $label, string $statePath): Placeholder
    {
        return Placeholder::make($name)
            ->label($label)
            ->content(fn (): HtmlString => new HtmlString($this->assetPreviewMarkup(data_get($this->formData, $statePath))))
            ->visible(fn (): bool => $this->assetPreviewUrl(data_get($this->formData, $statePath)) !== null);
    }

    private function assetPreviewMarkup(mixed $value): string
    {
        $url = $this->assetPreviewUrl(is_string($value) ? $value : null);

        if ($url === null) {
            return '';
        }

        return '<a href="'.e($url).'" target="_blank" rel="noreferrer" class="inline-flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-3 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-white/10 dark:bg-white/5 dark:text-gray-100 dark:hover:bg-white/10">'
            .'<img src="'.e($url).'" alt="'.e($url).'" class="h-12 w-12 rounded-lg object-contain" />'
            .'<span>View current asset</span>'
            .'</a>';
    }

    /**
     * @param  array<string, mixed>|null  $settings
     * @return array<string, mixed>
     */
    private function formState(?array $settings = null): array
    {
        $settings ??= app(PlatformLandingSettingsService::class)->editableSettings();

        data_set($settings, 'asset_uploads', [
            'brand_logo' => null,
            'brand_icon' => null,
            'default_og_image' => null,
        ]);

        return $settings;
    }
}
