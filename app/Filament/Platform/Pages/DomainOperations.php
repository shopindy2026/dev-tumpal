<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\ManagedDomain;
use App\Models\StoreDomain;
use App\Services\DomainOperationsService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class DomainOperations extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationLabel = 'Domain operations';

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'domain-operations';

    protected string $view = 'filament.platform.pages.domain-operations';

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Domain operations';
    }

    public function getSubheading(): ?string
    {
        return 'Review managed and external domain health, then dispatch safe DNS and readiness reconciliation when domains get stuck.';
    }

    public function dispatchManagedReadinessChecks(): void
    {
        $count = app(DomainOperationsService::class)->dispatchManagedReadinessChecks();

        Notification::make()
            ->success()
            ->title($count > 0
                ? 'Managed-domain readiness checks queued.'
                : 'No eligible managed domains need a readiness recheck right now.')
            ->send();
    }

    public function dispatchExternalReadinessChecks(): void
    {
        $count = app(DomainOperationsService::class)->dispatchExternalReadinessChecks();

        Notification::make()
            ->success()
            ->title($count > 0
                ? 'External-domain readiness checks queued.'
                : 'No eligible external domains need a readiness recheck right now.')
            ->send();
    }

    public function queueManagedReadinessCheck(int $managedDomainId): void
    {
        $service = app(DomainOperationsService::class);
        $managedDomain = ManagedDomain::query()->findOrFail($managedDomainId);

        if (! $service->dispatchManagedReadinessCheck($managedDomain)) {
            Notification::make()
                ->danger()
                ->title('This managed domain is not eligible for a readiness recheck right now.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Managed-domain readiness recheck queued.')
            ->send();
    }

    public function queueManagedDnsProvisioning(int $managedDomainId): void
    {
        $service = app(DomainOperationsService::class);
        $managedDomain = ManagedDomain::query()->findOrFail($managedDomainId);

        if (! $service->dispatchManagedDnsProvisioning($managedDomain)) {
            Notification::make()
                ->danger()
                ->title('This managed domain is not eligible for DNS reprovisioning right now.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Managed-domain DNS reprovision queued.')
            ->send();
    }

    public function queueExternalReadinessCheck(int $storeDomainId): void
    {
        $service = app(DomainOperationsService::class);
        $storeDomain = StoreDomain::query()->findOrFail($storeDomainId);

        if (! $service->dispatchExternalReadinessCheck($storeDomain)) {
            Notification::make()
                ->danger()
                ->title('This external domain is not eligible for a readiness recheck right now.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('External-domain readiness recheck queued.')
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return app(DomainOperationsService::class)->dashboard();
    }
}
