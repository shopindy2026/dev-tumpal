<?php

namespace App\Jobs;

use App\Services\ManagedDomainLifecycleSyncService;
use App\Services\ManagedDomainStatusSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncManagedDomainStatusJob implements ShouldQueue
{
    use Queueable;

    public function __construct() {}

    public function handle(
        ManagedDomainStatusSyncService $managedDomainStatusSyncService,
        ManagedDomainLifecycleSyncService $managedDomainLifecycleSyncService,
    ): void {
        $managedDomainStatusSyncService->syncPending();
        $managedDomainLifecycleSyncService->syncLifecycleStatuses();
    }
}
