<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Filament\Widgets\WalletOverviewStats;
use App\Models\MerchantWallet;
use App\Models\Store;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantFinanceService;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

class Wallet extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wallet';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Wallet';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'finance/wallet';

    protected string $view = 'filament.pages.wallet';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public int $storeId;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $overview = null;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->storeId = $this->store->id;
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($this->store, true);
        $this->overview = app(MerchantFinanceService::class)->walletOverview($this->store);
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.finance.wallet.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.finance.wallet.subheading');
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            WalletOverviewStats::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 12;
    }

    public function getWidgetData(): array
    {
        $store = $this->currentStoreOrFail();

        return [
            'storeId' => $store->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $this->overview = app(MerchantFinanceService::class)->walletOverview($this->currentStoreOrFail());

        return [
            'attentionRows' => $this->attentionRows(),
            'recentActivityRows' => $this->recentActivityRows(),
        ];
    }

    /**
     * @return list<array{label: string, value: string, description: string}>
     */
    private function attentionRows(): array
    {
        $rows = [];
        $onHoldBalance = $this->walletAmount('on_hold_balance');
        $manualReviewAmount = $this->manualReviewAmount();

        if ($onHoldBalance > 0) {
            $rows[] = [
                'label' => __('merchant.finance.wallet.payout_in_progress'),
                'value' => $this->money($onHoldBalance),
                'description' => __('merchant.finance.wallet.payout_in_progress_description'),
            ];
        }

        if ($manualReviewAmount > 0) {
            $rows[] = [
                'label' => __('merchant.finance.wallet.manual_review'),
                'value' => $this->money($manualReviewAmount),
                'description' => __('merchant.finance.wallet.manual_review_description'),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function overview(): array
    {
        $this->currentStoreOrFail();

        if ($this->overview !== null) {
            return $this->overview;
        }

        if (! $this->store instanceof Store) {
            return [];
        }

        return $this->overview = app(MerchantFinanceService::class)->walletOverview($this->store);
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
            && isset($this->storeId)
            && $store->id === $this->storeId,
            404,
        );

        $this->store = $store;

        return $store;
    }

    private function wallet(): ?MerchantWallet
    {
        $wallet = data_get($this->overview(), 'wallet');

        return $wallet instanceof MerchantWallet ? $wallet : null;
    }

    private function walletAmount(string $attribute): int
    {
        return (int) ($this->wallet()?->{$attribute} ?? 0);
    }

    private function manualReviewAmount(): int
    {
        return (int) data_get($this->overview(), 'manualReviewAmount', 0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentActivity(): array
    {
        $rows = data_get($this->overview(), 'recentActivity', []);

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return list<array<string, string>>
     */
    private function recentActivityRows(): array
    {
        return array_map(function (array $row): array {
            $timestamp = $row['timestamp'] ?? null;
            $movementAmount = (int) ($row['movementAmount'] ?? 0);

            return [
                'activity' => (string) ($row['typeLabel'] ?? __('merchant.finance.wallet.activity_fallback')),
                'status' => (string) data_get($row, 'status.label', __('merchant.finance.wallet.status_fallback')),
                'statusColor' => (string) data_get($row, 'status.color', 'gray'),
                'reference' => (string) ($row['reference'] ?? __('merchant.finance.wallet.reference_fallback')),
                'movement' => $this->signedMoney($movementAmount),
                'movementColor' => $movementAmount < 0 ? 'danger' : ($movementAmount > 0 ? 'success' : 'gray'),
                'when' => $timestamp instanceof Carbon ? $timestamp->format('Y-m-d H:i') : __('merchant.finance.wallet.time_fallback'),
                'note' => (string) ($row['notes'] ?? __('merchant.finance.wallet.note_fallback')),
            ];
        }, $this->recentActivity());
    }

    private function money(int $value): string
    {
        return 'IDR '.number_format($value);
    }

    private function signedMoney(int $value): string
    {
        if ($value === 0) {
            return $this->money(0);
        }

        $prefix = $value > 0 ? '+' : '-';

        return $prefix.'IDR '.number_format(abs($value));
    }
}
