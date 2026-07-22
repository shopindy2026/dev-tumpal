<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\SubscriptionInvoice;
use App\Services\MerchantBillingService;
use App\Services\RecoverSubscriptionInvoicePaymentFromXenditService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;
use RuntimeException;

class BillingInvoiceDetail extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'billing/invoices/{invoice}';

    protected string $view = 'filament.pages.billing-invoice-detail';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?SubscriptionInvoice $invoiceRecord = null;

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        $middleware = static::getRouteMiddleware($panel);

        if ($configuration) {
            $middleware = [
                ...$middleware,
                "page-configuration:{$configuration->getKey()}",
            ];
        }

        Route::get(static::getRoutePath($panel), static::class)
            ->middleware($middleware)
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->whereNumber('invoice')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $invoice): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->invoiceRecord = SubscriptionInvoice::query()
            ->where('store_id', $this->store->id)
            ->whereKey($invoice)
            ->firstOrFail();

        $this->recoverPaidXenditInvoiceStatus();

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        $invoice = $this->invoiceRecord instanceof SubscriptionInvoice
            ? $this->currentInvoiceOrFail()
            : null;

        return 'Invoice '.($invoice?->invoice_number ?? '');
    }

    public function getSubheading(): ?string
    {
        return 'Tinjau rincian tagihan dan status pembayaran.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToInvoices')
                ->label('Kembali ke invoice')
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(url('/admin/billing/invoices')),
        ];
    }

    protected function getViewData(): array
    {
        $invoice = $this->currentInvoiceOrFail();

        return [
            'store' => $this->store,
            ...app(MerchantBillingService::class)->invoiceDetail($invoice),
        ];
    }

    private function recoverPaidXenditInvoiceStatus(): void
    {
        $invoice = $this->currentInvoiceOrFail();

        if (! $invoice->isPayable()) {
            return;
        }

        if (! Cache::add($this->xenditRecoveryThrottleKey($invoice), true, now()->addSeconds(60))) {
            return;
        }

        try {
            $this->invoiceRecord = app(RecoverSubscriptionInvoicePaymentFromXenditService::class)
                ->recover(
                    $invoice,
                    auth()->id(),
                    'merchant_invoice_detail_xendit_status',
                );
        } catch (RuntimeException) {
            $this->invoiceRecord = $invoice->fresh();
        }
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }

    private function currentInvoiceOrFail(): SubscriptionInvoice
    {
        $store = $this->currentStoreOrFail();

        abort_unless($this->invoiceRecord instanceof SubscriptionInvoice, 404);

        $this->invoiceRecord = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->whereKey($this->invoiceRecord->id)
            ->firstOrFail();

        return $this->invoiceRecord;
    }

    private function xenditRecoveryThrottleKey(SubscriptionInvoice $invoice): string
    {
        return 'billing:xendit-recovery-check:invoice:'.$invoice->id;
    }
}
