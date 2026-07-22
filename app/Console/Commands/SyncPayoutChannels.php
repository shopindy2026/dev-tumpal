<?php

namespace App\Console\Commands;

use App\Services\SyncXenditPayoutChannelsService;
use Illuminate\Console\Command;

class SyncPayoutChannels extends Command
{
    protected $signature = 'payouts:sync-channels {--currency=IDR : Currency to sync}';

    protected $description = 'Sync supported payout bank channels from Xendit.';

    public function handle(SyncXenditPayoutChannelsService $syncService): int
    {
        $count = $syncService->sync((string) $this->option('currency'));

        $this->info("Synced {$count} payout bank channels.");

        return self::SUCCESS;
    }
}
