<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\SubscriptionPlan;
use App\Services\SystemSettingsService;
use App\Services\UpdateSubscriptionPlanPaymentMethodRatesService;
use App\Services\XenditOwnedPaymentMethodCatalogService;
use App\Services\XenditSplitRuleRegistryService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;

class SystemSettings extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'System settings';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.platform.pages.system-settings';

    /** @var array<string, mixed> */
    public array $formData = [];

    /** @var array<string, mixed> */
    public array $persistedData = [];

    /** @var list<string> */
    public array $validationErrors = [];

    /** @var array<int, array<string, string>> */
    public array $planRateData = [];

    /** @var array<int, array<string, mixed>> */
    public array $subscriptionPlans = [];

    public bool $isDirty = false;

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->reloadFormState();
        $this->reloadSubscriptionPlanState();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'System settings';
    }

    public function getSubheading(): ?string
    {
        return 'Manage global platform defaults and operational rules.';
    }

    public function updated(string $name): void
    {
        if (! str_starts_with($name, 'formData')) {
            return;
        }

        $this->validationErrors = [];
        $this->refreshDirtyState();
    }

    public function saveSettings(): void
    {
        $systemSettingsService = app(SystemSettingsService::class);

        if (! $this->isDirty) {
            return;
        }

        try {
            $result = $systemSettingsService->updateSettings($this->formData, $this->requirePlatformAdmin());

            $this->reloadFormState($systemSettingsService);

            if (! ($result['changed'] ?? false)) {
                return;
            }

            Notification::make()
                ->success()
                ->title('Settings saved.')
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

            return;
        } catch (\Throwable $throwable) {
            report($throwable);

            Notification::make()
                ->danger()
                ->title('Settings could not be saved. Try again.')
                ->send();
        }
    }

    public function resetUnsavedChanges(): void
    {
        $this->reloadFormState();
    }

    public function savePlanRates(int $planId): void
    {
        /** @var SubscriptionPlan|null $plan */
        $plan = SubscriptionPlan::query()->find($planId);

        abort_unless($plan instanceof SubscriptionPlan, 404);

        try {
            $statuses = app(UpdateSubscriptionPlanPaymentMethodRatesService::class)->updateRates(
                $plan,
                $this->planRateData[$planId] ?? [],
            );

            $this->reloadSubscriptionPlanState();
            $this->resetValidation();

            $hasFailures = collect($statuses)
                ->contains(fn (array $status): bool => ($status['sync_status'] ?? null) !== 'ready');

            Notification::make()
                ->title($hasFailures ? 'Plan rates saved with sync issues.' : 'Plan rates saved.')
                ->color($hasFailures ? 'warning' : 'success')
                ->send();
        } catch (ValidationException $exception) {
            $this->resetValidation();

            foreach ($exception->validator->errors()->messages() as $key => $messages) {
                $prefixedKey = str_starts_with($key, 'planRateData.')
                    ? $key
                    : 'planRateData.'.$planId.'.'.$key;

                foreach ($messages as $message) {
                    $this->addError($prefixedKey, $message);
                }
            }

            Notification::make()
                ->danger()
                ->title('Plan rates could not be saved. Fix the highlighted fields and try again.')
                ->send();
        } catch (\Throwable $throwable) {
            report($throwable);

            Notification::make()
                ->danger()
                ->title('Plan rates could not be saved. Try again.')
                ->send();
        }
    }

    protected function getViewData(): array
    {
        $service = app(SystemSettingsService::class);

        return [
            'changeSummary' => $service->changeSummary($this->formData),
            'readonlySummary' => $service->readonlyPolicySummary(),
            'lastUpdatedContext' => $service->lastUpdatedContext(),
            'validationErrors' => $this->validationErrors,
            'isDirty' => $this->isDirty,
            'subscriptionPlans' => $this->subscriptionPlans,
        ];
    }

    private function reloadFormState(?SystemSettingsService $systemSettingsService = null): void
    {
        $systemSettingsService ??= app(SystemSettingsService::class);
        $this->persistedData = $systemSettingsService->editableSettings();
        $this->formData = $this->persistedData;
        $this->validationErrors = [];
        $this->resetValidation();
        $this->refreshDirtyState();
    }

    private function refreshDirtyState(): void
    {
        $this->isDirty = $this->formData !== $this->persistedData;
    }

    private function reloadSubscriptionPlanState(): void
    {
        $catalog = collect(app(XenditOwnedPaymentMethodCatalogService::class)->catalog())->keyBy('code');
        $registryService = app(XenditSplitRuleRegistryService::class);
        $plans = SubscriptionPlan::query()
            ->with('paymentMethodRates')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $this->planRateData = [];
        $this->subscriptionPlans = $plans
            ->map(function (SubscriptionPlan $plan) use ($catalog, $registryService): array {
                $rateMap = $plan->paymentMethodRates->keyBy('method_code');
                $methods = [];

                foreach ($catalog as $code => $method) {
                    $commissionPercent = number_format(
                        (float) ($rateMap->get($code)?->commission_percent ?? '5.00'),
                        2,
                        '.',
                        '',
                    );
                    $registryRow = $registryService->lookup($code, $commissionPercent);
                    $syncStatus = $registryRow?->sync_status ?? 'pending_sync';

                    $methods[] = [
                        'method_code' => $code,
                        'label' => $method['label'],
                        'family' => $method['family'],
                        'commission_percent' => $commissionPercent,
                        'sync_status' => $syncStatus,
                        'sync_label' => match ($syncStatus) {
                            'ready' => 'Ready',
                            'sync_failed' => 'Sync failed',
                            default => 'Pending sync',
                        },
                        'provider_split_rule_id' => $registryRow?->provider_split_rule_id,
                        'last_error_message' => $registryRow?->last_error_message,
                    ];

                    $this->planRateData[$plan->id][$code] = $commissionPercent;
                }

                return [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'code' => $plan->code,
                    'is_active' => (bool) $plan->is_active,
                    'methods' => $methods,
                ];
            })
            ->all();
    }
}
