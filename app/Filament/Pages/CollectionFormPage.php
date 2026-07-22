<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Services\CollectionSaveService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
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
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

abstract class CollectionFormPage extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithAdminStore;
    use InteractsWithForms;

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?StoreCollection $collectionRecord = null;

    #[Locked]
    public ?int $collectionId = null;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToCollections')
                ->label('Back to collections')
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(url('/admin/collections')),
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
                            ->description(__('Set the collection name and supporting description customers will see in storefront collection areas.'))
                            ->schema([
                                TextInput::make('name')
                                    ->label('Collection name')
                                    ->required()
                                    ->maxLength(120)
                                    ->autofocus(),
                                RichEditor::make('description')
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
                        Section::make(__('Collection image'))
                            ->description(__('Use an image that represents the manual collection across storefront sections and collection pages.'))
                            ->schema([
                                Placeholder::make('current_image')
                                    ->label('Current image')
                                    ->visible(fn (Get $get): bool => filled($get('image_preview_url')))
                                    ->content(function (Get $get): HtmlString {
                                        $previewUrl = (string) ($get('image_preview_url') ?? '');

                                        return new HtmlString(
                                            sprintf(
                                                '<img src="%s" alt="Current collection image" class="h-24 w-24 rounded-xl border border-gray-200 object-cover dark:border-white/10">',
                                                e($previewUrl),
                                            ),
                                        );
                                    }),
                                FileUpload::make('image_file')
                                    ->label('Image')
                                    ->image()
                                    ->storeFiles(false)
                                    ->helperText('Used in homepage collection sections and storefront collection displays.'),
                            ]),
                        Section::make(__('Products'))
                            ->description(__('Choose products for this manual collection, then reorder them in the sequence you want to keep.'))
                            ->schema([
                                Repeater::make('selected_products')
                                    ->label('Selected products')
                                    ->default([])
                                    ->addActionLabel('Add product')
                                    ->reorderableWithButtons()
                                    ->collapsible()
                                    ->schema([
                                        Select::make('product_id')
                                            ->label('Product')
                                            ->options(fn (): array => $this->availableProductOptions())
                                            ->searchable()
                                            ->preload()
                                            ->native(false)
                                            ->required()
                                            ->live(),
                                        Placeholder::make('product_details')
                                            ->hiddenLabel()
                                            ->content(fn (Get $get): HtmlString => $this->selectedProductDetails((int) ($get('product_id') ?? 0))),
                                    ])
                                    ->columns(1),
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
                                    ->helperText('Turn on to make this collection active on the storefront.')
                                    ->default(false),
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
        $store = $this->currentStoreOrFail();
        $editingCollection = $this->editingCollection();
        $data = $this->form->getState();
        $wasEditing = $this->isEditing();

        try {
            $collection = app(CollectionSaveService::class)->save(
                store: $store,
                data: [
                    'name' => $data['name'] ?? null,
                    'description' => $data['description'] ?? null,
                    'image_file' => $data['image_file'] ?? null,
                    'status' => (bool) ($data['is_published'] ?? false) ? 'active' : 'draft',
                    'selected_product_ids' => collect($data['selected_products'] ?? [])
                        ->map(static fn (array $row): int => (int) ($row['product_id'] ?? 0))
                        ->all(),
                ],
                collection: $editingCollection,
            );
        } catch (ValidationException $exception) {
            $messages = $exception->errors();

            if (isset($messages['selected_product_ids'])) {
                $messages['selected_products'] = $messages['selected_product_ids'];
                unset($messages['selected_product_ids']);
            }

            throw ValidationException::withMessages($messages);
        }

        $this->collectionRecord = $collection;
        $this->collectionId = $collection->id;

        session()->flash('status', $wasEditing ? __('Collection updated') : __('Collection saved'));

        $this->redirect("/admin/collections/{$collection->id}/edit", navigate: true);
    }

    protected function fillFormFromCollection(?StoreCollection $collection = null): void
    {
        $this->collectionRecord = $collection;
        $this->collectionId = $collection?->id;

        $this->form->fill([
            'name' => $collection?->name,
            'description' => $collection?->description,
            'image_preview_url' => $collection?->image_url,
            'image_file' => null,
            'is_published' => $collection?->status === 'active',
            'selected_products' => $collection?->items
                ->sortBy('position')
                ->map(static fn ($item): array => [
                    'product_id' => (int) $item->product_id,
                ])
                ->values()
                ->all() ?? [],
        ]);
    }

    protected function isEditing(): bool
    {
        return $this->collectionId !== null;
    }

    /**
     * @return array<int, string>
     */
    protected function availableProductOptions(): array
    {
        return $this->availableProducts()
            ->mapWithKeys(static function (Product $product): array {
                return [
                    $product->id => sprintf('%s (%s)', $product->title, __(ucfirst($product->status))),
                ];
            })
            ->all();
    }

    /**
     * @return Collection<int, Product>
     */
    protected function availableProducts()
    {
        $selectedIds = collect(Arr::get($this->data, 'selected_products', []))
            ->map(static fn (array $row): int => (int) ($row['product_id'] ?? 0))
            ->filter(static fn (int $productId): bool => $productId > 0)
            ->values()
            ->all();

        return Product::query()
            ->where('store_id', $this->storeOrFail()->id)
            ->where(function ($query) use ($selectedIds): void {
                $query->whereIn('status', ['draft', 'active']);

                if ($selectedIds !== []) {
                    $query->orWhereIn('id', $selectedIds);
                }
            })
            ->with(['images:id,product_id,url,position'])
            ->orderBy('title')
            ->get();
    }

    protected function selectedProductDetails(int $productId): HtmlString
    {
        if ($productId <= 0) {
            return new HtmlString('<span class="text-sm text-gray-500 dark:text-gray-400">Choose a product for this row.</span>');
        }

        $product = $this->availableProducts()->firstWhere('id', $productId);

        if (! $product instanceof Product) {
            return new HtmlString('<span class="text-sm text-gray-500 dark:text-gray-400">Selected product is unavailable for this store.</span>');
        }

        $imageUrl = $product->images->sortBy('position')->first()?->url;
        $imageHtml = $imageUrl !== null
            ? sprintf(
                '<img src="%s" alt="%s" class="h-12 w-12 rounded-xl border border-gray-200 object-cover dark:border-white/10">',
                e($imageUrl),
                e($product->title),
            )
            : '<span class="inline-flex h-12 w-12 rounded-xl border border-dashed border-gray-300 bg-gray-100 dark:border-white/10 dark:bg-white/5"></span>';

        return new HtmlString(sprintf(
            '<div class="flex items-center gap-3">%s<div><div class="text-sm font-medium text-gray-950 dark:text-white">%s</div><div class="text-xs text-gray-500 dark:text-gray-400">%s</div></div></div>',
            $imageHtml,
            e($product->title),
            e(__(ucfirst($product->status))),
        ));
    }

    protected function storeOrFail(): Store
    {
        return $this->currentStoreOrFail();
    }

    protected function editingCollection(): ?StoreCollection
    {
        if ($this->collectionId === null) {
            return null;
        }

        $store = $this->currentStoreOrFail();

        return StoreCollection::query()
            ->where('store_id', $store->id)
            ->findOrFail($this->collectionId);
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
