<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\ManagedDomainInfrastructureSettingsService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Livewire\Attributes\Locked;

class DomainsAdd extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settings/domains/add';

    protected string $view = 'filament.pages.domains-add';

    #[Locked]
    public ?Store $store = null;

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
        return 'Connect existing domain';
    }

    public function getSubheading(): ?string
    {
        return 'Connect a domain you already own and verify it before using it as primary.';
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
        $infrastructure = app(ManagedDomainInfrastructureSettingsService::class);

        return [
            'store' => $store,
            'dnsSetupPreview' => $this->dnsSetupPreview($infrastructure),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }

    /**
     * @return array{title:string,description:string,records:list<array{type:string,host:string,value:string,ttl:string,note:string}>}
     */
    private function dnsSetupPreview(ManagedDomainInfrastructureSettingsService $infrastructure): array
    {
        if ($infrastructure->requiresRepair()) {
            return [
                'title' => 'DNS setup unavailable',
                'description' => 'DNS targets are temporarily unavailable. Contact support before updating your DNS records.',
                'records' => [[
                    'type' => 'Support',
                    'host' => '-',
                    'value' => 'merchant-support@shopindy.test',
                    'ttl' => '-',
                    'note' => 'Shopindy domain infrastructure targets are missing or invalid. Contact support so we can confirm the correct DNS records for your store.',
                ]],
            ];
        }

        $records = [];

        foreach ($infrastructure->apexIpv4Targets() as $ipAddress) {
            $records[] = [
                'type' => 'A',
                'host' => '@',
                'value' => $ipAddress,
                'ttl' => 'Auto',
                'note' => 'Point the root/apex domain to this Shopindy IPv4 target.',
            ];
        }

        foreach ($infrastructure->apexIpv6Targets() as $ipAddress) {
            $records[] = [
                'type' => 'AAAA',
                'host' => '@',
                'value' => $ipAddress,
                'ttl' => 'Auto',
                'note' => 'Optional IPv6 target for the root/apex domain if your DNS provider supports it.',
            ];
        }

        $storefrontHostname = $infrastructure->storefrontHostname();

        if ($storefrontHostname !== '') {
            $records[] = [
                'type' => 'CNAME',
                'host' => 'www',
                'value' => $storefrontHostname,
                'ttl' => 'Auto',
                'note' => 'Point the www host to the shared Shopindy storefront hostname.',
            ];
        }

        return [
            'title' => 'DNS records you will add',
            'description' => 'After entering your domain, add these records at your DNS provider, then retry verification.',
            'records' => $records,
        ];
    }
}
