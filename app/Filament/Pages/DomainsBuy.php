<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\CreateManagedDomainOrderPaymentLinkService;
use App\Services\ManagedDomainCheckoutService;
use App\Services\ManagedDomainSearchService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;

class DomainsBuy extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settings/domains/buy';

    protected string $view = 'filament.pages.domains-buy';

    #[Locked]
    public ?Store $store = null;

    public string $query = '';

    /**
     * @var list<array{domain: string, status: string, available: bool, price: ?int, currency: ?string, raw: array<string, mixed>}>
     */
    public array $results = [];

    public bool $hasSearched = false;

    public ?string $selectedDomain = null;

    public ?int $selectedPriceAmount = null;

    public string $contactFullName = '';

    public string $contactEmail = '';

    public string $contactPhoneCountryCode = '62';

    public string $contactPhone = '';

    public string $contactCompanyName = '';

    public string $contactAddressLine1 = '';

    public string $contactAddressLine2 = '';

    public string $contactCity = '';

    public string $contactProvince = '';

    public string $contactCountryCode = 'ID';

    public string $contactPostalCode = '';

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Buy a domain';
    }

    public function getSubheading(): ?string
    {
        return 'Search for an available domain and start the Shopindy-managed purchase flow.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToDomains')
                ->label('Back to Domains')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Domains::getUrl()),
        ];
    }

    public function search(): void
    {
        $this->currentStoreOrFail();
        $this->resetErrorBag();
        $this->selectedDomain = null;
        $this->selectedPriceAmount = null;

        if (RateLimiter::tooManyAttempts($this->searchRateLimitKey(), 20)) {
            $this->addError('query', 'Too many domain searches. Please wait a moment before trying again.');

            return;
        }

        RateLimiter::hit($this->searchRateLimitKey(), 60);

        $this->results = app(ManagedDomainSearchService::class)->search($this->query);
        $this->hasSearched = true;
    }

    public function choose(string $domain, ?int $price, ?string $currency = 'IDR'): void
    {
        $this->selectedDomain = $domain;
        $this->selectedPriceAmount = $price;
        $this->results = array_values(array_filter(
            $this->results,
            static fn (array $result): bool => ($result['domain'] ?? null) === $domain,
        ));

        if ($currency !== null && strtoupper($currency) !== 'IDR') {
            $this->addError('query', 'Only IDR-priced domains are currently supported in the merchant checkout flow.');
        }
    }

    public function startCheckout(): void
    {
        $store = $this->currentStoreOrFail();

        $this->validate([
            'selectedDomain' => ['required', 'string'],
            'selectedPriceAmount' => ['required', 'integer', 'min:1'],
            'contactFullName' => ['required', 'string'],
            'contactPhoneCountryCode' => ['required', 'string', 'max:3'],
            'contactPhone' => ['required', 'string'],
            'contactCompanyName' => ['required', 'string'],
            'contactAddressLine1' => ['required', 'string'],
            'contactCity' => ['required', 'string'],
            'contactProvince' => ['required', 'string'],
            'contactCountryCode' => ['required', 'string'],
            'contactPostalCode' => ['required', 'string'],
        ], [
            'selectedDomain.required' => 'Choose an available domain before continuing.',
            'selectedPriceAmount.required' => 'The selected domain is missing its purchase price. Search again and reselect it.',
            'selectedPriceAmount.min' => 'The selected domain is missing its purchase price. Search again and reselect it.',
            'contactFullName.required' => 'Enter the registrant name before continuing.',
        ]);

        $checkout = app(ManagedDomainCheckoutService::class)->startInitialPurchase(
            store: $store,
            domainName: $this->selectedDomain,
            amount: $this->selectedPriceAmount,
            currency: 'IDR',
            contact: [
                'full_name' => $this->contactFullName,
                'email' => $this->contactEmail,
                'phone' => $this->contactPhone,
                'company_name' => $this->contactCompanyName,
                'country_code' => $this->contactCountryCode,
                'address_line_1' => $this->contactAddressLine1,
                'address_line_2' => $this->contactAddressLine2,
                'city' => $this->contactCity,
                'province' => $this->contactProvince,
                'postal_code' => $this->contactPostalCode,
                'metadata' => [
                    'phone_country_code' => $this->contactPhoneCountryCode,
                ],
            ],
            documents: [],
        );

        $order = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($checkout['order']);

        $this->redirect(url('/admin/settings/domains/managed/'.$checkout['managedDomain']->id.'?pay='.urlencode((string) $order->payment_link_url)), navigate: true);
    }

    private function searchRateLimitKey(): string
    {
        $store = $this->currentStoreOrFail();

        return sprintf(
            'managed-domain-search:%s:%s',
            $store->id,
            auth()->id() ?? 'guest',
        );
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }
}
