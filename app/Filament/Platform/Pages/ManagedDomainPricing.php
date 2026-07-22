<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\ManagedDomainPricingSettingsService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;

class ManagedDomainPricing extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationLabel = 'Domain pricing';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'managed-domain-pricing';

    protected string $view = 'filament.platform.pages.managed-domain-pricing';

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
        return 'Managed domain pricing';
    }

    public function getSubheading(): ?string
    {
        return 'Manage renewal and restore pricing for Shopindy-managed domains without relying on environment configuration.';
    }

    public function updated(string $name): void
    {
        if (! str_starts_with($name, 'formData')) {
            return;
        }

        $this->validationErrors = [];
        $this->refreshDirtyState();
    }

    public function savePricing(): void
    {
        $service = app(ManagedDomainPricingSettingsService::class);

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
                ->title('Managed domain pricing saved.')
                ->send();
        } catch (ValidationException $exception) {
            $this->validationErrors = $exception->validator->errors()->all();
            $this->resetValidation();

            foreach ($exception->validator->errors()->messages() as $key => $messages) {
                $prefixedKey = str_starts_with($key, 'formData.') ? $key : 'formData.'.$key;

                foreach ($messages as $message) {
                    $this->addError($prefixedKey, $message);
                }
            }
        } catch (\Throwable $throwable) {
            report($throwable);

            Notification::make()
                ->danger()
                ->title('Managed domain pricing could not be saved.')
                ->send();
        }
    }

    public function resetUnsavedChanges(): void
    {
        $this->reloadFormState();
    }

    protected function getViewData(): array
    {
        return [
            'validationErrors' => $this->validationErrors,
            'isDirty' => $this->isDirty,
        ];
    }

    private function reloadFormState(?ManagedDomainPricingSettingsService $service = null): void
    {
        $service ??= app(ManagedDomainPricingSettingsService::class);
        $this->persistedData = $service->editableSettings();
        $this->formData = $this->persistedData;
        $this->validationErrors = [];
        $this->resetValidation();
        $this->refreshDirtyState();
    }

    private function refreshDirtyState(): void
    {
        $this->isDirty = $this->formData !== $this->persistedData;
    }
}
