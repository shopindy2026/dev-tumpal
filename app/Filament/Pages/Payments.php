<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentStatusService;
use App\Services\RefreshMerchantPaymentAccountStatusService;
use App\Services\StorePaymentMethodSettingService;
use App\Services\StorePaymentMethodSettingsSaveService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class Payments extends Page implements HasActions
{
    use InteractsWithActions;
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Payments';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'settings/payments';

    protected string $view = 'filament.pages.payments';

    #[Locked]
    public ?Store $store = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $summary = null;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public function mount(
        EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        StorePaymentMethodSettingService $storePaymentMethodSettingService,
    ): void {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $paymentCoreDefaultsService->ensureForStore($this->store, false);
        $storePaymentMethodSettingService->ensureForStore($this->store);
        $this->refreshSummary();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Pembayaran';
    }

    public function getSubheading(): ?string
    {
        return 'Kelola akun pembayaran dan metode checkout toko.';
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
            Action::make('managePaymentAccount')
                ->label('Kelola akun')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->icon('heroicon-o-user-group')
                ->url(PaymentOnboardingBusiness::getUrl()),
            Action::make('refreshStatus')
                ->label('Refresh')
                ->color('primary')
                ->size(Size::Small)
                ->icon('heroicon-o-arrow-path')
                ->action(function (): void {
                    $this->refreshPaymentStatus();
                }),
        ];
    }

    public function saveMethodSettings(): void
    {
        try {
            app(StorePaymentMethodSettingsSaveService::class)->save(
                $this->storeOrFail(),
                (array) ($this->data['enabled_method_codes'] ?? []),
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        $this->refreshSummary();

        Notification::make()
            ->success()
            ->title(__('Metode pembayaran diperbarui.'))
            ->send();

        $this->redirect('/admin/settings/payments', navigate: true);
    }

    protected function getViewData(): array
    {
        $summary = $this->summary();
        $methodRows = $this->paymentMethodRows();

        return [
            'summary' => $summary,
            'methodSections' => $this->paymentMethodSections($methodRows),
            'availableMethodCount' => count($methodRows),
            'enabledMethodCount' => collect($methodRows)
                ->filter(fn (array $method): bool => (bool) data_get($method, 'is_enabled', false))
                ->count(),
            'accountRows' => $this->paymentAccountRows(),
            'readinessRows' => $this->checkoutReadinessRows(),
            'hasAvailableMethods' => (bool) data_get($summary, 'paymentMethodTruth.has_available_methods', false),
            'emptyState' => (array) data_get($summary, 'paymentMethodTruth.empty_state', []),
            'supportHref' => 'mailto:merchant-support@shopindy.test',
        ];
    }

    private function refreshPaymentStatus(): void
    {
        $providerAccount = $this->providerAccount();

        if ($providerAccount === null || ! $providerAccount->hasRealProviderIdentity()) {
            Notification::make()
                ->danger()
                ->title(__('Selesaikan setup pembayaran sebelum refresh status.'))
                ->send();

            return;
        }

        app(RefreshMerchantPaymentAccountStatusService::class)->refresh($this->storeOrFail());

        $this->refreshSummary();

        Notification::make()
            ->success()
            ->title(__('Status akun pembayaran diperbarui.'))
            ->send();
    }

    private function refreshSummary(): void
    {
        $store = $this->storeOrFail();
        $this->summary = app(MerchantPaymentStatusService::class)->summary($store);

        $this->data = [
            'enabled_method_codes' => $this->enabledMethodCodes(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function enabledMethodCodes(): array
    {
        return collect((array) data_get($this->summary(), 'paymentMethodTruth.groups', []))
            ->flatMap(fn (array $group): array => collect((array) data_get($group, 'methods', []))
                ->filter(fn (array $method): bool => (bool) data_get($method, 'is_enabled', false))
                ->pluck('code')
                ->map(fn (mixed $code): string => (string) $code)
                ->all())
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        if ($this->summary === null) {
            $this->summary = app(MerchantPaymentStatusService::class)->summary($this->storeOrFail());
        }

        return $this->summary ?? [];
    }

    private function providerAccount(): ?PaymentProviderAccount
    {
        $providerAccount = data_get($this->summary(), 'providerAccount');

        return $providerAccount instanceof PaymentProviderAccount ? $providerAccount : null;
    }

    /**
     * @param  list<array<string, mixed>>  $methodRows
     * @return list<array{title: string, icon: string, methods: list<array<string, mixed>>}>
     */
    private function paymentMethodSections(array $methodRows): array
    {
        $methodsByCode = collect($methodRows)->keyBy(fn (array $method): string => (string) data_get($method, 'code'));
        $bankCodes = [
            'QRIS',
            'BNI_VIRTUAL_ACCOUNT',
            'BRI_VIRTUAL_ACCOUNT',
            'BSI_VIRTUAL_ACCOUNT',
            'MANDIRI_VIRTUAL_ACCOUNT',
            'PERMATA_VIRTUAL_ACCOUNT',
            'BRI_DIRECT_DEBIT',
        ];
        $walletCodes = ['DANA', 'SHOPEEPAY'];
        $knownCodes = [...$bankCodes, ...$walletCodes];

        $sectionForCodes = function (array $codes) use ($methodsByCode): array {
            return collect($codes)
                ->map(fn (string $code): ?array => $methodsByCode->get($code))
                ->filter()
                ->map(fn (array $method): array => $this->paymentMethodForView($method))
                ->values()
                ->all();
        };

        $otherMethods = $methodsByCode
            ->reject(fn (array $method, string $code): bool => in_array($code, $knownCodes, true))
            ->map(fn (array $method): array => $this->paymentMethodForView($method))
            ->values()
            ->all();

        return [
            [
                'title' => 'Transfer bank',
                'icon' => 'heroicon-o-building-library',
                'methods' => $sectionForCodes($bankCodes),
            ],
            [
                'title' => 'E-wallet',
                'icon' => 'heroicon-o-wallet',
                'methods' => $sectionForCodes($walletCodes),
            ],
            [
                'title' => 'Lainnya',
                'icon' => 'heroicon-o-squares-2x2',
                'methods' => $otherMethods,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $method
     * @return array<string, mixed>
     */
    private function paymentMethodForView(array $method): array
    {
        $code = (string) data_get($method, 'code');
        $label = (string) data_get($method, 'label', $code);

        return [
            'code' => $code,
            'label' => $label,
            'is_enabled' => (bool) data_get($method, 'is_enabled', false),
            'logo_path' => $this->paymentMethodLogoPath($code),
            'fallback' => strtoupper(substr($label !== '' ? $label : $code, 0, 2)),
        ];
    }

    /**
     * @return list<array{label: string, value: string, icon: string, tone: string|null, divider_before: bool}>
     */
    private function paymentAccountRows(): array
    {
        $summary = $this->summary();
        $connection = (array) data_get($summary, 'providerConnection', []);

        $rows = [
            [
                'label' => 'Nama bisnis',
                'value' => (string) (data_get($summary, 'submittedBusinessName') ?: 'Belum diisi'),
                'icon' => 'heroicon-o-user',
                'tone' => null,
            ],
            [
                'label' => 'Email',
                'value' => (string) (data_get($summary, 'submittedEmail') ?: 'Belum diisi'),
                'icon' => 'heroicon-o-envelope',
                'tone' => null,
            ],
            [
                'label' => 'Koneksi',
                'value' => (string) data_get($connection, 'label', 'Belum terhubung'),
                'icon' => 'heroicon-o-link',
                'tone' => $this->toneForStatus((string) data_get($connection, 'label', '')),
            ],
            [
                'label' => 'Setup',
                'value' => (string) data_get($summary, 'lifecycle.onboarding', 'Not started'),
                'icon' => 'heroicon-o-wrench-screwdriver',
                'tone' => $this->toneForStatus((string) data_get($summary, 'lifecycle.onboarding', '')),
            ],
            [
                'label' => 'Review',
                'value' => (string) data_get($summary, 'platformReviewStatus', 'Draft'),
                'icon' => 'heroicon-o-shield-check',
                'tone' => $this->toneForStatus((string) data_get($summary, 'platformReviewStatus', '')),
            ],
            [
                'label' => 'Verifikasi',
                'value' => (string) data_get($summary, 'lifecycle.verification', 'Not started'),
                'icon' => 'heroicon-o-shield-check',
                'tone' => $this->toneForStatus((string) data_get($summary, 'lifecycle.verification', '')),
            ],
        ];

        return collect($rows)
            ->map(fn (array $row, int $index): array => [
                ...$row,
                'divider_before' => $index === 2,
            ])
            ->all();
    }

    /**
     * @return list<array{label: string, value: string, key: string, icon: string, ready: bool, tone: string}>
     */
    private function checkoutReadinessRows(): array
    {
        $rows = [
            ['label' => 'Etalase', 'key' => 'storefront'],
            ['label' => 'Pembayaran', 'key' => 'payments'],
            ['label' => 'Billing', 'key' => 'billing'],
            ['label' => 'Checkout', 'key' => 'overall'],
        ];

        return collect($rows)
            ->map(function (array $row): array {
                $ready = (bool) data_get($this->summary(), "checkoutReadiness.{$row['key']}.ready", false);

                return [
                    'label' => $row['label'],
                    'key' => $row['key'],
                    'value' => $this->checkoutDisplayLabel($row['key']),
                    'icon' => $ready ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-circle',
                    'ready' => $ready,
                    'tone' => $ready ? 'success' : 'danger',
                ];
            })
            ->all();
    }

    private function checkoutDisplayLabel(string $key): string
    {
        $ready = (bool) data_get($this->summary(), "checkoutReadiness.{$key}.ready", false);
        $label = (string) data_get($this->summary(), "checkoutReadiness.{$key}.label", 'Not available');

        if ($key === 'overall') {
            return $ready ? 'Siap' : 'Belum siap';
        }

        if ($key === 'storefront') {
            return $ready ? 'Published' : 'Not published';
        }

        return $label;
    }

    private function toneForStatus(string $status): string
    {
        return match (strtolower($status)) {
            'completed', 'approved', 'verified', 'active', 'ready', 'platform managed', 'published' => 'success',
            'pending', 'pending review', 'pending verification', 'configured' => 'neutral',
            'needs action', 'rejected', 'suspended', 'blocked', 'belum siap', 'not published' => 'danger',
            default => 'neutral',
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paymentMethodRows(): array
    {
        return collect((array) data_get($this->summary(), 'paymentMethodTruth.groups', []))
            ->flatMap(fn (array $group): array => (array) data_get($group, 'methods', []))
            ->values()
            ->all();
    }

    private function paymentMethodLogoPath(string $code): ?string
    {
        return match ($code) {
            'QRIS' => '/payment-methods/qris.svg',
            'BNI_VIRTUAL_ACCOUNT' => '/payment-methods/bni.svg',
            'BRI_VIRTUAL_ACCOUNT', 'BRI_DIRECT_DEBIT' => '/payment-methods/bri.svg',
            'BSI_VIRTUAL_ACCOUNT' => '/payment-methods/bsi.svg',
            'MANDIRI_VIRTUAL_ACCOUNT' => '/payment-methods/mandiri.svg',
            'PERMATA_VIRTUAL_ACCOUNT' => '/payment-methods/permata.svg',
            'DANA' => '/payment-methods/dana.svg',
            'SHOPEEPAY' => '/payment-methods/shopeepay.svg',
            default => null,
        };
    }

    private function storeOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }
}
