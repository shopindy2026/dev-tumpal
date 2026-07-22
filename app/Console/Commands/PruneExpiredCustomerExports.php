<?php

namespace App\Console\Commands;

use App\Services\CustomerExportRetentionService;
use Illuminate\Console\Command;

class PruneExpiredCustomerExports extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'customer-exports:prune-expired {--days= : Override the customer export retention window in days}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete expired customer CRM export files and records.';

    /**
     * Execute the console command.
     */
    public function handle(CustomerExportRetentionService $customerExportRetentionService): int
    {
        $daysOption = $this->option('days');
        $retentionDays = filled($daysOption) ? (int) $daysOption : null;
        $prunedCount = $customerExportRetentionService->pruneExpired($retentionDays);

        $this->info("Pruned {$prunedCount} expired customer export(s).");

        return self::SUCCESS;
    }
}
