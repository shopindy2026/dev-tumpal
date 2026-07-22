<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\MediaStorageService;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class Media extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?string $navigationLabel = 'Media';

    protected static string|\UnitEnum|null $navigationGroup = 'Storefront';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'media';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_THEME;

    protected string $view = 'filament.pages.media';

    #[Locked]
    public ?Store $store = null;

    /**
     * @var list<array{path: string, name: string, url: string, size_bytes: int, last_modified: int}>
     */
    #[Locked]
    public array $mediaItems = [];

    public function mount(MediaStorageService $mediaStorageService): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->mediaItems = $mediaStorageService->listThemeImages($this->store);
    }

    public function getTitle(): string
    {
        return __('merchant.pages.media.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.media.subheading');
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator => $this->mediaTableRecords(
                search: $search,
                sortColumn: $sortColumn,
                sortDirection: $sortDirection,
                page: $page,
                recordsPerPage: $recordsPerPage,
            ))
            ->searchable()
            ->searchPlaceholder(__('Search media'))
            ->defaultSort('last_modified', 'desc')
            ->columns([
                ImageColumn::make('url')
                    ->label('')
                    ->imageSize(56)
                    ->square()
                    ->grow(false),
                TextColumn::make('name')
                    ->label(__('File'))
                    ->description(fn (array $record): string => $record['path'])
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('size_bytes')
                    ->label(__('Size'))
                    ->state(fn (array $record): string => Number::fileSize((int) $record['size_bytes']))
                    ->sortable(),
                TextColumn::make('last_modified')
                    ->label(__('Uploaded'))
                    ->state(fn (array $record): string => Carbon::createFromTimestamp((int) $record['last_modified'])->diffForHumans())
                    ->tooltip(fn (array $record): string => Carbon::createFromTimestamp((int) $record['last_modified'])->toDayDateTimeString())
                    ->sortable(),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('open')
                        ->label(__('Open image'))
                        ->icon('heroicon-m-arrow-top-right-on-square')
                        ->url(fn (array $record): string => $record['url'])
                        ->openUrlInNewTab(),
                    Action::make('delete')
                        ->label(__('Delete'))
                        ->icon('heroicon-m-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading(__('Delete this image?'))
                        ->action(function (array $record): void {
                            $this->deleteMedia((string) $record['path']);
                        }),
                ])
                    ->label(__('Actions'))
                    ->iconButton()
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip(__('Actions')),
            ])
            ->emptyStateHeading(__('No media yet'))
            ->emptyStateDescription(__('Upload your first storefront image to reuse it in the theme editor.'))
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    public function deleteMedia(string $path): void
    {
        $store = $this->currentStoreOrFail();

        $mediaStorageService = app(MediaStorageService::class);

        abort_unless($mediaStorageService->isStoreThemeImagePath($store, $path), 404);

        if ($mediaStorageService->themeImageIsReferenced($store, $path)) {
            Notification::make()
                ->danger()
                ->title(__('This image is still used by the current theme. Remove it from the theme editor before deleting.'))
                ->send();

            return;
        }

        if (! $mediaStorageService->deleteThemeImage($store, $path)) {
            Notification::make()
                ->danger()
                ->title(__('Image delete failed. Please try again.'))
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title(__('Image deleted.'))
            ->send();

        $this->mediaItems = $mediaStorageService->listThemeImages($store);
        $this->resetTable();
    }

    private function mediaTableRecords(?string $search, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator
    {
        $store = $this->currentStoreOrFail();
        $this->mediaItems = app(MediaStorageService::class)->listThemeImages($store);

        $records = collect($this->mediaItems)
            ->mapWithKeys(fn (array $mediaItem): array => [md5($mediaItem['path']) => $mediaItem])
            ->when(
                filled($search),
                fn (Collection $items): Collection => $items->filter(fn (array $mediaItem): bool => $this->mediaItemMatchesSearch($mediaItem, (string) $search)),
            )
            ->when(
                filled($sortColumn),
                fn (Collection $items): Collection => $items->sortBy(
                    $sortColumn,
                    SORT_REGULAR,
                    $sortDirection === 'desc',
                ),
                fn (Collection $items): Collection => $items->sortByDesc('last_modified'),
            );

        $recordsPerPage = max(1, $recordsPerPage);

        return new LengthAwarePaginator(
            items: $records->forPage($page, $recordsPerPage),
            total: $records->count(),
            perPage: $recordsPerPage,
            currentPage: $page,
        );
    }

    /**
     * @param  array{path: string, name: string, url: string, size_bytes: int, last_modified: int}  $mediaItem
     */
    private function mediaItemMatchesSearch(array $mediaItem, string $search): bool
    {
        $search = Str::lower(trim($search));

        return str_contains(Str::lower($mediaItem['name']), $search)
            || str_contains(Str::lower($mediaItem['path']), $search);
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
}
