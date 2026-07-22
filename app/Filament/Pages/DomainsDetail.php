<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Services\StoreDomainManagementService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Livewire\Attributes\Locked;

class DomainsDetail extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settings/domains/{domain}';

    protected string $view = 'filament.pages.domains-detail';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?StoreDomain $domainRecord = null;

    public function mount(string $domain): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->domainRecord = StoreDomain::query()
            ->where('store_id', $this->store->id)
            ->whereKey($domain)
            ->firstOrFail();

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Domain setup';
    }

    public function getSubheading(): ?string
    {
        return 'Review setup, verification, and storefront readiness for this domain.';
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

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();
        $identityDomain = $store->domains()->where('type', StoreDomain::TYPE_IDENTITY)->value('hostname');
        $domain = $this->currentDomainOrFail();

        return [
            'store' => $store,
            'domain' => $domain,
            'identityDomainHostname' => $identityDomain,
            'domainInstructions' => $domain instanceof StoreDomain
                ? app(StoreDomainManagementService::class)->dnsInstructions($domain)
                : null,
            'domainSourceContext' => $this->domainSourceContext($domain),
            'dnsHealthContext' => $this->dnsHealthContext($domain),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }

    private function currentDomainOrFail(): StoreDomain
    {
        $store = $this->currentStoreOrFail();

        if (! $this->domainRecord instanceof StoreDomain) {
            abort(404);
        }

        $domain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->whereKey($this->domainRecord->id)
            ->firstOrFail();

        $this->domainRecord = $domain;

        return $domain;
    }

    /**
     * @return array<string, string>
     */
    protected function domainSourceContext(?StoreDomain $domain): array
    {
        if (! $domain instanceof StoreDomain) {
            return [];
        }

        if ($domain->isIdentityDomain()) {
            return [
                'label' => 'Identity domain',
                'title' => 'Store identity domain',
                'description' => 'This is the permanent identity domain for the store and it remains attached even when another domain becomes the primary storefront address.',
                'note' => 'Identity domains do not expose transfer, EPP, or renewal controls on this page.',
            ];
        }

        if ($domain->managed_domain_id !== null) {
            return [
                'label' => 'Purchased through Shopindy',
                'title' => 'Shopindy-managed domain',
                'description' => 'This storefront domain is powered by a Shopindy-managed purchase. Lifecycle and ownership details live on the purchase page.',
                'note' => 'This page stays focused on source and DNS setup and does not surface transfer, EPP, or renewal controls.',
                'managed_purchase_url' => url('/admin/settings/domains/managed/'.$domain->managed_domain_id),
            ];
        }

        return [
            'label' => 'Connected external domain',
            'title' => 'External domain',
            'description' => 'This domain is connected from another registrar. Shopindy only tracks DNS verification and storefront readiness here.',
            'note' => 'No transfer, EPP, or renewal controls are shown for connected external domains.',
        ];
    }

    /**
     * @return array<string, string|null>
     */
    protected function dnsHealthContext(?StoreDomain $domain): array
    {
        if (! $domain instanceof StoreDomain) {
            return [];
        }

        $statusLabel = match ($domain->status) {
            StoreDomain::STATUS_ACTIVE => 'Ready',
            StoreDomain::STATUS_PENDING_SSL => 'Pending SSL',
            StoreDomain::STATUS_FAILED => 'Failed',
            default => 'Pending DNS',
        };

        $statusNote = match ($domain->status) {
            StoreDomain::STATUS_ACTIVE => 'This hostname has passed readiness checks and can participate in storefront routing.',
            StoreDomain::STATUS_PENDING_SSL => 'DNS is close, but certificate or HTTPS readiness still needs time.',
            StoreDomain::STATUS_FAILED => 'The last readiness attempt failed. Check the DNS records and retry verification.',
            default => 'Set the expected records first, then retry verification to refresh this domain.',
        };

        return [
            'status_label' => $statusLabel,
            'status_note' => $statusNote,
            'primary_host' => $domain->hostname,
            'companion_host' => $domain->is_apex ? 'www.'.$domain->hostname : null,
            'last_checked' => $domain->updated_at?->format('Y-m-d H:i'),
        ];
    }
}
