<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainBillingCycle;
use App\Models\ManagedDomainOrder;
use App\Models\NotificationOutbox;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Services\CreateManagedDomainOrderPaymentLinkService;
use App\Services\CreateManagedDomainRenewalOrderService;
use App\Services\DomainOperationsService;
use App\Services\EnsureStoreNotificationDefaultsService;
use App\Services\ManagedDomainDnsMutationGuardService;
use App\Services\ManagedDomainDnsService;
use App\Services\ManagedDomainInfrastructureSettingsService;
use App\Services\ToggleManagedDomainAutoRenewService;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class ManagedDomainDetail extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settings/domains/managed/{managedDomain}';

    protected string $view = 'filament.pages.managed-domain-detail';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?ManagedDomain $managedDomainRecord = null;

    /**
     * @var array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}
     */
    public array $dnsEditorForm = [];

    public bool $acknowledgeDnsRisk = false;

    public ?int $pendingDnsDeleteLine = null;

    public bool $acknowledgeDnsDeleteRisk = false;

    public function mount(string $managedDomain): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->managedDomainRecord = ManagedDomain::query()
            ->where('store_id', $this->store->id)
            ->whereKey($managedDomain)
            ->firstOrFail();

        $this->resetDnsEditorForm();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Purchased domain';
    }

    public function getSubheading(): ?string
    {
        return 'Track lifecycle, renewal, recovery, and ownership context for your Shopindy-managed domain.';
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
        $managedDomain = $this->currentManagedDomainOrFail();
        $latestOrder = ManagedDomainOrder::query()->where('managed_domain_id', $managedDomain->id)->latest()->first();
        $latestBillingCycle = ManagedDomainBillingCycle::query()->where('managed_domain_id', $managedDomain->id)->latest()->first();
        $recentEvents = $managedDomain->events()->latest('occurred_at')->limit(5)->get();
        $storefrontDomain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('managed_domain_id', $managedDomain->id)
            ->first();

        return [
            'store' => $store,
            'managedDomain' => $managedDomain,
            'latestOrder' => $latestOrder,
            'latestBillingCycle' => $latestBillingCycle,
            'recentEvents' => $recentEvents,
            'storefrontDomain' => $storefrontDomain,
            'lifecycleLabel' => $this->lifecycleLabel($managedDomain?->lifecycle_status),
            'lifecycleColor' => $this->lifecycleColor($managedDomain?->lifecycle_status),
            'expiryLabel' => $this->expiryLabel($managedDomain?->expiry_status),
            'expiryColor' => $this->expiryColor($managedDomain?->expiry_status),
            'renewalContext' => $this->renewalContext($managedDomain, $latestBillingCycle, $latestOrder),
            'ownershipContext' => $this->ownershipContext($managedDomain),
            'billingContext' => $this->billingContext($latestBillingCycle, $latestOrder),
            'dnsOperationsContext' => $this->dnsOperationsContext($managedDomain, $storefrontDomain),
            'alertContext' => $this->alertContext($managedDomain, $latestBillingCycle, $latestOrder),
        ];
    }

    public function saveDnsRecord(): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        $this->resetErrorBag();

        try {
            app(ManagedDomainDnsService::class)->saveRecord(
                managedDomain: $managedDomain,
                input: $this->dnsEditorForm,
                actor: auth()->user(),
                acknowledgeStorefrontRisk: $this->acknowledgeDnsRisk,
            );

            $this->resetDnsEditorForm();

            Notification::make()
                ->success()
                ->title('DNS record saved.')
                ->send();
        } catch (ValidationException $exception) {
            $this->setFormValidationErrors($exception);
        } catch (DomainException $exception) {
            $this->addError('acknowledgeDnsRisk', $exception->getMessage());
        } catch (Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('Unable to save this DNS record right now.')
                ->body('Try again in a moment or contact support if the problem continues.')
                ->send();
        }
    }

    public function editDnsRecord(int $line): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        $record = app(ManagedDomainDnsService::class)->recordForForm($managedDomain, $line);

        if ($record === null) {
            Notification::make()
                ->danger()
                ->title('DNS record not found.')
                ->send();

            return;
        }

        $this->dnsEditorForm = $record;
        $this->acknowledgeDnsRisk = false;
        $this->acknowledgeDnsDeleteRisk = false;
        $this->pendingDnsDeleteLine = null;
    }

    public function requestDeleteDnsRecord(int $line): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        $record = app(ManagedDomainDnsService::class)->recordForForm($managedDomain, $line);

        if ($record === null) {
            Notification::make()
                ->danger()
                ->title('DNS record not found.')
                ->send();

            return;
        }

        if (app(ManagedDomainDnsMutationGuardService::class)->requiresStorefrontAcknowledgement($managedDomain, $record)) {
            $this->pendingDnsDeleteLine = $line;
            $this->acknowledgeDnsDeleteRisk = false;

            Notification::make()
                ->warning()
                ->title('Storefront-critical DNS record selected.')
                ->body('Confirm the warning below before deleting this record.')
                ->send();

            return;
        }

        $this->deleteDnsRecord($line, false);
    }

    public function confirmDeleteDnsRecord(): void
    {
        if ($this->pendingDnsDeleteLine === null) {
            return;
        }

        $this->deleteDnsRecord($this->pendingDnsDeleteLine, $this->acknowledgeDnsDeleteRisk);
    }

    public function cancelDeleteDnsRecord(): void
    {
        $this->pendingDnsDeleteLine = null;
        $this->acknowledgeDnsDeleteRisk = false;
    }

    public function resetStorefrontDnsDefaults(): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        try {
            app(ManagedDomainDnsService::class)->resetStorefrontDefaults($managedDomain, auth()->user());
            $this->resetDnsEditorForm();

            Notification::make()
                ->success()
                ->title('Shopindy storefront defaults reapplied.')
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('Unable to reset storefront defaults right now.')
                ->body('Try again in a moment or contact support if the problem continues.')
                ->send();
        }
    }

    public function clearDnsEditorForm(): void
    {
        $this->resetDnsEditorForm();
    }

    public function toggleAutoRenew(): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        try {
            $this->managedDomainRecord = app(ToggleManagedDomainAutoRenewService::class)
                ->toggle($managedDomain, ! $managedDomain->auto_renew_enabled);

            Notification::make()
                ->success()
                ->title($this->managedDomainRecord->auto_renew_enabled ? 'Auto-renew enabled.' : 'Auto-renew disabled.')
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('Unable to update auto-renew right now.')
                ->body('Try again in a moment or contact support if the problem continues.')
                ->send();
        }
    }

    public function startRenewal(): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        if (! $this->canStartRenewal($managedDomain)) {
            Notification::make()
                ->danger()
                ->title('Renewal is not available right now.')
                ->body('This domain is not in an eligible lifecycle state for a renewal payment link.')
                ->send();

            return;
        }

        try {
            $billingCycle = ManagedDomainBillingCycle::query()
                ->where('managed_domain_id', $managedDomain->id)
                ->latest()
                ->first();

            $order = app(CreateManagedDomainRenewalOrderService::class)->createPriced(
                managedDomain: $managedDomain,
                orderType: 'renewal',
                dueAt: $billingCycle?->renewal_due_at,
            );

            $order = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);
            $this->refreshManagedDomainRecord();

            $this->redirect(url('/admin/settings/domains/managed/'.$managedDomain->id.'?pay='.urlencode((string) $order->payment_link_url)), navigate: true);
        } catch (Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('Unable to start renewal right now.')
                ->body('Check the platform managed-domain pricing settings or try again in a moment.')
                ->send();
        }
    }

    public function startRestore(): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        if (! $this->showRestoreDomain($managedDomain)) {
            Notification::make()
                ->danger()
                ->title('Restore is not available right now.')
                ->body('This domain is not currently in a redemption window.')
                ->send();

            return;
        }

        try {
            $order = app(CreateManagedDomainRenewalOrderService::class)->createPriced(
                managedDomain: $managedDomain,
                orderType: 'restore',
            );

            $order = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);
            $this->refreshManagedDomainRecord();

            $this->redirect(url('/admin/settings/domains/managed/'.$managedDomain->id.'?pay='.urlencode((string) $order->payment_link_url)), navigate: true);
        } catch (Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('Unable to start restore right now.')
                ->body('Check the platform managed-domain pricing settings or try again in a moment.')
                ->send();
        }
    }

    public function queueReadinessRecheck(): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        if (! app(DomainOperationsService::class)->dispatchManagedReadinessCheck($managedDomain)) {
            Notification::make()
                ->danger()
                ->title('This domain cannot be rechecked right now.')
                ->body('Make sure the registrar lifecycle is active enough for storefront readiness verification.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Managed-domain readiness recheck queued.')
            ->send();
    }

    public function queueDnsReprovision(): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        if (! app(DomainOperationsService::class)->dispatchManagedDnsProvisioning($managedDomain)) {
            Notification::make()
                ->danger()
                ->title('This domain cannot be reprovisioned right now.')
                ->body('DNS reprovisioning is only available before the managed domain is fully storefront-ready.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Managed-domain DNS reprovision queued.')
            ->send();
    }

    protected function lifecycleLabel(?string $status): string
    {
        return match ($status) {
            'pending_payment' => 'Awaiting payment',
            'pending_registration' => 'Provisioning',
            'pending_documents' => 'Needs documents',
            'pending_review' => 'Pending review',
            'active' => 'Active',
            'expiring_soon' => 'Expiring soon',
            'renewal_due' => 'Renewal due',
            'renewal_failed' => 'Renewal failed',
            'grace_period' => 'Grace period',
            'redemption' => 'Redemption',
            'redemption_period' => 'Redemption',
            'failed' => 'Failed',
            default => 'Unknown',
        };
    }

    protected function lifecycleColor(?string $status): string
    {
        return match ($status) {
            'active' => 'success',
            'expiring_soon', 'renewal_due', 'grace_period', 'pending_payment', 'pending_registration', 'pending_documents', 'pending_review' => 'warning',
            'renewal_failed', 'redemption', 'redemption_period', 'failed' => 'danger',
            default => 'gray',
        };
    }

    protected function expiryLabel(?string $status): string
    {
        return match ($status) {
            'active' => 'Active',
            'expiring_soon' => 'Expiring soon',
            'grace_period' => 'Grace period',
            'redemption' => 'Redemption',
            'redemption_period' => 'Redemption',
            'expired' => 'Expired',
            default => 'Unknown',
        };
    }

    protected function expiryColor(?string $status): string
    {
        return match ($status) {
            'active' => 'success',
            'expiring_soon', 'grace_period' => 'warning',
            'redemption', 'redemption_period', 'expired' => 'danger',
            default => 'gray',
        };
    }

    /**
     * @return array<string, bool|string>
     */
    protected function renewalContext(?ManagedDomain $managedDomain, ?ManagedDomainBillingCycle $billingCycle, ?ManagedDomainOrder $latestOrder): array
    {
        return [
            'renewal_due_at' => $billingCycle?->renewal_due_at?->format('Y-m-d H:i') ?? 'Not scheduled',
            'period_end_at' => $billingCycle?->period_end_at?->format('Y-m-d H:i') ?? 'Not scheduled',
            'grace_period_ends_at' => $managedDomain?->grace_period_ends_at?->format('Y-m-d H:i') ?? 'Not set',
            'redemption_ends_at' => $managedDomain?->redemption_ends_at?->format('Y-m-d H:i') ?? 'Not set',
            'last_renewed_at' => $managedDomain?->last_renewed_at?->format('Y-m-d H:i') ?? 'Not yet renewed',
            'last_renewal_failed_at' => $managedDomain?->last_renewal_failed_at?->format('Y-m-d H:i') ?? 'No renewal failure recorded',
            'auto_renew_label' => $managedDomain?->auto_renew_enabled ? 'Enabled' : 'Disabled',
            'auto_renew_action_label' => $managedDomain?->auto_renew_enabled ? 'Turn off auto-renew' : 'Turn on auto-renew',
            'next_action' => $this->renewalNextAction($managedDomain, $billingCycle, $latestOrder),
            'show_renew_now' => $this->canStartRenewal($managedDomain),
            'renew_now_href' => $this->orderActionHref($latestOrder, 'renewal'),
            'retry_renewal_href' => $this->retryRenewalHref($managedDomain, $latestOrder),
            'show_retry_renewal' => $this->showRetryRenewal($managedDomain, $latestOrder),
            'restore_domain_href' => $this->orderActionHref($latestOrder, 'restore'),
            'show_restore_domain' => $this->showRestoreDomain($managedDomain),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function billingContext(?ManagedDomainBillingCycle $billingCycle, ?ManagedDomainOrder $latestOrder): array
    {
        return [
            'billing_status' => $billingCycle?->billing_status ?? 'No billing cycle yet',
            'reminder_status' => $billingCycle?->reminder_status ?? 'No reminder yet',
            'retry_count' => (string) ($billingCycle?->retry_count ?? 0),
            'order_type' => $latestOrder?->order_type ?? 'No order yet',
            'order_status' => $latestOrder?->order_status ?? 'No order yet',
            'payment_status' => $latestOrder?->payment_status ?? 'No payment yet',
            'amount' => $latestOrder instanceof ManagedDomainOrder ? $latestOrder->currency.' '.number_format((int) $latestOrder->amount) : 'Not available',
            'due_at' => $latestOrder?->due_at?->format('Y-m-d H:i') ?? 'Not set',
            'completed_at' => $latestOrder?->completed_at?->format('Y-m-d H:i') ?? 'Not completed',
        ];
    }

    /**
     * @return array<string, bool|string>
     */
    protected function ownershipContext(?ManagedDomain $managedDomain): array
    {
        if (! $managedDomain instanceof ManagedDomain) {
            return [];
        }

        return [
            'registrar_provider' => $managedDomain->registrar_provider ?: 'Not connected',
            'registrar_domain_id' => filled($managedDomain->registrar_domain_id) ? (string) $managedDomain->registrar_domain_id : 'Not connected yet',
            'privacy' => $managedDomain->privacy_enabled ? 'Enabled' : 'Disabled',
            'ownership_note' => $this->ownershipNote($managedDomain),
        ];
    }

    protected function renewalNextAction(?ManagedDomain $managedDomain, ?ManagedDomainBillingCycle $billingCycle, ?ManagedDomainOrder $latestOrder): string
    {
        if ($latestOrder instanceof ManagedDomainOrder && filled($latestOrder->payment_link_url) && $latestOrder->order_type === 'renewal') {
            return 'Open the renewal payment link to keep the domain active.';
        }

        if ($this->hasCurrentRenewalFailure($managedDomain, $latestOrder)) {
            return 'Review the failed renewal and resolve the registrar issue before retrying.';
        }

        if ($billingCycle?->renewal_due_at !== null) {
            return 'Review the renewal timing and check for an open payment request.';
        }

        return 'Monitor the registrar status and prepare the next renewal before expiry.';
    }

    protected function ownershipNote(ManagedDomain $managedDomain): string
    {
        if (in_array($managedDomain->lifecycle_status, ['grace_period', 'redemption', 'redemption_period'], true)) {
            return 'This registrar record is in a recovery window and is kept visible for support follow-up.';
        }

        return 'This registrar record is kept visible for support follow-up and storefront routing.';
    }

    protected function showRetryRenewal(?ManagedDomain $managedDomain, ?ManagedDomainOrder $latestOrder): bool
    {
        return $this->hasCurrentRenewalFailure($managedDomain, $latestOrder)
            || (
                $latestOrder instanceof ManagedDomainOrder
                && $latestOrder->order_type === 'renewal'
                && $latestOrder->payment_status === 'awaiting_payment'
            );
    }

    protected function retryRenewalHref(?ManagedDomain $managedDomain, ?ManagedDomainOrder $latestOrder): ?string
    {
        if (! $this->showRetryRenewal($managedDomain, $latestOrder)) {
            return null;
        }

        return $this->orderActionHref($latestOrder, 'renewal');
    }

    protected function showRestoreDomain(?ManagedDomain $managedDomain): bool
    {
        return in_array($managedDomain?->lifecycle_status, ['redemption', 'redemption_period'], true);
    }

    protected function canStartRenewal(?ManagedDomain $managedDomain): bool
    {
        if (! $managedDomain instanceof ManagedDomain) {
            return false;
        }

        return in_array($managedDomain->lifecycle_status, ['active', 'expiring_soon', 'renewal_due', 'renewal_failed', 'grace_period'], true);
    }

    protected function orderActionHref(?ManagedDomainOrder $latestOrder, string $orderType): ?string
    {
        if (
            ! $latestOrder instanceof ManagedDomainOrder
            || $latestOrder->order_type !== $orderType
            || $latestOrder->payment_status !== 'awaiting_payment'
            || ! filled($latestOrder->payment_link_url)
        ) {
            return null;
        }

        return (string) $latestOrder->payment_link_url;
    }

    protected function hasCurrentRenewalFailure(?ManagedDomain $managedDomain, ?ManagedDomainOrder $latestOrder): bool
    {
        if (! $managedDomain instanceof ManagedDomain) {
            return false;
        }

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

    /**
     * @return array{
     *   records:list<array{type:string,host:string,value:string,note:string}>,
     *   readiness_label:string,
     *   readiness_color:string,
     *   readiness_note:string,
     *   last_checked:string,
     *   storefront_hostname:string,
     *   can_recheck:bool,
     *   can_reprovision:bool
     * }
     */
    protected function dnsOperationsContext(?ManagedDomain $managedDomain, ?StoreDomain $storefrontDomain): array
    {
        $infrastructure = app(ManagedDomainInfrastructureSettingsService::class);
        $operations = app(DomainOperationsService::class);
        $records = [];

        foreach ($infrastructure->apexIpv4Targets() as $ipAddress) {
            $records[] = [
                'type' => 'A',
                'host' => '@',
                'value' => $ipAddress,
                'note' => 'Apex/root storefront host target.',
            ];
        }

        foreach ($infrastructure->apexIpv6Targets() as $ipAddress) {
            $records[] = [
                'type' => 'AAAA',
                'host' => '@',
                'value' => $ipAddress,
                'note' => 'Optional IPv6 apex target.',
            ];
        }

        $storefrontHostname = $infrastructure->storefrontHostname();

        if ($storefrontHostname !== '') {
            $records[] = [
                'type' => 'CNAME',
                'host' => 'www',
                'value' => $storefrontHostname,
                'note' => 'Companion host target used for www storefront traffic.',
            ];
        }

        $readinessStatus = $this->managedDomainReadinessLabel($managedDomain, $storefrontDomain);
        $dnsEditorContext = $managedDomain instanceof ManagedDomain
            ? app(ManagedDomainDnsService::class)->editorContext($managedDomain)
            : ['available' => false, 'unavailable_reason' => null, 'records' => [], 'storefront_defaults' => []];

        return [
            'expected_records' => $records,
            'readiness_label' => $readinessStatus['label'],
            'readiness_color' => $readinessStatus['color'],
            'readiness_note' => $managedDomain?->failure_reason
                ?: ($managedDomain?->is_storefront_ready
                    ? 'This managed domain is storefront-ready and linked into the routing layer.'
                    : 'Use the actions below to re-run readiness checks or reprovision DNS when the registrar side is already active.'),
            'last_checked' => $managedDomain?->last_synced_at?->format('Y-m-d H:i') ?? 'Not checked yet',
            'storefront_hostname' => $storefrontHostname !== '' ? $storefrontHostname : 'Not configured yet',
            'can_recheck' => $managedDomain instanceof ManagedDomain && $operations->canDispatchManagedReadinessCheck($managedDomain),
            'can_reprovision' => $managedDomain instanceof ManagedDomain && $operations->canDispatchManagedDnsProvisioning($managedDomain),
            'dns_editor_available' => (bool) ($dnsEditorContext['available'] ?? false),
            'dns_editor_unavailable_reason' => $dnsEditorContext['unavailable_reason'] ?? null,
            'dns_records' => $dnsEditorContext['records'] ?? [],
            'storefront_defaults' => $dnsEditorContext['storefront_defaults'] ?? [],
        ];
    }

    /**
     * @return array{state_label:string,state_color:string,state_description:string,lifecycle_notifications:string,dns_notifications:string,last_notification_present:bool,last_notification_status_label:string,last_notification_label:string,last_notification_subject:string,last_notification_body:string,last_notification_at:string}
     */
    protected function alertContext(?ManagedDomain $managedDomain, ?ManagedDomainBillingCycle $latestBillingCycle, ?ManagedDomainOrder $latestOrder): array
    {
        if (! $managedDomain instanceof ManagedDomain) {
            return [
                'state_label' => 'Unknown',
                'state_color' => 'gray',
                'state_description' => 'No managed domain is loaded yet.',
                'lifecycle_notifications' => 'Lifecycle alerts unavailable',
                'dns_notifications' => 'DNS alerts unavailable',
                'last_notification_present' => false,
                'last_notification_status_label' => 'No history',
                'last_notification_label' => 'No notifications sent yet',
                'last_notification_subject' => 'No merchant notification has been sent yet.',
                'last_notification_body' => 'No merchant notification has been sent yet.',
                'last_notification_at' => 'Not available',
            ];
        }

        $notificationSettings = $managedDomain->store?->notificationSettings
            ?: app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($managedDomain->store);
        $warningState = $this->managedDomainWarningState($managedDomain, $latestBillingCycle, $latestOrder);
        $warningNotificationState = $warningState !== null
            ? [
                'label' => $this->managedDomainWarningLabel($warningState),
                'color' => $warningState === 'renewal_failed' ? 'danger' : 'warning',
                'description' => $this->managedDomainWarningDescription($warningState, $managedDomain, $latestBillingCycle),
            ]
            : null;
        $latestActiveNotification = $this->latestActiveMerchantNotification($managedDomain);
        $latestSentNotification = $this->latestSentMerchantNotification($managedDomain);
        $notificationState = $this->managedDomainNotificationState($latestActiveNotification);
        $currentState = $warningNotificationState ?? $notificationState;

        return [
            'state_label' => $currentState !== null ? $currentState['label'] : 'No active alert',
            'state_color' => $currentState !== null ? $currentState['color'] : 'success',
            'state_description' => $currentState !== null
                ? $currentState['description']
                : 'This managed domain is not currently in a warning state.',
            'lifecycle_notifications' => (bool) ($notificationSettings?->merchant_domain_lifecycle_email_enabled ?? true) ? 'Lifecycle alerts enabled' : 'Lifecycle alerts disabled',
            'dns_notifications' => (bool) ($notificationSettings?->merchant_domain_dns_email_enabled ?? true) ? 'DNS alerts enabled' : 'DNS alerts disabled',
            'last_notification_present' => is_array($latestSentNotification),
            'last_notification_status_label' => $latestSentNotification['status_label'] ?? 'No sent notifications',
            'last_notification_label' => $latestSentNotification['label'] ?? 'No notifications sent yet',
            'last_notification_subject' => $latestSentNotification['subject'] ?? 'No merchant notification has been sent yet.',
            'last_notification_body' => $latestSentNotification['description'] ?? 'No merchant notification has been sent yet.',
            'last_notification_at' => $latestSentNotification['sent_at'] ?? 'Not available',
        ];
    }

    protected function managedDomainWarningState(
        ManagedDomain $managedDomain,
        ?ManagedDomainBillingCycle $billingCycle,
        ?ManagedDomainOrder $latestOrder,
    ): ?string {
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

        if ($this->hasCurrentRenewalFailure($managedDomain, $latestOrder)) {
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

    /**
     * @return array{kind:string,event_key:string,status:string,status_label:string,label:string,domain_name:string,description:string,subject:string,queued_at:string}|null
     */
    protected function latestSentMerchantNotification(?ManagedDomain $managedDomain): ?array
    {
        if (! $managedDomain instanceof ManagedDomain) {
            return null;
        }

        $orderIds = ManagedDomainOrder::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->pluck('id')
            ->all();

        $latestNotification = NotificationOutbox::query()
            ->where('store_id', $managedDomain->store_id)
            ->whereIn('event_key', [
                NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW,
                NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
                NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED,
                NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
                NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
            ])
            ->where('status', NotificationOutbox::STATUS_SENT)
            ->where(function ($query) use ($managedDomain, $orderIds): void {
                $query
                    ->where(function ($managedDomainQuery) use ($managedDomain): void {
                        $managedDomainQuery
                            ->where('target_type', ManagedDomain::class)
                            ->where('target_id', $managedDomain->id);
                    })
                    ->orWhere(function ($orderQuery) use ($orderIds): void {
                        if ($orderIds === []) {
                            $orderQuery->whereRaw('1 = 0');

                            return;
                        }

                        $orderQuery
                            ->where('target_type', ManagedDomainOrder::class)
                            ->whereIn('target_id', $orderIds);
                    });
            })
            ->orderByDesc('sent_at')
            ->latest('id')
            ->first();

        if (! $latestNotification instanceof NotificationOutbox) {
            return null;
        }

        return [
            'kind' => 'notification',
            'event_key' => $latestNotification->event_key,
            'status' => $latestNotification->status,
            'status_label' => $this->notificationStatusLabel($latestNotification->status),
            'label' => $this->merchantAlertLabel($latestNotification->event_key),
            'domain_name' => (string) data_get($latestNotification->payload_json, 'variables.domain_name', $managedDomain->domain_name),
            'description' => (string) ($latestNotification->body ?: $latestNotification->subject),
            'subject' => (string) $latestNotification->subject,
            'sent_at' => $latestNotification->sent_at?->format('Y-m-d H:i') ?? $latestNotification->queued_at?->format('Y-m-d H:i') ?? 'Not available',
        ];
    }

    /**
     * @return array{kind:string,event_key:string,status:string,status_label:string,label:string,domain_name:string,description:string,subject:string,queued_at:string}|null
     */
    protected function latestActiveMerchantNotification(?ManagedDomain $managedDomain): ?array
    {
        if (! $managedDomain instanceof ManagedDomain) {
            return null;
        }

        $orderIds = ManagedDomainOrder::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->pluck('id')
            ->all();

        $latestNotification = NotificationOutbox::query()
            ->where('store_id', $managedDomain->store_id)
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
            ->where(function ($query) use ($managedDomain, $orderIds): void {
                $query
                    ->where(function ($managedDomainQuery) use ($managedDomain): void {
                        $managedDomainQuery
                            ->where('target_type', ManagedDomain::class)
                            ->where('target_id', $managedDomain->id);
                    })
                    ->orWhere(function ($orderQuery) use ($orderIds): void {
                        if ($orderIds === []) {
                            $orderQuery->whereRaw('1 = 0');

                            return;
                        }

                        $orderQuery
                            ->where('target_type', ManagedDomainOrder::class)
                            ->whereIn('target_id', $orderIds);
                    });
            })
            ->latest('id')
            ->first();

        if (! $latestNotification instanceof NotificationOutbox) {
            return null;
        }

        return [
            'kind' => 'notification',
            'event_key' => $latestNotification->event_key,
            'status' => $latestNotification->status,
            'status_label' => $this->notificationStatusLabel($latestNotification->status),
            'label' => $this->merchantAlertLabel($latestNotification->event_key),
            'domain_name' => (string) data_get($latestNotification->payload_json, 'variables.domain_name', $managedDomain->domain_name),
            'description' => (string) ($latestNotification->body ?: $latestNotification->subject),
            'subject' => (string) $latestNotification->subject,
            'queued_at' => $latestNotification->queued_at?->format('Y-m-d H:i') ?? 'Not available',
        ];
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

    protected function notificationStatusLabel(string $status): string
    {
        return match ($status) {
            NotificationOutbox::STATUS_PENDING => 'Pending',
            NotificationOutbox::STATUS_PROCESSING => 'Processing',
            NotificationOutbox::STATUS_SENT => 'Sent',
            NotificationOutbox::STATUS_FAILED => 'Failed',
            NotificationOutbox::STATUS_CANCELLED => 'Cancelled',
            default => 'History',
        };
    }

    /**
     * @param  array{kind:string,event_key:string,label:string,domain_name:string,description:string,subject:string,queued_at:string}|null  $latestNotification
     * @return array{label:string,color:string,description:string}|null
     */
    protected function managedDomainNotificationState(?array $latestNotification): ?array
    {
        if (! is_array($latestNotification)) {
            return null;
        }

        return match ($latestNotification['event_key'] ?? null) {
            NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => [
                'label' => 'Pending review',
                'color' => 'warning',
                'description' => 'This managed domain is waiting on registrar review or merchant follow-up before it can continue provisioning.',
            ],
            NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => [
                'label' => 'Expiring soon',
                'color' => 'warning',
                'description' => 'This managed domain is approaching expiry and needs timely renewal attention.',
            ],
            NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => [
                'label' => 'Renewal failed',
                'color' => 'danger',
                'description' => 'A renewal attempt failed and needs attention before the domain can continue its lifecycle safely.',
            ],
            NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => [
                'label' => 'DNS drift detected',
                'color' => 'warning',
                'description' => 'Storefront DNS records drifted from the managed defaults and should be reviewed.',
            ],
            NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => [
                'label' => 'Identity fallback restored',
                'color' => 'warning',
                'description' => 'The managed domain fell back to the identity domain and needs follow-up before it can become the primary storefront again.',
            ],
            default => null,
        };
    }

    /**
     * @return array{label:string,color:string}
     */
    protected function managedDomainReadinessLabel(?ManagedDomain $managedDomain, ?StoreDomain $storefrontDomain): array
    {
        if (! $managedDomain instanceof ManagedDomain) {
            return ['label' => 'Unknown', 'color' => 'gray'];
        }

        if ($managedDomain->is_storefront_ready) {
            return ['label' => 'Ready', 'color' => 'success'];
        }

        if ($storefrontDomain?->status === StoreDomain::STATUS_PENDING_SSL || str_contains((string) $managedDomain->failure_reason, 'pending_ssl')) {
            return ['label' => 'Pending SSL', 'color' => 'warning'];
        }

        if ($storefrontDomain?->status === StoreDomain::STATUS_FAILED || in_array($managedDomain->lifecycle_status, ['failed', 'renewal_failed'], true)) {
            return ['label' => 'Failed', 'color' => 'danger'];
        }

        return ['label' => 'Pending DNS', 'color' => 'warning'];
    }

    protected function refreshManagedDomainRecord(): void
    {
        $this->managedDomainRecord = $this->currentManagedDomainOrFail()->fresh();
    }

    protected function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }

    protected function currentManagedDomainOrFail(): ManagedDomain
    {
        $store = $this->currentStoreOrFail();

        if (! $this->managedDomainRecord instanceof ManagedDomain) {
            abort(404);
        }

        $managedDomain = ManagedDomain::query()
            ->where('store_id', $store->id)
            ->whereKey($this->managedDomainRecord->id)
            ->firstOrFail();

        $this->managedDomainRecord = $managedDomain;

        return $managedDomain;
    }

    protected function setFormValidationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $targetField = in_array($field, ['line', 'name', 'type', 'value', 'priority', 'weight', 'port', 'target'], true)
                ? 'dnsEditorForm.'.$field
                : $field;

            foreach ($messages as $message) {
                $this->addError($targetField, $message);
            }
        }
    }

    protected function resetDnsEditorForm(): void
    {
        $this->dnsEditorForm = [
            'line' => null,
            'name' => '',
            'type' => 'A',
            'value' => '',
            'priority' => null,
            'weight' => null,
            'port' => null,
            'target' => null,
        ];
        $this->acknowledgeDnsRisk = false;
        $this->pendingDnsDeleteLine = null;
        $this->acknowledgeDnsDeleteRisk = false;
    }

    protected function deleteDnsRecord(int $line, bool $acknowledgeRisk): void
    {
        $managedDomain = $this->currentManagedDomainOrFail();

        try {
            app(ManagedDomainDnsService::class)->deleteRecord(
                managedDomain: $managedDomain,
                line: $line,
                actor: auth()->user(),
                acknowledgeStorefrontRisk: $acknowledgeRisk,
            );

            $this->resetDnsEditorForm();

            Notification::make()
                ->success()
                ->title('DNS record deleted.')
                ->send();
        } catch (DomainException $exception) {
            $this->addError('acknowledgeDnsDeleteRisk', $exception->getMessage());
        } catch (Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('Unable to delete this DNS record right now.')
                ->body('Try again in a moment or contact support if the problem continues.')
                ->send();
        }
    }
}
