<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainBillingCycle;
use App\Models\ManagedDomainOrder;
use App\Models\NotificationOutbox;
use App\Models\Store;
use App\Models\StoreDomain;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

class Domains extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Domains';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'settings/domains';

    protected string $view = 'filament.pages.domains';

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
        return 'Domain';
    }

    public function getSubheading(): ?string
    {
        return 'Kelola domain etalase dan kesiapan DNS.';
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
            Action::make('addDomain')
                ->label('Add domain')
                ->color('primary')
                ->size(Size::Small)
                ->icon('heroicon-o-plus')
                ->url(url('/admin/settings/domains/add')),
        ];
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();
        $domains = $store->domains()->orderByDesc('is_primary')->orderBy('type')->orderBy('hostname')->get();
        $managedDomains = ManagedDomain::query()->where('store_id', $store->id)->latest()->get();

        /** @var Collection<int, StoreDomain> $domains */
        return [
            'store' => $store,
            'domains' => $domains,
            'identityDomain' => $domains->firstWhere('type', StoreDomain::TYPE_IDENTITY),
            'primaryDomain' => $domains->firstWhere('is_primary', true),
            'customDomainCount' => $domains->where('type', StoreDomain::TYPE_CUSTOM)->count(),
            'managedDomains' => $managedDomains,
            'managedDomainWarnings' => $managedDomainWarnings = $this->managedDomainWarnings($managedDomains),
            'merchantRiskSummary' => $this->merchantRiskSummary($managedDomainWarnings),
        ];
    }

    /**
     * @param  Collection<int, ManagedDomain>  $managedDomains
     * @return array<int, array<string, string>>
     */
    protected function managedDomainWarnings(Collection $managedDomains): array
    {
        if ($managedDomains->isEmpty()) {
            return [];
        }

        $managedDomainIds = $managedDomains->pluck('id');

        $latestBillingCycles = ManagedDomainBillingCycle::query()
            ->whereIn('managed_domain_id', $managedDomainIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('managed_domain_id')
            ->map(fn (Collection $billingCycles): ManagedDomainBillingCycle => $billingCycles->first());

        $latestOrders = ManagedDomainOrder::query()
            ->whereIn('managed_domain_id', $managedDomainIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('managed_domain_id')
            ->map(fn (Collection $orders): ManagedDomainOrder => $orders->first());

        return $managedDomains
            ->map(function (ManagedDomain $managedDomain) use ($latestBillingCycles, $latestOrders): ?array {
                $billingCycle = $latestBillingCycles->get($managedDomain->id);
                $latestOrder = $latestOrders->get($managedDomain->id);
                $warningState = $this->managedDomainWarningState($managedDomain, $billingCycle, $latestOrder);

                if ($warningState === null) {
                    return null;
                }

                $managedDomainUrl = url('/admin/settings/domains/managed/'.$managedDomain->id);
                [$primaryActionLabel, $primaryActionHref] = $this->managedDomainPrimaryAction(
                    $warningState,
                    $latestOrder,
                    $managedDomainUrl,
                );

                return [
                    'managed_domain_id' => (string) $managedDomain->id,
                    'domain_name' => $managedDomain->domain_name,
                    'status' => $warningState,
                    'label' => $this->managedDomainWarningLabel($warningState),
                    'description' => $this->managedDomainWarningDescription($warningState, $managedDomain, $billingCycle),
                    'action_label' => $primaryActionLabel,
                    'action_href' => $primaryActionHref,
                    'secondary_action_label' => $primaryActionHref === $managedDomainUrl ? null : 'Open managed domain',
                    'secondary_action_href' => $primaryActionHref === $managedDomainUrl ? null : $managedDomainUrl,
                ];
            })
            ->filter()
            ->sortBy(fn (array $warning): int => $this->managedDomainWarningPriority($warning['status']))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, string>>  $managedDomainWarnings
     * @return array{needs_attention:int,total_attention:int,renewal_failed:int,dns_drift_detected:int,fallback_serving:int,notification_signals:array<int, array{label:string,count:int}>}
     */
    protected function merchantRiskSummary(array $managedDomainWarnings): array
    {
        $warningCounts = collect($managedDomainWarnings)
            ->groupBy('status')
            ->map(fn (Collection $warnings): int => $warnings->count());
        $warningIncidentKeys = collect($managedDomainWarnings)
            ->mapWithKeys(fn (array $warning): array => [
                $this->domainSignalKey(
                    (int) $warning['managed_domain_id'],
                    (string) $warning['status'],
                ) => (string) $warning['status'],
            ]);

        $activeSignals = $this->normalizeActiveSignalEntries($this->activeMerchantSignals());
        $dedupedSignals = $activeSignals
            ->reject(fn (array $signal): bool => $warningIncidentKeys->has($signal['incident_key']));
        $dedupedSignalCounts = $dedupedSignals
            ->groupBy('event_key')
            ->map(fn (Collection $signals): int => $signals->count());

        $renewalFailedCount = max(
            (int) $warningCounts->get('renewal_failed', 0),
            (int) $activeSignals->where('status', 'renewal_failed')->pluck('incident_key')->unique()->count(),
        );
        $dnsDriftCount = (int) $dedupedSignals->where('status', 'dns_drift_detected')->pluck('incident_key')->unique()->count();
        $fallbackCount = (int) $dedupedSignals->where('status', 'identity_fallback_restored')->pluck('incident_key')->unique()->count();
        $totalAttention = (int) ($warningIncidentKeys->count() + $dedupedSignals->pluck('incident_key')->unique()->count());

        return [
            'needs_attention' => $totalAttention,
            'total_attention' => $totalAttention,
            'renewal_failed' => $renewalFailedCount,
            'dns_drift_detected' => $dnsDriftCount,
            'fallback_serving' => $fallbackCount,
            'notification_signals' => $this->notificationSignalBreakdown($dedupedSignalCounts),
        ];
    }

    /**
     * @param  Collection<int, NotificationOutbox>  $signals
     * @return Collection<int, array{event_key:string,status:string,incident_key:string}>
     */
    protected function normalizeActiveSignalEntries(Collection $signals): Collection
    {
        $orderManagedDomainMap = ManagedDomainOrder::query()
            ->whereIn('id', $signals->where('target_type', ManagedDomainOrder::class)->pluck('target_id')->all())
            ->pluck('managed_domain_id', 'id');

        return $signals
            ->map(function (NotificationOutbox $signal) use ($orderManagedDomainMap): ?array {
                $status = $this->notificationEventStatus($signal->event_key);

                if ($status === null) {
                    return null;
                }

                $managedDomainId = match ($signal->target_type) {
                    ManagedDomain::class => $signal->target_id,
                    ManagedDomainOrder::class => $orderManagedDomainMap->get($signal->target_id),
                    default => null,
                };

                if ($managedDomainId === null) {
                    return null;
                }

                return [
                    'event_key' => $signal->event_key,
                    'status' => $status,
                    'incident_key' => $this->domainSignalKey((int) $managedDomainId, $status),
                ];
            })
            ->filter()
            ->values();
    }

    protected function notificationEventStatus(string $eventKey): ?string
    {
        return match ($eventKey) {
            NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => 'pending_review',
            NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => 'expiring_soon',
            NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => 'renewal_failed',
            NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => 'dns_drift_detected',
            NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => 'identity_fallback_restored',
            default => null,
        };
    }

    protected function domainSignalKey(int $managedDomainId, string $status): string
    {
        return $managedDomainId.':'.$status;
    }

    /**
     * @param  Collection<string, int>  $activeSignalCounts
     * @return array<int, array{label:string,count:int}>
     */
    protected function notificationSignalBreakdown(Collection $activeSignalCounts): array
    {
        $labels = [
            NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => 'Pending review',
            NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => 'Expiring soon',
            NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => 'Renewal failed',
            NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => 'DNS drift detected',
            NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => 'Identity fallback restored',
        ];

        return collect($labels)
            ->map(fn (string $label, string $eventKey): array => [
                'label' => $label,
                'count' => (int) $activeSignalCounts->get($eventKey, 0),
            ])
            ->filter(fn (array $signal): bool => $signal['count'] > 0)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, string>>  $managedDomainWarnings
     * @return array{kind:string,event_key:string,label:string,domain_name:string,description:string,subject:string,queued_at:string}|null
     */
    protected function currentMerchantAlert(array $managedDomainWarnings): ?array
    {
        $currentWarning = collect($managedDomainWarnings)->first();

        if (is_array($currentWarning)) {
            return [
                'kind' => 'warning',
                'event_key' => 'managed_domain_warning',
                'label' => (string) $currentWarning['label'],
                'domain_name' => (string) $currentWarning['domain_name'],
                'description' => (string) $currentWarning['description'],
                'subject' => (string) $currentWarning['label'],
                'queued_at' => 'Not sent yet',
            ];
        }

        $latestNotification = $this->latestActiveMerchantNotification();

        if (! $latestNotification instanceof NotificationOutbox) {
            return null;
        }

        return [
            'kind' => 'notification',
            'event_key' => $latestNotification->event_key,
            'label' => $this->merchantAlertLabel($latestNotification->event_key),
            'domain_name' => (string) data_get($latestNotification->payload_json, 'variables.domain_name', 'Managed domain'),
            'description' => (string) ($latestNotification->body ?: $latestNotification->subject),
            'subject' => (string) $latestNotification->subject,
            'queued_at' => $latestNotification->queued_at?->format('Y-m-d H:i') ?? 'Not available',
        ];
    }

    /**
     * @param  array<int, array<string, string>>  $managedDomainWarnings
     * @return array{kind:string,event_key:string,label:string,domain_name:string,description:string,subject:string,queued_at:string}|null
     */
    protected function latestMerchantNotificationHistory(): ?array
    {
        if ($this->store === null) {
            return null;
        }

        $latestNotification = NotificationOutbox::query()
            ->where('store_id', $this->store->id)
            ->whereIn('event_key', [
                NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW,
                NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
                NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED,
                NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
                NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
            ])
            ->latest('id')
            ->first();

        if ($latestNotification instanceof NotificationOutbox) {
            return [
                'kind' => 'notification',
                'event_key' => $latestNotification->event_key,
                'label' => $this->merchantAlertLabel($latestNotification->event_key),
                'domain_name' => (string) data_get($latestNotification->payload_json, 'variables.domain_name', 'Managed domain'),
                'description' => (string) ($latestNotification->body ?: $latestNotification->subject),
                'subject' => (string) $latestNotification->subject,
                'queued_at' => $latestNotification->queued_at?->format('Y-m-d H:i') ?? 'Not available',
            ];
        }

        return null;
    }

    /**
     * @return Collection<int, NotificationOutbox>
     */
    protected function activeMerchantSignals(): Collection
    {
        $store = $this->currentStoreOrFail();

        return NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->whereIn('event_key', [
                NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW,
                NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
                NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED,
                NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
                NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
            ])
            ->whereIn('status', [
                NotificationOutbox::STATUS_PENDING,
                NotificationOutbox::STATUS_PROCESSING,
            ])
            ->latest('id')
            ->get();
    }

    protected function latestActiveMerchantNotification(): ?NotificationOutbox
    {
        $store = $this->currentStoreOrFail();

        return NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->whereIn('event_key', [
                NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
                NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
            ])
            ->whereIn('status', [
                NotificationOutbox::STATUS_PENDING,
                NotificationOutbox::STATUS_PROCESSING,
            ])
            ->latest('id')
            ->first();
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }

    protected function merchantAlertLabel(string $eventKey): string
    {
        return match ($eventKey) {
            NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => 'Pending review',
            NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => 'Expiring soon',
            NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => 'Renewal failed',
            NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => 'DNS drift detected',
            NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => 'Identity fallback restored',
            default => 'Domain alert',
        };
    }

    protected function managedDomainWarningState(ManagedDomain $managedDomain, ?ManagedDomainBillingCycle $billingCycle, ?ManagedDomainOrder $latestOrder): ?string
    {
        if (in_array($managedDomain->expiry_status, ['redemption', 'redemption_period'], true) || in_array($managedDomain->lifecycle_status, ['redemption', 'redemption_period'], true)) {
            return 'redemption';
        }

        if (in_array($managedDomain->expiry_status, ['grace_period'], true) || $managedDomain->lifecycle_status === 'grace_period') {
            return 'grace_period';
        }

        if (in_array($managedDomain->expiry_status, ['expiring_soon'], true) || $managedDomain->lifecycle_status === 'expiring_soon') {
            return 'expiring_soon';
        }

        if ($managedDomain->lifecycle_status === 'renewal_failed') {
            return 'renewal_failed';
        }

        if ($managedDomain->lifecycle_status === 'renewal_due') {
            return 'renewal_due';
        }

        if ($this->isRenewalFailed($managedDomain, $latestOrder)) {
            return 'renewal_failed';
        }

        if ($this->isRenewalDue($billingCycle, $latestOrder)) {
            return 'renewal_due';
        }

        return null;
    }

    protected function managedDomainWarningLabel(string $warningState): string
    {
        return match ($warningState) {
            'expiring_soon' => 'Expiring soon',
            'renewal_due' => 'Renewal due',
            'renewal_failed' => 'Renewal failed',
            'grace_period' => 'Grace period',
            'redemption' => 'Redemption',
            default => 'Unknown',
        };
    }

    protected function managedDomainWarningDescription(string $warningState, ManagedDomain $managedDomain, ?ManagedDomainBillingCycle $billingCycle): string
    {
        return match ($warningState) {
            'expiring_soon' => 'This managed domain is nearing its expiry window and should be reviewed soon.',
            'renewal_due' => $billingCycle?->renewal_due_at
                ? 'Renewal is due by '.$billingCycle->renewal_due_at->format('Y-m-d H:i').' to avoid service interruption.'
                : 'Renewal is due and waiting on a follow-up action.',
            'renewal_failed' => 'A renewal attempt failed and needs attention before the domain can continue its lifecycle safely.',
            'grace_period' => 'The domain is still recoverable during the grace period, but it needs attention now.',
            'redemption' => 'The domain is in redemption and may require registrar recovery steps.',
            default => '',
        };
    }

    protected function managedDomainWarningPriority(string $warningState): int
    {
        return match ($warningState) {
            'renewal_failed' => 0,
            'redemption' => 1,
            'grace_period' => 2,
            'renewal_due' => 3,
            'expiring_soon' => 4,
            default => 99,
        };
    }

    protected function isRenewalDue(?ManagedDomainBillingCycle $billingCycle, ?ManagedDomainOrder $latestOrder): bool
    {
        if ($billingCycle instanceof ManagedDomainBillingCycle) {
            if ($billingCycle->renewal_due_at !== null && in_array($billingCycle->billing_status, ['open', 'pending'], true)) {
                return true;
            }
        }

        if (! $latestOrder instanceof ManagedDomainOrder) {
            return false;
        }

        return $latestOrder->order_type === 'renewal'
            && in_array($latestOrder->payment_status, ['awaiting_payment', 'failed'], true);
    }

    protected function isRenewalFailed(ManagedDomain $managedDomain, ?ManagedDomainOrder $latestOrder): bool
    {
        if ($managedDomain->lifecycle_status === 'renewal_failed') {
            return true;
        }

        if (
            $managedDomain->last_renewal_failed_at !== null
            && (
                $managedDomain->last_renewed_at === null
                || $managedDomain->last_renewed_at->lt($managedDomain->last_renewal_failed_at)
            )
        ) {
            return true;
        }

        return $latestOrder instanceof ManagedDomainOrder
            && $latestOrder->order_type === 'renewal'
            && in_array($latestOrder->order_status, ['failed', 'expired'], true);
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function managedDomainPrimaryAction(string $warningState, ?ManagedDomainOrder $latestOrder, string $managedDomainUrl): array
    {
        if (
            $warningState === 'renewal_due'
            && $latestOrder instanceof ManagedDomainOrder
            && $latestOrder->order_type === 'renewal'
            && $latestOrder->payment_status === 'awaiting_payment'
            && filled($latestOrder->payment_link_url)
        ) {
            return ['Renew now', (string) $latestOrder->payment_link_url];
        }

        if ($warningState === 'renewal_due') {
            return ['Open managed domain', $managedDomainUrl];
        }

        return ['View issue', $managedDomainUrl];
    }
}
