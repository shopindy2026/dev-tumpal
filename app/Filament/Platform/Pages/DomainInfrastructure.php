<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\ManagedDomainInfrastructureSettingsService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class DomainInfrastructure extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-server-stack';

    protected static ?string $navigationLabel = 'Domain infrastructure';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'domain-infrastructure';

    protected string $view = 'filament.platform.pages.domain-infrastructure';

    /** @var array<string, mixed> */
    public array $formData = [];

    /** @var array<string, mixed> */
    public array $persistedData = [];

    /** @var list<string> */
    public array $validationErrors = [];

    public bool $isDirty = false;

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->reloadFormState();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Domain infrastructure';
    }

    public function getSubheading(): ?string
    {
        return 'Manage the apex-first storefront hostname and the DNS targets used for managed domains.';
    }

    public function updated(string $name): void
    {
        if (! str_starts_with($name, 'formData')) {
            return;
        }

        $this->validationErrors = [];
        $this->refreshDirtyState();
    }

    public function saveInfrastructure(): void
    {
        $service = app(ManagedDomainInfrastructureSettingsService::class);

        if (! $this->isDirty) {
            return;
        }

        try {
            $result = $service->updateSettings($this->formData, $this->requirePlatformAdmin());
            $this->reloadFormState($service);

            if (! ($result['changed'] ?? false)) {
                return;
            }

            Notification::make()
                ->success()
                ->title('Domain infrastructure saved.')
                ->send();
        } catch (ValidationException $exception) {
            $messagesByField = $exception->errors();
            $this->validationErrors = Arr::flatten($messagesByField);
            $this->resetValidation();

            foreach ($messagesByField as $key => $messages) {
                $prefixedKey = str_starts_with($key, 'formData.') ? $key : 'formData.'.$key;

                foreach ($messages as $message) {
                    $this->addError($prefixedKey, $message);
                }
            }
        } catch (\Throwable $throwable) {
            report($throwable);

            Notification::make()
                ->danger()
                ->title('Domain infrastructure could not be saved.')
                ->send();
        }
    }

    public function resetUnsavedChanges(): void
    {
        $this->reloadFormState();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'validationErrors' => $this->validationErrors,
            'isDirty' => $this->isDirty,
        ];
    }

    private function reloadFormState(?ManagedDomainInfrastructureSettingsService $service = null): void
    {
        $service ??= app(ManagedDomainInfrastructureSettingsService::class);
        $snapshot = $service->loadSnapshot();
        $this->persistedData = $snapshot['values'];
        $this->persistedData['state_hash'] = $snapshot['state_hash'];
        $this->formData = $this->persistedData;
        $this->validationErrors = [];
        $this->resetValidation();
        $this->refreshDirtyState();
    }

    private function refreshDirtyState(): void
    {
        $service = app(ManagedDomainInfrastructureSettingsService::class);
        $this->isDirty = $this->formData !== $this->persistedData || $service->requiresRepair();
    }
}
