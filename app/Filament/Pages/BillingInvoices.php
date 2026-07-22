<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\SubscriptionInvoice;
use App\Services\MerchantBillingService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class BillingInvoices extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'billing/invoices';

    protected string $view = 'filament.pages.billing-invoices';

    #[Locked]
    public ?Store $store = null;

    /**
     * @var array{search: string, status: string, date_from: string, date_to: string}
     */
    public array $filters = [
        'search' => '',
        'status' => '',
        'date_from' => '',
        'date_to' => '',
    ];

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->filters = [
            'search' => trim((string) request()->query('search', '')),
            'status' => (string) request()->query('status', ''),
            'date_from' => (string) request()->query('date_from', ''),
            'date_to' => (string) request()->query('date_to', ''),
        ];

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Billing invoices';
    }

    public function getSubheading(): ?string
    {
        return 'Review your subscription invoices and payment status.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToBilling')
                ->label('Back to billing')
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(url('/admin/billing')),
        ];
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();

        return [
            'store' => $store,
            'filters' => $this->filters,
            'invoices' => app(MerchantBillingService::class)->paginateInvoices($store, $this->filters),
            'statusOptions' => [
                '' => 'All statuses',
                SubscriptionInvoice::STATUS_UNPAID => 'Unpaid',
                SubscriptionInvoice::STATUS_PAID => 'Paid',
                SubscriptionInvoice::STATUS_PAST_DUE => 'Past due',
                SubscriptionInvoice::STATUS_VOIDED => 'Voided',
                SubscriptionInvoice::STATUS_EXPIRED => 'Expired',
            ],
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }
}
