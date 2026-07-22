<?php

namespace App\Jobs;

use App\Models\StoreDomain;
use App\Services\ExternalDomainConnectionService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class VerifyExternalDomainReadinessJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const RETRY_DELAY_MINUTES = 10;

    public function __construct(
        public readonly int $storeDomainId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->storeDomainId;
    }

    public function handle(ExternalDomainConnectionService $externalDomainConnectionService): void
    {
        $storeDomain = StoreDomain::query()->find($this->storeDomainId);

        if (! $storeDomain instanceof StoreDomain) {
            return;
        }

        $verifiedDomain = $externalDomainConnectionService->verify($storeDomain);

        if ($this->shouldRetry($verifiedDomain)) {
            static::dispatch($verifiedDomain->id)
                ->delay(now()->addMinutes(self::RETRY_DELAY_MINUTES))
                ->afterCommit();
        }
    }

    private function shouldRetry(StoreDomain $storeDomain): bool
    {
        return $storeDomain->type === StoreDomain::TYPE_CUSTOM
            && $storeDomain->managed_domain_id === null
            && in_array($storeDomain->status, [
                StoreDomain::STATUS_PENDING_DNS,
                StoreDomain::STATUS_PENDING_SSL,
            ], true);
    }
}
