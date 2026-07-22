<?php

namespace App\Jobs;

use App\Models\ManagedDomain;
use App\Services\ManagedDomainActivationService;
use App\Services\ManagedDomainReadinessService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class VerifyManagedDomainReadinessJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const RETRY_DELAY_MINUTES = 10;

    private const ACTIVATABLE_LIFECYCLE_STATUSES = [
        'active',
        'expiring_soon',
        'grace_period',
        'redemption_period',
    ];

    public function __construct(
        public readonly int $managedDomainId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->managedDomainId;
    }

    public function handle(
        ManagedDomainReadinessService $managedDomainReadinessService,
        ManagedDomainActivationService $managedDomainActivationService,
    ): void {
        $managedDomain = ManagedDomain::query()->find($this->managedDomainId);

        if (! $managedDomain instanceof ManagedDomain) {
            return;
        }

        if (! $this->shouldVerify($managedDomain)) {
            return;
        }

        $result = $managedDomainReadinessService->evaluate(
            $managedDomain->domain_name,
            'www.'.$managedDomain->domain_name,
        );

        /** @var ManagedDomain|null $refreshedManagedDomain */
        $refreshedManagedDomain = DB::transaction(function () use ($managedDomain, $result): ?ManagedDomain {
            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->shouldVerify($lockedManagedDomain)) {
                return null;
            }

            $lockedManagedDomain->forceFill([
                'is_storefront_ready' => $result['overall_status'] === 'ready',
                'last_synced_at' => now(),
                'failure_reason' => $result['overall_status'] === 'ready'
                    ? null
                    : 'Managed domain storefront readiness is still '.$result['overall_status'].'.',
            ])->save();

            return $lockedManagedDomain->fresh();
        });

        if (! $refreshedManagedDomain instanceof ManagedDomain) {
            return;
        }

        if (! $refreshedManagedDomain->is_storefront_ready) {
            if ($refreshedManagedDomain->activated_at !== null) {
                $managedDomainActivationService->restoreIdentityFallback($refreshedManagedDomain);

                return;
            }

            static::dispatch($refreshedManagedDomain->id)
                ->delay(now()->addMinutes(self::RETRY_DELAY_MINUTES))
                ->afterCommit();

            return;
        }

        $managedDomainActivationService->activate($refreshedManagedDomain);
    }

    private function shouldVerify(ManagedDomain $managedDomain): bool
    {
        if (! filled($managedDomain->registrar_domain_id)) {
            return false;
        }

        if (! in_array($managedDomain->lifecycle_status, self::ACTIVATABLE_LIFECYCLE_STATUSES, true)) {
            return false;
        }

        return ! in_array($managedDomain->expiry_status, ['expired', 'transferred_out'], true);
    }
}
