<?php

use App\Models\Store;
use App\Services\DomainOperationsService;
use App\Services\EnterpriseShipmentSyncDispatcher;
use App\Services\ManagedDomainLifecycleSyncService;
use App\Services\ManagedDomainStatusSyncService;
use App\Services\MerchantBillingSchedulerService;
use App\Services\PendingMerchantRegistrationService;
use App\Services\ProcessNotificationOutboxService;
use App\Services\StoreHandlePolicy;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Console\Command\Command;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('shipping:sync-enterprise-shipments', function (EnterpriseShipmentSyncDispatcher $dispatcher): void {
    $this->info(sprintf('Dispatched %d Enterprise shipment synchronization jobs.', $dispatcher->dispatchActive()));
})->purpose('Reconcile active Enterprise delivery shipments and AWB tracking.');

Artisan::command('merchant-registration:prune-pending', function (PendingMerchantRegistrationService $service): void {
    $this->info(sprintf('Deleted %d expired pending merchant registrations.', $service->pruneExpired()));
})->purpose('Delete expired temporary merchant registration records.');

Artisan::command('stores:audit-reserved-handles', function (StoreHandlePolicy $policy): int {
    $matches = Store::query()
        ->select(['id', 'name', 'handle'])
        ->orderBy('id')
        ->cursor()
        ->filter(fn (Store $store): bool => $policy->isReserved((string) $store->handle))
        ->map(fn (Store $store): array => [
            (string) $store->id,
            (string) $store->name,
            (string) $store->handle,
        ])
        ->values()
        ->all();

    if ($matches === []) {
        $this->info('No stores use reserved handles.');

        return Command::SUCCESS;
    }

    $this->warn(sprintf('Found %d stores using reserved handles. No records were changed.', count($matches)));
    $this->table(['Store ID', 'Store name', 'Handle'], $matches);

    return Command::FAILURE;
})->purpose('Report existing stores whose handles conflict with protected names.');

Artisan::command('billing:generate-recurring-invoices', function (MerchantBillingSchedulerService $merchantBillingSchedulerService): void {
    $result = $merchantBillingSchedulerService->generateRecurringInvoices();

    $this->info(sprintf(
        'Processed %d stores and ensured billing links for %d recurring invoices.',
        $result['stores_processed'],
        $result['invoices_linked'],
    ));
})->purpose('Generate scheduled recurring billing invoices and ensure stable payment links.');

Artisan::command('billing:recalculate-lifecycle', function (MerchantBillingSchedulerService $merchantBillingSchedulerService): void {
    $result = $merchantBillingSchedulerService->recalculateLifecycle();

    $this->info(sprintf(
        'Recalculated billing lifecycle state for %d stores.',
        $result['stores_processed'],
    ));
})->purpose('Recalculate merchant billing overdue, grace, and block lifecycle state.');

Artisan::command('billing:enqueue-reminders', function (MerchantBillingSchedulerService $merchantBillingSchedulerService): void {
    $result = $merchantBillingSchedulerService->enqueueReminders();

    $this->info(sprintf(
        'Processed %d stores and enqueued %d billing reminder notifications.',
        $result['stores_processed'],
        $result['reminders_enqueued'],
    ));
})->purpose('Enqueue merchant billing invoice-created and reminder outbox entries.');

Artisan::command('notifications:dispatch-pending', function (ProcessNotificationOutboxService $processNotificationOutboxService): void {
    $dispatched = $processNotificationOutboxService->dispatchPending();

    $this->info(sprintf(
        'Dispatched %d queued notification outbox jobs.',
        $dispatched,
    ));
})->purpose('Dispatch queued notification outbox rows for email and WhatsApp delivery processing.');

Artisan::command('domains:sync-managed-statuses', function (
    ManagedDomainStatusSyncService $managedDomainStatusSyncService,
    ManagedDomainLifecycleSyncService $managedDomainLifecycleSyncService,
): void {
    $pendingCount = $managedDomainStatusSyncService->syncPending();
    $lifecycleCount = $managedDomainLifecycleSyncService->syncLifecycleStatuses();

    $this->info(sprintf(
        'Synced %d pending managed domains and reconciled %d post-activation managed domains.',
        $pendingCount,
        $lifecycleCount,
    ));
})->purpose('Poll the registrar for managed-domain lifecycle updates.');

Artisan::command('domains:sync-managed-lifecycles', function (ManagedDomainLifecycleSyncService $managedDomainLifecycleSyncService): void {
    $count = $managedDomainLifecycleSyncService->syncLifecycleStatuses();

    $this->info(sprintf('Reconciled %d managed domains with registrar lifecycle state.', $count));
})->purpose('Reconcile post-activation managed-domain lifecycle state and storefront readiness.');

Artisan::command('domains:sync-managed-renewals', function (ManagedDomainLifecycleSyncService $managedDomainLifecycleSyncService): void {
    $count = $managedDomainLifecycleSyncService->syncRenewalStatuses();

    $this->info(sprintf('Synced renewal and expiry status for %d managed domains.', $count));
})->purpose('Refresh managed-domain expiry and renewal scheduling metadata.');

Artisan::command('domains:dispatch-managed-readiness-checks', function (DomainOperationsService $domainOperationsService): void {
    $dispatched = $domainOperationsService->dispatchManagedReadinessChecks();

    $this->info(sprintf('Dispatched %d managed-domain readiness verification jobs.', $dispatched));
})->purpose('Dispatch recurring managed-domain readiness verification jobs.');

Artisan::command('domains:dispatch-external-readiness-checks', function (DomainOperationsService $domainOperationsService): void {
    $dispatched = $domainOperationsService->dispatchExternalReadinessChecks();

    $this->info(sprintf('Dispatched %d external-domain readiness verification jobs.', $dispatched));
})->purpose('Dispatch recurring external-domain readiness verification jobs.');

Schedule::command('domains:sync-managed-statuses')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('domains:sync-managed-renewals')
    ->dailyAt('01:00')
    ->withoutOverlapping();

Schedule::command('domains:dispatch-managed-readiness-checks')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('domains:dispatch-external-readiness-checks')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('shipping:sync-enterprise-shipments')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('merchant-registration:prune-pending')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();
