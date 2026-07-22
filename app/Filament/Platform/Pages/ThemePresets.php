<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\ThemePresetAsset;
use App\Models\User;
use App\Services\MediaStorageService;
use App\Services\Platform\PlatformAuditService;
use App\Services\StoreThemeService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Http\UploadedFile;
use Livewire\WithFileUploads;

class ThemePresets extends Page
{
    use InteractsWithPlatformAdmin;
    use WithFileUploads;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?string $navigationLabel = 'Theme presets';

    protected static string|\UnitEnum|null $navigationGroup = 'Storefront';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'theme-presets';

    protected string $view = 'filament.platform.pages.theme-presets';

    /**
     * @var array<string, mixed>
     */
    public array $thumbnailUploads = [];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Theme presets';
    }

    public function getSubheading(): ?string
    {
        return 'Manage storefront preset availability and merchant-facing thumbnails.';
    }

    public function saveThumbnail(string $presetKey): void
    {
        $this->abortUnlessKnownPreset($presetKey);

        $field = 'thumbnailUploads.'.$presetKey;

        $this->validate([
            $field => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
        ]);

        $upload = data_get($this->thumbnailUploads, $presetKey);

        if (! $upload instanceof UploadedFile) {
            $this->addError($field, 'Upload a valid image.');

            return;
        }

        $actor = $this->requirePlatformAdmin();
        $asset = ThemePresetAsset::query()->firstOrNew(['preset_key' => $presetKey]);
        $oldPath = $asset->thumbnail_path;
        $path = app(MediaStorageService::class)->storePlatformAsset($upload, 'theme-preset-thumbnail-'.$presetKey);

        $asset->fill([
            'thumbnail_path' => $path,
            'is_published' => $asset->exists ? $asset->is_published : true,
            'updated_by_user_id' => $actor->id,
        ])->save();

        if ($oldPath !== $path) {
            $this->deleteThemePresetThumbnailFile($oldPath);
        }

        unset($this->thumbnailUploads[$presetKey]);

        $this->logMutation($actor, 'platform.theme_preset.thumbnail_updated', $presetKey, [
            'thumbnail_path' => $path,
        ]);

        Notification::make()
            ->success()
            ->title('Theme thumbnail saved.')
            ->send();
    }

    public function deleteThumbnail(string $presetKey): void
    {
        $this->abortUnlessKnownPreset($presetKey);

        $actor = $this->requirePlatformAdmin();
        $asset = ThemePresetAsset::query()->firstOrCreate(
            ['preset_key' => $presetKey],
            ['is_published' => true, 'updated_by_user_id' => $actor->id],
        );
        $oldPath = $asset->thumbnail_path;

        $asset->forceFill([
            'thumbnail_path' => null,
            'updated_by_user_id' => $actor->id,
        ])->save();

        $this->deleteThemePresetThumbnailFile($oldPath);

        $this->logMutation($actor, 'platform.theme_preset.thumbnail_deleted', $presetKey);

        Notification::make()
            ->success()
            ->title('Theme thumbnail deleted.')
            ->send();
    }

    public function publishPreset(string $presetKey): void
    {
        $this->setPublishedState($presetKey, true);
    }

    public function unpublishPreset(string $presetKey): void
    {
        $this->setPublishedState($presetKey, false);
    }

    protected function getViewData(): array
    {
        return [
            'presets' => app(StoreThemeService::class)->presetCatalog(includeUnpublished: true),
            'imageMaxKb' => (int) config('media.image_max_kb', 5120),
        ];
    }

    private function setPublishedState(string $presetKey, bool $isPublished): void
    {
        $this->abortUnlessKnownPreset($presetKey);

        if (! $isPublished && $this->publishedPresetCount(excludingPresetKey: $presetKey) === 0) {
            $this->addError('publish_state', 'At least one theme preset must remain published.');

            Notification::make()
                ->warning()
                ->title('At least one theme preset must remain published.')
                ->send();

            return;
        }

        $actor = $this->requirePlatformAdmin();
        $asset = ThemePresetAsset::query()->firstOrNew(['preset_key' => $presetKey]);

        $asset->fill([
            'is_published' => $isPublished,
            'updated_by_user_id' => $actor->id,
        ])->save();

        $this->logMutation(
            actor: $actor,
            action: $isPublished ? 'platform.theme_preset.published' : 'platform.theme_preset.unpublished',
            presetKey: $presetKey,
            details: ['is_published' => $isPublished],
        );

        Notification::make()
            ->success()
            ->title($isPublished ? 'Theme preset published.' : 'Theme preset unpublished.')
            ->send();
    }

    private function abortUnlessKnownPreset(string $presetKey): void
    {
        abort_unless(in_array($presetKey, app(StoreThemeService::class)->presetKeys(), true), 404);
    }

    private function publishedPresetCount(?string $excludingPresetKey = null): int
    {
        $storeThemeService = app(StoreThemeService::class);

        return collect($storeThemeService->presetKeys())
            ->reject(static fn (string $presetKey): bool => $presetKey === $excludingPresetKey)
            ->filter(static fn (string $presetKey): bool => $storeThemeService->presetIsPublished($presetKey))
            ->count();
    }

    private function deleteThemePresetThumbnailFile(?string $path): void
    {
        $path = $this->managedThemePresetThumbnailPath($path);

        if ($path === null) {
            return;
        }

        app(MediaStorageService::class)->deleteIfManaged($path);
    }

    private function managedThemePresetThumbnailPath(?string $path): ?string
    {
        $path = is_string($path) ? trim($path) : '';

        if ($path === '' || app(MediaStorageService::class)->isExternalUrl($path)) {
            return null;
        }

        return str_starts_with($path, 'platform/landing/theme-preset-thumbnail-')
            && preg_match('/\\.(jpe?g|png|webp)$/i', $path) === 1
                ? $path
                : null;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function logMutation(User $actor, string $action, string $presetKey, array $details = []): void
    {
        app(PlatformAuditService::class)->logCmsMutation(
            actor: $actor,
            action: $action,
            entityType: 'ThemePresetAsset',
            entityId: $presetKey,
            details: [
                'preset_key' => $presetKey,
                ...$details,
            ],
        );
    }
}
