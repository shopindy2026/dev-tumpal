<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Http\Controllers\Admin\ProductController;
use App\Models\Product;
use App\Models\Store;
use App\Services\MediaStorageService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

abstract class ProductFormPage extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithAdminStore;
    use InteractsWithForms;

    private const DEFAULT_WEIGHT_GRAMS = 500;

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?int $productId = null;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToProducts')
                ->label('Back to products')
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(url('/admin/products')),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make([
                    'default' => 1,
                    'xl' => 5,
                ])->schema([
                    Group::make([
                        Section::make(__('Basic info'))
                            ->description(__('Shown on your storefront and product pages.'))
                            ->schema([
                                TextInput::make('title')
                                    ->label('Product title')
                                    ->required()
                                    ->maxLength(180)
                                    ->autofocus(),
                                TextInput::make('kode_barang')
                                    ->label('Kode Barang')
                                    ->required()
                                    ->maxLength(80),
                                RichEditor::make('description_html')
                                    ->label('Description')
                                    ->toolbarButtons([
                                        'bold',
                                        'italic',
                                        'bulletList',
                                        'orderedList',
                                        'undo',
                                        'redo',
                                    ]),
                            ]),
                        Section::make(__('Media'))
                            ->description(__('These images are used as default product images. Variant images can override them.'))
                            ->schema([
                                Repeater::make('product_images')
                                    ->label('Product images')
                                    ->defaultItems(1)
                                    ->reorderableWithButtons()
                                    ->collapsible()
                                    ->schema([
                                        Hidden::make('existing_url'),
                                        Hidden::make('preview_url')
                                            ->dehydrated(false),
                                        Placeholder::make('image_preview')
                                            ->label('Current image')
                                            ->visible(fn (Get $get): bool => filled($get('preview_url')))
                                            ->content(function (Get $get): HtmlString {
                                                $previewUrl = (string) $get('preview_url');

                                                return new HtmlString(
                                                    sprintf(
                                                        '<img src="%s" alt="Current product image" class="h-24 w-24 rounded-xl border border-gray-200 object-cover dark:border-white/10">',
                                                        e($previewUrl),
                                                    ),
                                                );
                                            }),
                                        FileUpload::make('upload')
                                            ->label('Image')
                                            ->image()
                                            ->storeFiles(false),
                                        TextInput::make('alt_text')
                                            ->label('Alt text')
                                            ->maxLength(200),
                                        TextInput::make('position')
                                            ->label('Position')
                                            ->numeric()
                                            ->default(0)
                                            ->minValue(0),
                                    ])
                                    ->columns([
                                        'default' => 1,
                                        'lg' => 2,
                                        'xl' => 4,
                                    ]),
                            ]),
                        Section::make(__('Pricing'))
                            ->schema([
                                Grid::make(2)->schema([
                                    TextInput::make('price_amount')
                                        ->label('Price')
                                        ->helperText('Current selling price')
                                        ->mask(RawJs::make('$money($input)'))
                                        ->stripCharacters(',')
                                        ->numeric()
                                        ->required()
                                        ->minValue(0),
                                    TextInput::make('cost_price')
                                        ->label('Cost price')
                                        ->helperText('Your internal base cost for this product')
                                        ->mask(RawJs::make('$money($input)'))
                                        ->stripCharacters(',')
                                        ->numeric()
                                        ->required()
                                        ->minValue(0),
                                    TextInput::make('compare_at_price_amount')
                                        ->label('Compare-at price')
                                        ->helperText('Optional reference price for sale display')
                                        ->mask(RawJs::make('$money($input)'))
                                        ->stripCharacters(',')
                                        ->numeric()
                                        ->minValue(0),
                                ]),
                            ]),
                        Section::make(__('Inventory & shipping'))
                            ->schema([
                                Toggle::make('track_inventory')
                                    ->label('Track inventory')
                                    ->default(true),
                                Grid::make(2)->schema([
                                    TextInput::make('simple_stock')
                                        ->label('Stock quantity')
                                        ->numeric()
                                        ->minValue(0)
                                        ->visible(fn (Get $get): bool => ! (bool) $get('has_variants')),
                                    TextInput::make('simple_sku')
                                        ->label('SKU (non-variant)')
                                        ->maxLength(80)
                                        ->visible(fn (Get $get): bool => ! (bool) $get('has_variants')),
                                ]),
                                Grid::make(2)->schema([
                                    TextInput::make('weight_grams')
                                        ->label('Weight (grams)')
                                        ->helperText('Required for shipping calculation.')
                                        ->numeric()
                                        ->required()
                                        ->default(self::DEFAULT_WEIGHT_GRAMS)
                                        ->minValue(1),
                                    TextInput::make('length_mm')
                                        ->label('Length (mm)')
                                        ->numeric()
                                        ->minValue(0),
                                ]),
                            ]),
                        Section::make(__('Variants'))
                            ->schema([
                                Toggle::make('has_variants')
                                    ->label(__('This product has variants'))
                                    ->live()
                                    ->afterStateUpdated(function (bool $state, Get $get, Set $set): void {
                                        if (! $state) {
                                            $set('variant_builder', $this->emptyVariantBuilder());
                                            $set('variant_rows', []);

                                            return;
                                        }
                                    }),
                            ]),
                        Section::make(__('Variant combinations'))
                            ->visible(fn (Get $get): bool => (bool) $get('has_variants'))
                            ->schema([
                                Actions::make([
                                    $this->makeAddVariantGroupAction(),
                                    $this->makeEditVariantGroupAction('warna'),
                                    $this->makeEditVariantGroupAction('ukuran'),
                                    $this->makeEditVariantGroupAction('lainnya'),
                                ]),
                                Repeater::make('variant_rows')
                                    ->label('Variant combinations')
                                    ->default([])
                                    ->addable(false)
                                    ->reorderable(false)
                                    ->collapsible()
                                    ->schema([
                                        Hidden::make('id'),
                                        Hidden::make('option1_value'),
                                        Hidden::make('option2_value'),
                                        Hidden::make('option3_value'),
                                        Grid::make(7)->schema([
                                            Placeholder::make('variant_label')
                                                ->label('Variant')
                                                ->content(function (Get $get): string {
                                                    $parts = array_values(array_filter([
                                                        $get('option1_value'),
                                                        $get('option2_value'),
                                                        $get('option3_value'),
                                                    ]));

                                                    return $parts === [] ? 'Default' : implode(' / ', $parts);
                                                }),
                                            TextInput::make('sku')
                                                ->label('Kode varian')
                                                ->required(fn (Get $get): bool => $this->variantCombinationRowExists($get))
                                                ->maxLength(80),
                                            TextInput::make('price_amount')
                                                ->label('Price')
                                                ->required(fn (Get $get): bool => $this->variantCombinationRowExists($get))
                                                ->mask(RawJs::make('$money($input)'))
                                                ->stripCharacters(',')
                                                ->numeric()
                                                ->minValue(0),
                                            TextInput::make('cost_price')
                                                ->label('Cost price')
                                                ->required(fn (Get $get): bool => $this->variantCombinationRowExists($get))
                                                ->mask(RawJs::make('$money($input)'))
                                                ->stripCharacters(',')
                                                ->numeric()
                                                ->minValue(0),
                                            TextInput::make('compare_at_price_amount')
                                                ->label('Compare-at price')
                                                ->mask(RawJs::make('$money($input)'))
                                                ->stripCharacters(',')
                                                ->numeric()
                                                ->minValue(0),
                                            TextInput::make('weight_grams')
                                                ->label('Berat (grams)')
                                                ->numeric()
                                                ->default(self::DEFAULT_WEIGHT_GRAMS)
                                                ->minValue(1),
                                            TextInput::make('stock_on_hand')
                                                ->label('Stock')
                                                ->required(fn (Get $get): bool => $this->variantCombinationRowExists($get))
                                                ->numeric()
                                                ->default(0)
                                                ->minValue(0),
                                        ]),
                                    ]),
                                SchemaView::make('filament.pages.partials.variant-option-group-cards')
                                    ->visible(fn (): bool => $this->variantOptionGroups() !== [])
                                    ->viewData(fn (): array => [
                                        'groups' => $this->variantOptionGroups(),
                                    ]),
                            ]),
                    ])->columnSpan([
                        'default' => 1,
                        'xl' => 3,
                    ]),
                    Group::make([
                        Section::make(__('Publishing'))
                            ->schema([
                                Toggle::make('is_published')
                                    ->label('Published')
                                    ->helperText(__('Turn on to publish this product to your storefront.'))
                                    ->default(true),
                            ]),
                        Section::make(__('Homepage'))
                            ->visible(fn (): bool => $this->store?->storefront_mode === 'single_product')
                            ->schema([
                                Toggle::make('set_as_homepage_main_product')
                                    ->label('Set as homepage main product'),
                            ]),
                        Section::make(__('Specs'))
                            ->schema([
                                Grid::make(2)
                                    ->schema([
                                        Textarea::make('specs.material')
                                            ->label('Material')
                                            ->rows(3),
                                        Textarea::make('specs.fit_model')
                                            ->label('Fit / Model')
                                            ->rows(3),
                                        Textarea::make('specs.length')
                                            ->label('Length')
                                            ->rows(3),
                                        Textarea::make('specs.care_instructions')
                                            ->label('Care instructions')
                                            ->rows(3),
                                    ])
                                    ->visible(fn (Get $get): bool => $get('product_type') === 'fashion'),
                                Grid::make(2)
                                    ->schema([
                                        Textarea::make('specs.ingredients')
                                            ->label('Ingredients')
                                            ->rows(3),
                                        Textarea::make('specs.how_to_use')
                                            ->label('How to use')
                                            ->rows(3),
                                        Textarea::make('specs.notes_warnings')
                                            ->label('Notes / Warnings')
                                            ->rows(3)
                                            ->columnSpanFull(),
                                    ])
                                    ->visible(fn (Get $get): bool => $get('product_type') === 'skincare'),
                                Repeater::make('custom_specs')
                                    ->label('Custom specs')
                                    ->defaultItems(2)
                                    ->reorderable(false)
                                    ->schema([
                                        TextInput::make('key')
                                            ->label('Key')
                                            ->maxLength(80),
                                        Textarea::make('value')
                                            ->label('Value')
                                            ->rows(2),
                                    ])
                                    ->columns(2),
                            ]),
                        Section::make(__('Save'))
                            ->schema([
                                Actions::make([
                                    Action::make('save')
                                        ->label('Save')
                                        ->action(function (): void {
                                            $this->save();
                                        }),
                                ])->fullWidth(),
                            ]),
                    ])->columnSpan([
                        'default' => 1,
                        'xl' => 2,
                    ]),
                ]),
            ]);
    }

    public function save(): void
    {
        $this->saveWithStatus((bool) Arr::get($this->data, 'is_published', false) ? 'active' : 'draft');
    }

    public function activateVariantGroup(string $group): void
    {
        if (! in_array($group, ['warna', 'ukuran', 'lainnya'], true)) {
            return;
        }

        $builder = Arr::get($this->data, 'variant_builder', $this->emptyVariantBuilder());
        $activeGroups = array_values(array_unique([
            ...array_values($builder['active_groups'] ?? []),
            $group,
        ]));

        Arr::set($builder, 'active_groups', $activeGroups);

        if (($builder[$group] ?? []) === []) {
            $builder[$group] = [$this->defaultVariantBuilderRow($group)];
        }

        Arr::set($this->data, 'variant_builder', $builder);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function applyVariantGroupDraft(string $group, array $data): void
    {
        if (! in_array($group, ['warna', 'ukuran', 'lainnya'], true)) {
            return;
        }

        $rows = match ($group) {
            'warna', 'ukuran', 'lainnya' => array_values($data['rows'] ?? []),
            default => [],
        };

        $normalizedRows = collect($rows)
            ->filter(fn (mixed $row): bool => is_array($row))
            ->map(function (array $row) use ($group): array {
                $payload = array_merge(
                    $this->defaultVariantBuilderRow($group),
                    Arr::only($row, ['color_key', 'group_name', 'value', 'size_value', 'existing_url', 'image_url', 'upload', 'images']),
                );

                $existingUrl = $row['existing_url'] ?? ($row['image_url'] ?? null);
                $defaultImageAltText = $row['value'] ?? ($row['size_value'] ?? null);
                $images = $this->normalizeVariantOptionImageRowsForState(
                    rows: $row['images'] ?? [],
                    legacyImageUrl: is_string($existingUrl) ? $existingUrl : null,
                    defaultAltText: $defaultImageAltText,
                );

                $storedUploadUrl = $this->storeVariantOptionUpload($row['upload'] ?? null);

                if ($storedUploadUrl !== null) {
                    $images = [[
                        'existing_url' => $storedUploadUrl,
                        'url' => $storedUploadUrl,
                        'alt_text' => is_string($defaultImageAltText) ? $defaultImageAltText : null,
                        'position' => 0,
                        'upload' => null,
                    ]];
                    $payload['upload'] = null;
                }

                $payload['images'] = $images;
                $payload['existing_url'] = $images[0]['existing_url'] ?? null;
                $payload['image_url'] = $images[0]['url'] ?? ($images[0]['existing_url'] ?? null);

                if ($group === 'ukuran') {
                    $payload['value'] = $row['size_value'] ?? ($row['value'] ?? null);
                }

                return $payload;
            })
            ->filter(function (array $row) use ($group): bool {
                return match ($group) {
                    'warna' => filled($row['value'] ?? null),
                    'ukuran' => filled($row['value'] ?? null),
                    'lainnya' => filled($row['group_name'] ?? null) && filled($row['value'] ?? null),
                    default => false,
                };
            })
            ->values()
            ->all();

        $builder = Arr::get($this->data, 'variant_builder', $this->emptyVariantBuilder());
        $builder[$group] = $normalizedRows;
        $builder['active_groups'] = $normalizedRows === []
            ? array_values(array_filter(
                array_values($builder['active_groups'] ?? []),
                static fn (string $activeGroup): bool => $activeGroup !== $group,
            ))
            : array_values(array_unique([
                ...array_values($builder['active_groups'] ?? []),
                $group,
            ]));

        Arr::set($this->data, 'variant_builder', $builder);
        $this->syncVariantRowsFromBuilder();
    }

    public function syncVariantRowsFromBuilder(): void
    {
        $builder = Arr::get($this->data, 'variant_builder', $this->emptyVariantBuilder());
        $groups = $this->activeVariantGroups();

        if ($groups === []) {
            Arr::set($this->data, 'variant_rows', []);
            $this->rehydrateProductForm();

            return;
        }

        $dimensions = [];

        foreach ($groups as $group) {
            $values = collect((array) ($builder[$group] ?? []))
                ->filter(fn (mixed $row): bool => is_array($row))
                ->map(fn (array $row): ?string => $this->normalizeVariantBuilderValue($group, $row))
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($values === []) {
                Arr::set($this->data, 'variant_rows', []);
                $this->rehydrateProductForm();

                return;
            }

            $dimensions[] = $values;
        }

        $existingRows = collect((array) Arr::get($this->data, 'variant_rows', []))
            ->filter(fn (mixed $row): bool => is_array($row))
            ->mapWithKeys(fn (array $row): array => [
                $this->variantRowKey(
                    $row['option1_value'] ?? null,
                    $row['option2_value'] ?? null,
                    $row['option3_value'] ?? null,
                ) => $row,
            ])
            ->all();

        $combinations = [[]];

        foreach ($dimensions as $dimensionValues) {
            $nextCombinations = [];

            foreach ($combinations as $combination) {
                foreach ($dimensionValues as $value) {
                    $nextCombinations[] = [...$combination, $value];
                }
            }

            $combinations = $nextCombinations;
        }

        $rows = [];

        foreach ($combinations as $combination) {
            $option1Value = $combination[0] ?? null;
            $option2Value = $combination[1] ?? null;
            $option3Value = $combination[2] ?? null;
            $key = $this->variantRowKey($option1Value, $option2Value, $option3Value);

            if (isset($existingRows[$key])) {
                $rows[] = [
                    ...$existingRows[$key],
                    'option1_value' => $option1Value,
                    'option2_value' => $option2Value,
                    'option3_value' => $option3Value,
                ];

                continue;
            }

            $templateRow = $this->closestExistingVariantRowForCombination(
                rows: array_values($existingRows),
                option1Value: $option1Value,
                option2Value: $option2Value,
                option3Value: $option3Value,
            );

            $rows[] = [
                'id' => null,
                'option1_value' => $option1Value,
                'option2_value' => $option2Value,
                'option3_value' => $option3Value,
                'sku' => null,
                'price_amount' => $templateRow['price_amount'] ?? null,
                'cost_price' => $templateRow['cost_price'] ?? null,
                'compare_at_price_amount' => $templateRow['compare_at_price_amount'] ?? null,
                'weight_grams' => $templateRow['weight_grams'] ?? self::DEFAULT_WEIGHT_GRAMS,
                'stock_on_hand' => $templateRow['stock_on_hand'] ?? 0,
            ];
        }

        Arr::set($this->data, 'variant_rows', array_values($rows));
        $this->rehydrateProductForm();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>|null
     */
    protected function closestExistingVariantRowForCombination(
        array $rows,
        ?string $option1Value,
        ?string $option2Value,
        ?string $option3Value,
    ): ?array {
        $targetValues = [$option1Value, $option2Value, $option3Value];
        $bestRow = null;
        $bestScore = 0;

        foreach ($rows as $row) {
            $sourceValues = [
                $row['option1_value'] ?? null,
                $row['option2_value'] ?? null,
                $row['option3_value'] ?? null,
            ];
            $score = 0;

            foreach ($sourceValues as $index => $sourceValue) {
                if (! filled($sourceValue)) {
                    continue;
                }

                if ($this->normalizedVariantOptionValue($sourceValue) !== $this->normalizedVariantOptionValue($targetValues[$index] ?? null)) {
                    $score = -1;
                    break;
                }

                $score++;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRow = $row;
            }
        }

        return $bestRow;
    }

    /**
     * @return array<string, string>
     */
    public function availableVariantGroupOptions(): array
    {
        return collect([
            'warna' => 'Warna',
            'ukuran' => 'Ukuran',
            'lainnya' => 'Lainnya',
        ])
            ->reject(fn (string $label, string $group): bool => in_array($group, $this->activeVariantGroups(), true))
            ->all();
    }

    protected function makeAddVariantGroupAction(): Action
    {
        return Action::make('addVariantGroup')
            ->label(__('Add variant option'))
            ->icon('heroicon-m-plus')
            ->color('gray')
            ->visible(fn (Get $get): bool => (bool) $get('has_variants'))
            ->modalHeading(__('Add variant option'))
            ->modalSubmitActionLabel(__('Confirm'))
            ->fillForm([
                'group' => null,
                'rows' => [],
            ])
            ->form([
                Select::make('group')
                    ->label('Variant type')
                    ->required()
                    ->options(fn (): array => $this->availableVariantGroupOptions())
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        $set('rows', $state ? [$this->defaultVariantBuilderRow($state)] : []);
                    }),
                $this->variantGroupModalRepeater(),
            ])
            ->action(function (array $data): void {
                $this->applyVariantGroupDraft(
                    group: (string) ($data['group'] ?? ''),
                    data: $data,
                );
            });
    }

    protected function makeEditVariantGroupAction(string $group): Action
    {
        return Action::make("editVariantGroup_{$group}")
            ->label(__('Manage :label', ['label' => $this->variantGroupActionLabel($group)]))
            ->color('gray')
            ->visible(fn (Get $get): bool => (bool) $get('has_variants') && in_array($group, (array) $get('variant_builder.active_groups'), true))
            ->modalHeading(__('Manage :label', ['label' => $this->variantGroupActionLabel($group)]))
            ->modalSubmitActionLabel(__('Confirm'))
            ->fillForm(fn (): array => [
                'rows' => $this->variantGroupModalRows($group),
            ])
            ->form([
                $this->variantGroupModalRepeater($group),
            ])
            ->action(function (array $data) use ($group): void {
                $this->applyVariantGroupDraft($group, $data);
            });
    }

    protected function variantGroupModalRepeater(?string $fixedGroup = null): Repeater
    {
        return Repeater::make('rows')
            ->label('Variant values')
            ->default([])
            ->visible(fn (Get $get): bool => filled($fixedGroup ?? $get('group')))
            ->addActionLabel('Tambah Variant Lagi')
            ->reorderableWithButtons()
            ->schema(fn (Get $get): array => $this->variantGroupModalRowSchema($fixedGroup ?? (string) $get('group')))
            ->columns(3);
    }

    /**
     * @return array<int, mixed>
     */
    protected function variantGroupModalRowSchema(string $group): array
    {
        if (! in_array($group, ['warna', 'ukuran', 'lainnya'], true)) {
            return [];
        }

        return [
            Hidden::make('existing_url'),
            Hidden::make('image_url')
                ->dehydrated(false),
            Placeholder::make('image_preview')
                ->label('Primary photo')
                ->visible(fn (Get $get): bool => filled($get('image_url')))
                ->content(function (Get $get): HtmlString {
                    $previewUrl = $this->resolveVariantOptionPreviewUrl((string) $get('image_url'));

                    return new HtmlString(sprintf(
                        '<img src="%s" alt="Variant option image" class="h-24 w-24 rounded-xl border border-gray-200 object-cover dark:border-white/10">',
                        e($previewUrl ?? ''),
                    ));
                }),
            ...match ($group) {
                'warna' => [
                    Select::make('color_key')
                        ->label('Choose color')
                        ->options($this->colorOptions())
                        ->native(false),
                    TextInput::make('value')
                        ->label('Value')
                        ->required()
                        ->maxLength(60),
                ],
                'ukuran' => [
                    Select::make('size_value')
                        ->label('Select option')
                        ->required()
                        ->options($this->sizeOptions())
                        ->native(false),
                ],
                'lainnya' => [
                    TextInput::make('group_name')
                        ->label('Nama varian')
                        ->required()
                        ->maxLength(60),
                    TextInput::make('value')
                        ->label('Pilihan')
                        ->required()
                        ->maxLength(60),
                ],
            },
            FileUpload::make('upload')
                ->label(fn (Get $get): string => filled($get('image_url')) ? __('Replace photo') : __('Add photo'))
                ->image()
                ->live()
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $storedUploadUrl = $this->storeVariantOptionUpload($state);

                    if ($storedUploadUrl === null) {
                        return;
                    }

                    $set('existing_url', $storedUploadUrl);
                    $set('image_url', $storedUploadUrl);
                    $set('upload', null);
                })
                ->storeFiles(false),
            Repeater::make('images')
                ->label('Option photos')
                ->helperText('Upload multiple photos for this option, such as bottle sizes, colour views, packaging, or details.')
                ->default([])
                ->addActionLabel('Add photo')
                ->reorderableWithButtons()
                ->schema([
                    Hidden::make('existing_url'),
                    Hidden::make('url')
                        ->dehydrated(false),
                    Hidden::make('position'),
                    Placeholder::make('preview')
                        ->label('Preview')
                        ->visible(fn (Get $get): bool => filled($get('url')) || filled($get('existing_url')))
                        ->content(function (Get $get): HtmlString {
                            $imageUrl = $get('url') ?: $get('existing_url');
                            $previewUrl = is_string($imageUrl) ? $this->resolveVariantOptionPreviewUrl($imageUrl) : null;

                            return new HtmlString(sprintf(
                                '<img src="%s" alt="Variant option image" class="h-20 w-20 rounded-xl border border-gray-200 object-cover dark:border-white/10">',
                                e($previewUrl ?? ''),
                            ));
                        }),
                    TextInput::make('alt_text')
                        ->label('Alt text')
                        ->maxLength(200),
                    FileUpload::make('upload')
                        ->label(fn (Get $get): string => filled($get('url')) || filled($get('existing_url')) ? __('Replace photo') : __('Add photo'))
                        ->image()
                        ->live()
                        ->afterStateUpdated(function (Set $set, mixed $state): void {
                            $storedUploadUrl = $this->storeVariantOptionUpload($state);

                            if ($storedUploadUrl === null) {
                                return;
                            }

                            $set('existing_url', $storedUploadUrl);
                            $set('url', $storedUploadUrl);
                            $set('upload', null);
                        })
                        ->storeFiles(false),
                ])
                ->columns(3)
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function variantGroupModalRows(string $group): array
    {
        $rows = collect((array) Arr::get($this->data, "variant_builder.{$group}", []))
            ->filter(fn (mixed $row): bool => is_array($row))
            ->map(function (array $row) use ($group): array {
                $normalized = $this->defaultVariantBuilderRow($group);
                $images = $this->normalizeVariantOptionImageRowsForState(
                    rows: $row['images'] ?? [],
                    legacyImageUrl: $row['existing_url'] ?? ($row['image_url'] ?? null),
                    defaultAltText: $row['value'] ?? null,
                );

                $normalized['images'] = $images;
                $normalized['existing_url'] = $images[0]['existing_url'] ?? null;
                $normalized['image_url'] = $images[0]['url'] ?? ($images[0]['existing_url'] ?? null);
                $normalized['upload'] = $row['upload'] ?? null;

                if ($group === 'warna') {
                    $normalized['color_key'] = $row['color_key'] ?? null;
                    $normalized['value'] = $row['value'] ?? null;
                }

                if ($group === 'ukuran') {
                    $normalized['value'] = $row['value'] ?? null;
                    $normalized['size_value'] = $row['value'] ?? null;
                }

                if ($group === 'lainnya') {
                    $normalized['group_name'] = $row['group_name'] ?? null;
                    $normalized['value'] = $row['value'] ?? null;
                }

                return $normalized;
            })
            ->values()
            ->all();

        return $rows === [] ? [$this->defaultVariantBuilderRow($group)] : $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeVariantOptionImageRowsForState(mixed $rows, mixed $legacyImageUrl = null, mixed $defaultAltText = null): array
    {
        $normalized = [];

        foreach ((array) $rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $storedUploadUrl = $this->storeVariantOptionUpload($row['upload'] ?? null);
            $url = $storedUploadUrl ?? ($row['existing_url'] ?? ($row['url'] ?? null));

            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            $normalized[] = [
                'existing_url' => $url,
                'url' => $url,
                'alt_text' => $row['alt_text'] ?? (is_string($defaultAltText) ? $defaultAltText : null),
                'position' => is_numeric($row['position'] ?? null) ? max(0, (int) $row['position']) : $index,
                'upload' => null,
            ];
        }

        if ($normalized === [] && is_string($legacyImageUrl) && trim($legacyImageUrl) !== '') {
            $normalized[] = [
                'existing_url' => $legacyImageUrl,
                'url' => $legacyImageUrl,
                'alt_text' => is_string($defaultAltText) ? $defaultAltText : null,
                'position' => 0,
                'upload' => null,
            ];
        }

        usort(
            $normalized,
            static fn (array $left, array $right): int => ((int) ($left['position'] ?? 0)) <=> ((int) ($right['position'] ?? 0)),
        );

        $uniqueRows = [];
        $seenUrls = [];

        foreach ($normalized as $row) {
            if (isset($seenUrls[$row['url']])) {
                continue;
            }

            $seenUrls[$row['url']] = true;
            $row['position'] = count($uniqueRows);
            $uniqueRows[] = $row;
        }

        return $uniqueRows;
    }

    protected function variantGroupActionLabel(string $group): string
    {
        return match ($group) {
            'warna' => 'Warna',
            'ukuran' => 'Ukuran',
            'lainnya' => 'Lainnya',
            default => 'Variant',
        };
    }

    protected function variantCombinationRowExists(Get $get): bool
    {
        return filled($get('option1_value'))
            || filled($get('option2_value'))
            || filled($get('option3_value'));
    }

    /**
     * @return array<int, array{group: string, label: string, items: array<int, array{label: string, image_url: ?string, image_count: int}>}>
     */
    public function variantOptionGroups(): array
    {
        $builder = Arr::get($this->data, 'variant_builder', $this->emptyVariantBuilder());

        return collect($this->activeVariantGroups())
            ->map(function (string $group) use ($builder): ?array {
                $items = collect((array) ($builder[$group] ?? []))
                    ->filter(fn (mixed $row): bool => is_array($row))
                    ->map(function (array $row) use ($group): ?array {
                        $label = $this->normalizeVariantBuilderValue($group, $row);

                        if ($label === null) {
                            return null;
                        }

                        $imageUrl = $this->variantOptionImagePreviewUrl($row);

                        if ($imageUrl === null) {
                            return null;
                        }

                        return [
                            'label' => $label,
                            'image_url' => $imageUrl,
                            'image_count' => max(1, count((array) ($row['images'] ?? []))),
                        ];
                    })
                    ->filter()
                    ->values()
                    ->all();

                if ($items === []) {
                    return null;
                }

                return [
                    'group' => $group,
                    'label' => $this->variantGroupActionLabel($group),
                    'items' => $items,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function variantOptionImagePreviewUrl(array $row): ?string
    {
        $images = $this->normalizeVariantOptionImageRowsForState(
            rows: $row['images'] ?? [],
            legacyImageUrl: $row['existing_url'] ?? ($row['image_url'] ?? null),
            defaultAltText: $row['value'] ?? null,
        );

        $imageUrl = $images[0]['url'] ?? ($images[0]['existing_url'] ?? null);

        if (filled($imageUrl)) {
            return $this->resolveVariantOptionPreviewUrl((string) $imageUrl);
        }

        $upload = $this->firstUploadedFile($row['upload'] ?? null);

        if ($upload === null || ! method_exists($upload, 'temporaryUrl')) {
            return null;
        }

        try {
            return $upload->temporaryUrl();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function resolveVariantOptionPreviewUrl(string $imageUrl): ?string
    {
        return app(MediaStorageService::class)->resolveUrl($imageUrl) ?? $imageUrl;
    }

    protected function storeVariantOptionUpload(mixed $upload): ?string
    {
        $storedPath = $this->firstStoredVariantOptionUploadPath($upload);

        if ($storedPath !== null) {
            return $storedPath;
        }

        $file = $this->firstUploadedFile($upload);

        if (! $file instanceof UploadedFile) {
            return null;
        }

        return $this->storeVariantOptionUploadedFile($file);
    }

    protected function storeVariantOptionUploadedFile(UploadedFile $file): ?string
    {
        $store = $this->currentStoreOrFail();
        $product = $this->editingProduct();

        if (! $product instanceof Product) {
            return app(MediaStorageService::class)->storePendingProductImage($store, $file);
        }

        return app(MediaStorageService::class)->storeProductImage($store, $product, $file);
    }

    protected function firstStoredVariantOptionUploadPath(mixed $upload): ?string
    {
        if (is_string($upload) && app(MediaStorageService::class)->isManagedPath($upload)) {
            return $upload;
        }

        if (! is_array($upload)) {
            return null;
        }

        foreach ($upload as $candidate) {
            $storedPath = $this->firstStoredVariantOptionUploadPath($candidate);

            if ($storedPath !== null) {
                return $storedPath;
            }
        }

        return null;
    }

    /**
     * @return array<int, array{id: int, label: string, sku: ?string, image_count: int, preview_url: ?string, fallback_preview_url: ?string, fallback_label: ?string, rows: array<int, array<string, mixed>>}>
     */
    public function variantImageAssignments(): array
    {
        $product = $this->editingProduct();

        if (! $product instanceof Product) {
            return [];
        }

        $product->loadMissing('images', 'variants.images');

        return $product->variants
            ->sortBy('id')
            ->values()
            ->map(function ($variant) use ($product): array {
                $rows = $variant->images
                    ->sortBy('position')
                    ->values()
                    ->map(static fn ($image): array => [
                        'existing_url' => $image->stored_url,
                        'preview_url' => $image->url,
                        'alt_text' => $image->alt_text,
                        'position' => $image->position,
                    ])
                    ->all();

                if ($rows === []) {
                    $rows = [[
                        'existing_url' => null,
                        'preview_url' => null,
                        'alt_text' => '',
                        'position' => 0,
                    ]];
                }

                $label = trim(implode(' / ', array_filter([
                    $variant->option1_value,
                    $variant->option2_value,
                    $variant->option3_value,
                ])));

                $explicitPreviewUrl = $variant->images->first()?->url;
                $optionPreviewUrl = $product->variantBuilderImagesForValues(
                    option1Value: $variant->option1_value,
                    option2Value: $variant->option2_value,
                    option3Value: $variant->option3_value,
                )->first()?->url;
                $productPreviewUrl = $product->images->first()?->url;
                $fallbackPreviewUrl = $optionPreviewUrl ?? $productPreviewUrl;
                $fallbackLabel = match (true) {
                    $explicitPreviewUrl !== null => null,
                    $optionPreviewUrl !== null => 'Menggunakan gambar opsi varian',
                    $productPreviewUrl !== null => 'Menggunakan gambar produk',
                    default => null,
                };

                return [
                    'id' => $variant->id,
                    'label' => $label !== '' ? $label : 'Default',
                    'sku' => $variant->sku,
                    'image_count' => $variant->images->count(),
                    'preview_url' => $explicitPreviewUrl,
                    'fallback_preview_url' => $explicitPreviewUrl === null ? $fallbackPreviewUrl : null,
                    'fallback_label' => $fallbackLabel,
                    'rows' => $rows,
                ];
            })
            ->all();
    }

    protected function fillFormFromProduct(?Product $product = null): void
    {
        $this->form->fill($this->formDataForProduct($product));
    }

    protected function rehydrateProductForm(): void
    {
        $this->form->fill($this->data, shouldCallHydrationHooks: false);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultFormData(): array
    {
        return [
            'title' => '',
            'kode_barang' => '',
            'description_html' => null,
            'price_amount' => null,
            'cost_price' => null,
            'compare_at_price_amount' => null,
            'track_inventory' => true,
            'simple_stock' => 0,
            'simple_sku' => '',
            'weight_grams' => self::DEFAULT_WEIGHT_GRAMS,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'variant_builder' => $this->emptyVariantBuilder(),
            'variant_rows' => [],
            'product_images' => [
                [
                    'existing_url' => null,
                    'preview_url' => null,
                    'upload' => null,
                    'alt_text' => '',
                    'position' => 0,
                ],
            ],
            'specs' => [],
            'custom_specs' => [
                ['key' => '', 'value' => ''],
                ['key' => '', 'value' => ''],
            ],
            'is_published' => true,
            'set_as_homepage_main_product' => false,
        ];
    }

    protected function saveWithStatus(string $status): void
    {
        $store = $this->currentStoreOrFail();
        $editingProduct = $this->editingProduct();

        Arr::set($this->data, 'status', $status);

        $state = $this->formStateForSave();
        $state = $this->normalizeVariantStateForSave($state);
        $request = $this->makeStoreRequest($state);
        $controller = app(ProductController::class);
        $saveMethod = new \ReflectionMethod($controller, 'saveProduct');
        $saveMethod->setAccessible(true);

        $product = $saveMethod->invoke($controller, $request, $store, $editingProduct);

        session()->flash('status', $editingProduct instanceof Product ? __('Product updated') : __('Product saved'));

        $this->redirect("/admin/products/{$product->id}/edit", navigate: true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function formStateForSave(): array
    {
        $formState = $this->form->getState();
        $state = array_replace_recursive($this->data, $formState);

        foreach (['product_images', 'variant_rows', 'custom_specs'] as $repeaterKey) {
            if (array_key_exists($repeaterKey, $formState)) {
                $state[$repeaterKey] = $formState[$repeaterKey];
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function normalizeVariantStateForSave(array $state): array
    {
        if (! (bool) ($state['has_variants'] ?? false)) {
            return $state;
        }

        $variantRows = array_values(array_filter(
            (array) ($state['variant_rows'] ?? []),
            static fn (mixed $row): bool => is_array($row),
        ));

        if ($variantRows !== []) {
            $state['variant_rows'] = $variantRows;

            return $state;
        }

        $state['has_variants'] = false;
        $state['variant_builder'] = $this->emptyVariantBuilder();
        $state['variant_rows'] = [];

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function makeStoreRequest(array $state): Request
    {
        $payload = [
            'title' => $state['title'] ?? null,
            'kode_barang' => $state['kode_barang'] ?? null,
            'description_html' => $state['description_html'] ?? null,
            'price_amount' => $state['price_amount'] ?? null,
            'cost_price' => $state['cost_price'] ?? null,
            'compare_at_price_amount' => $state['compare_at_price_amount'] ?? null,
            'weight_grams' => $state['weight_grams'] ?? null,
            'length_mm' => $state['length_mm'] ?? null,
            'width_mm' => $state['width_mm'] ?? null,
            'height_mm' => $state['height_mm'] ?? null,
            'status' => ((bool) ($state['is_published'] ?? false)) ? 'active' : 'draft',
            'product_type' => $state['product_type'] ?? 'general',
            'has_variants' => (bool) ($state['has_variants'] ?? false),
            'track_inventory' => (bool) ($state['track_inventory'] ?? true),
            'simple_stock' => $state['simple_stock'] ?? 0,
            'simple_sku' => $state['simple_sku'] ?? null,
            'variant_builder' => [
                'active_groups' => array_values($state['variant_builder']['active_groups'] ?? []),
                'warna' => [],
                'ukuran' => [],
                'lainnya' => [],
            ],
            'variant_rows' => array_values($state['variant_rows'] ?? []),
            'specs' => $state['specs'] ?? [],
            'custom_specs' => array_values($state['custom_specs'] ?? []),
            'set_as_homepage_main_product' => (bool) ($state['set_as_homepage_main_product'] ?? false),
            'product_images' => [],
        ];

        $files = [];

        foreach (array_values($state['product_images'] ?? []) as $index => $row) {
            $payload['product_images'][$index] = [
                'existing_url' => $row['existing_url'] ?? null,
                'url' => null,
                'alt_text' => $row['alt_text'] ?? null,
                'position' => $row['position'] ?? $index,
            ];

            $upload = $this->firstUploadedFile($row['upload'] ?? null);

            if ($upload instanceof UploadedFile) {
                $files['product_images'][$index]['upload'] = $upload;
            }
        }

        foreach (['warna', 'ukuran', 'lainnya'] as $group) {
            foreach (array_values($state['variant_builder'][$group] ?? []) as $index => $row) {
                $payload['variant_builder'][$group][$index] = [
                    'color_key' => $row['color_key'] ?? null,
                    'group_name' => $row['group_name'] ?? null,
                    'value' => $row['value'] ?? null,
                    'existing_url' => $row['existing_url'] ?? ($row['image_url'] ?? null),
                    'images' => [],
                ];

                $upload = $this->firstUploadedFile($row['upload'] ?? null);

                if ($upload instanceof UploadedFile) {
                    $files['variant_builder'][$group][$index]['upload'] = $upload;
                }

                foreach (array_values((array) ($row['images'] ?? [])) as $imageIndex => $imageRow) {
                    if (! is_array($imageRow)) {
                        continue;
                    }

                    $payload['variant_builder'][$group][$index]['images'][$imageIndex] = [
                        'existing_url' => $imageRow['existing_url'] ?? ($imageRow['url'] ?? null),
                        'url' => $imageRow['url'] ?? ($imageRow['existing_url'] ?? null),
                        'alt_text' => $imageRow['alt_text'] ?? null,
                        'position' => $imageRow['position'] ?? $imageIndex,
                    ];

                    $imageUpload = $this->firstUploadedFile($imageRow['upload'] ?? null);

                    if ($imageUpload instanceof UploadedFile) {
                        $files['variant_builder'][$group][$index]['images'][$imageIndex]['upload'] = $imageUpload;
                    }
                }
            }
        }

        $editingProduct = $this->editingProduct();

        $request = Request::create(
            $editingProduct instanceof Product
                ? "/admin/products/{$editingProduct->id}"
                : '/admin/products',
            $editingProduct instanceof Product ? 'PUT' : 'POST',
            $payload,
            [],
            $files,
        );
        $request->setUserResolver(fn () => auth()->user());
        $request->setLaravelSession(app('session.store'));

        return $request;
    }

    protected function firstUploadedFile(mixed $upload): ?UploadedFile
    {
        if (TemporaryUploadedFile::canUnserialize($upload)) {
            $upload = TemporaryUploadedFile::unserializeFromLivewireRequest($upload);
        }

        if ($upload instanceof UploadedFile) {
            return $upload;
        }

        if (! is_array($upload)) {
            return null;
        }

        foreach ($upload as $candidate) {
            $file = $this->firstUploadedFile($candidate);

            if ($file instanceof UploadedFile) {
                return $file;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function formDataForProduct(?Product $product): array
    {
        if (! $product instanceof Product) {
            return $this->defaultFormData();
        }

        $product->loadMissing([
            'images',
            'variants.images',
            'specs',
            'store',
            'defaultVariant',
        ]);

        $specValues = $product->specs->pluck('value', 'key')->all();
        $supportedSpecKeys = $this->supportedSpecKeys();

        $productImages = $product->images
            ->sortBy('position')
            ->unique(static fn ($image): ?string => $image->stored_url)
            ->values()
            ->map(static fn ($image): array => [
                'existing_url' => $image->stored_url,
                'preview_url' => $image->url,
                'upload' => null,
                'alt_text' => $image->alt_text ?? '',
                'position' => $image->position,
            ])
            ->all();

        if ($productImages === []) {
            $productImages = $this->defaultFormData()['product_images'];
        }

        $variantBuilder = $this->normalizeVariantBuilderForForm($product);

        $variantRows = $product->variants
            ->sortBy('id')
            ->values()
            ->map(static fn ($variant): array => [
                'id' => $variant->id,
                'option1_value' => $variant->option1_value,
                'option2_value' => $variant->option2_value,
                'option3_value' => $variant->option3_value,
                'sku' => $variant->sku,
                'price_amount' => $variant->price_amount,
                'cost_price' => $variant->cost_price,
                'compare_at_price_amount' => $variant->compare_at_price_amount,
                'weight_grams' => $variant->weight_grams ?? self::DEFAULT_WEIGHT_GRAMS,
                'stock_on_hand' => $variant->stock_on_hand,
            ])
            ->all();

        return [
            'title' => $product->title,
            'kode_barang' => $product->kode_barang ?? '',
            'description_html' => $product->description_html,
            'price_amount' => $product->price_amount,
            'cost_price' => $product->cost_price,
            'compare_at_price_amount' => $product->compare_at_price_amount,
            'track_inventory' => (bool) $product->track_inventory,
            'simple_stock' => $product->defaultVariant?->stock_on_hand ?? 0,
            'simple_sku' => $product->defaultVariant?->sku ?? '',
            'weight_grams' => $product->weight_grams ?? self::DEFAULT_WEIGHT_GRAMS,
            'length_mm' => $product->length_mm,
            'width_mm' => $product->width_mm,
            'height_mm' => $product->height_mm,
            'product_type' => $product->product_type,
            'has_variants' => (bool) $product->has_variants,
            'variant_builder' => $variantBuilder,
            'variant_rows' => $variantRows,
            'product_images' => $productImages,
            'specs' => array_intersect_key($specValues, array_flip($supportedSpecKeys)),
            'custom_specs' => $product->specs
                ->filter(fn ($spec): bool => ! in_array($spec->key, $supportedSpecKeys, true))
                ->values()
                ->map(static fn ($spec): array => [
                    'key' => $spec->key,
                    'value' => $spec->value,
                ])
                ->whenEmpty(fn ($collection) => $collection->push(
                    ['key' => '', 'value' => ''],
                    ['key' => '', 'value' => ''],
                ))
                ->all(),
            'is_published' => $product->status === 'active',
            'set_as_homepage_main_product' => $this->store?->hero_product_id === $product->id,
        ];
    }

    /**
     * @return list<string>
     */
    protected function supportedSpecKeys(): array
    {
        return [
            'material',
            'fit_model',
            'length',
            'care_instructions',
            'ingredients',
            'how_to_use',
            'notes_warnings',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptyVariantBuilder(): array
    {
        return [
            'active_groups' => [],
            'warna' => [],
            'ukuran' => [],
            'lainnya' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultVariantBuilderRow(string $group): array
    {
        return match ($group) {
            'warna' => ['color_key' => null, 'value' => null, 'existing_url' => null, 'image_url' => null, 'upload' => null, 'images' => []],
            'ukuran' => ['value' => null, 'size_value' => null, 'existing_url' => null, 'image_url' => null, 'upload' => null, 'images' => []],
            'lainnya' => ['group_name' => null, 'value' => null, 'existing_url' => null, 'image_url' => null, 'upload' => null, 'images' => []],
            default => [],
        };
    }

    /**
     * @return array<int, string>
     */
    protected function colorOptions(): array
    {
        return [
            'black' => 'Black',
            'white' => 'White',
            'red' => 'Red',
            'blue' => 'Blue',
            'green' => 'Green',
            'yellow' => 'Yellow',
            'pink' => 'Pink',
            'brown' => 'Brown',
            'gray' => 'Gray',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function sizeOptions(): array
    {
        return [
            'XXXS' => 'XXXS',
            'XXS' => 'XXS',
            'XS' => 'XS',
            'S' => 'S',
            'M' => 'M',
            'L' => 'L',
            'XL' => 'XL',
            'XXL' => 'XXL',
            'XXXL' => 'XXXL',
            '2' => '2',
            '4' => '4',
            '6' => '6',
            '8' => '8',
            '10' => '10',
            '12' => '12',
            '14' => '14',
            '16' => '16',
            '18' => '18',
            '20' => '20',
            '22' => '22',
            '24' => '24',
            '26' => '26',
            '28' => '28',
            '30' => '30',
            '32' => '32',
            '34' => '34',
            '36' => '36',
            '38' => '38',
            '40' => '40',
            '42' => '42',
            '44' => '44',
            '46' => '46',
        ];
    }

    /**
     * @return list<string>
     */
    protected function activeVariantGroups(): array
    {
        return array_values(array_filter(
            (array) Arr::get($this->data, 'variant_builder.active_groups', []),
            static fn (mixed $group): bool => in_array($group, ['warna', 'ukuran', 'lainnya'], true),
        ));
    }

    protected function normalizeVariantBuilderForForm(Product $product): array
    {
        $builder = $product->variant_builder_json;

        if (! is_array($builder) || ($builder['active_groups'] ?? []) === []) {
            $builder = $this->legacyVariantBuilderForProduct($product);
        }

        $builder = array_replace_recursive($this->emptyVariantBuilder(), $builder ?? []);

        foreach (['warna', 'ukuran', 'lainnya'] as $group) {
            $builder[$group] = collect((array) ($builder[$group] ?? []))
                ->filter(fn (mixed $row): bool => is_array($row))
                ->map(function (array $row) use ($group): array {
                    $normalized = $this->defaultVariantBuilderRow($group);
                    $normalized['value'] = $row['value'] ?? null;
                    $images = $this->normalizeVariantOptionImageRowsForState(
                        rows: $row['images'] ?? [],
                        legacyImageUrl: $row['image_url'] ?? null,
                        defaultAltText: $row['value'] ?? null,
                    );

                    $normalized['images'] = $images;
                    $normalized['existing_url'] = $images[0]['existing_url'] ?? null;
                    $normalized['image_url'] = $images[0]['url'] ?? ($images[0]['existing_url'] ?? null);
                    $normalized['upload'] = null;

                    if ($group === 'warna') {
                        $normalized['color_key'] = $row['color_key'] ?? null;
                    }

                    if ($group === 'lainnya') {
                        $normalized['group_name'] = $row['group_name'] ?? null;
                    }

                    return $normalized;
                })
                ->values()
                ->all();
        }

        $builder['active_groups'] = array_values(array_unique(array_filter(
            (array) ($builder['active_groups'] ?? []),
            static fn (mixed $group): bool => in_array($group, ['warna', 'ukuran', 'lainnya'], true),
        )));

        return $builder;
    }

    /**
     * @return array<string, mixed>
     */
    protected function legacyVariantBuilderForProduct(Product $product): array
    {
        $builder = $this->emptyVariantBuilder();

        $mappings = [
            ['label' => $product->option1_name, 'group' => $this->inferVariantGroupFromLabel($product->option1_name, 1), 'values' => $product->variants->pluck('option1_value')->filter()->unique()->values()->all()],
            ['label' => $product->option2_name, 'group' => $this->inferVariantGroupFromLabel($product->option2_name, 2), 'values' => $product->variants->pluck('option2_value')->filter()->unique()->values()->all()],
            ['label' => 'Lainnya', 'group' => 'lainnya', 'values' => $product->variants->pluck('option3_value')->filter()->unique()->values()->all()],
        ];

        foreach ($mappings as $mapping) {
            if ($mapping['values'] === []) {
                continue;
            }

            $group = $mapping['group'];
            $builder['active_groups'][] = $group;

            foreach ($mapping['values'] as $value) {
                $builder[$group][] = $group === 'lainnya'
                    ? ['group_name' => $mapping['label'], 'value' => $value, 'existing_url' => null, 'image_url' => null, 'upload' => null]
                    : ['value' => $value, 'existing_url' => null, 'image_url' => null, 'upload' => null];
            }
        }

        $builder['active_groups'] = array_values(array_unique($builder['active_groups']));

        return $builder;
    }

    protected function inferVariantGroupFromLabel(?string $label, int $position): string
    {
        $normalized = str($label ?? '')->lower()->replace(['/', '-', '_'], ' ')->squish()->value();

        if (str_contains($normalized, 'color') || str_contains($normalized, 'warna')) {
            return 'warna';
        }

        if (str_contains($normalized, 'size') || str_contains($normalized, 'ukuran') || str_contains($normalized, 'volume')) {
            return 'ukuran';
        }

        return $position === 1 ? 'warna' : ($position === 2 ? 'ukuran' : 'lainnya');
    }

    protected function normalizeVariantBuilderValue(string $group, array $row): ?string
    {
        if ($group === 'warna' && filled($row['value'] ?? null)) {
            return trim((string) $row['value']);
        }

        if ($group === 'ukuran' && filled($row['value'] ?? null)) {
            return trim((string) $row['value']);
        }

        if ($group === 'lainnya' && filled($row['value'] ?? null)) {
            return trim((string) $row['value']);
        }

        return null;
    }

    protected function variantRowKey(?string $option1Value, ?string $option2Value, ?string $option3Value = null): string
    {
        return implode('||', [
            $this->normalizedVariantOptionValue($option1Value),
            $this->normalizedVariantOptionValue($option2Value),
            $this->normalizedVariantOptionValue($option3Value),
        ]);
    }

    protected function normalizedVariantOptionValue(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    protected function editingProduct(): ?Product
    {
        if ($this->productId === null) {
            return null;
        }

        $store = $this->currentStoreOrFail();

        return Product::query()
            ->where('store_id', $store->id)
            ->findOrFail($this->productId);
    }

    protected function currentStoreOrFail(): Store
    {
        $mountedStore = $this->store;
        $store = $this->resolveAdminStore();

        abort_unless(
            $mountedStore instanceof Store
            && $store instanceof Store
            && $store->id === $mountedStore->id,
            404,
        );

        $this->store = $store;

        return $store;
    }
}
