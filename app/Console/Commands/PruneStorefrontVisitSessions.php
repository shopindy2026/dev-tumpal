<?php

namespace App\Console\Commands;

use App\Models\StorefrontAnalyticsEvent;
use App\Models\StorefrontVisitSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneStorefrontVisitSessions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'analytics:prune-storefront-visits';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete anonymous storefront visit sessions older than the analytics retention window';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $cutoff = now('UTC')->subMonths(13);
        $deleted = StorefrontVisitSession::query()
            ->where('last_seen_at', '<', $cutoff)
            ->delete();
        $deletedEvents = StorefrontAnalyticsEvent::query()
            ->where('occurred_at', '<', $cutoff)
            ->delete();
        $anonymizedOrders = DB::table('orders')
            ->where('created_at', '<', $cutoff)
            ->whereNotNull('analytics_visitor_hash_snapshot')
            ->update(['analytics_visitor_hash_snapshot' => null]);

        $this->components->info("Pruned {$deleted} visit sessions, {$deletedEvents} funnel events, and anonymized {$anonymizedOrders} order snapshots.");

        return self::SUCCESS;
    }
}
