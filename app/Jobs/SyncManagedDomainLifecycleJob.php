<?php

namespace App\Jobs;

use App\Services\ManagedDomainLifecycleSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncManagedDomainLifecycleJob implements ShouldQueue
{
    use Queueable;

    public function __construct() {}

    public function handle(ManagedDomainLifecycleSyncService $managedDomainLifecycleSyncService): void
    {
        $managedDomainLifecycleSyncService->syncLifecycleStatuses();
    }
}
