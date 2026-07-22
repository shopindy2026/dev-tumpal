<?php

namespace Tests\Feature;

use App\Jobs\VerifyExternalDomainReadinessJob;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Services\ExternalDomainConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VerifyExternalDomainReadinessJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requeues_pending_external_domains_for_follow_up_verification(): void
    {
        Queue::fake();

        $store = Store::factory()->create();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $connectionService = \Mockery::mock(ExternalDomainConnectionService::class);
        $connectionService->shouldReceive('verify')
            ->once()
            ->with(\Mockery::on(fn (StoreDomain $candidate): bool => $candidate->is($domain)))
            ->andReturn($domain->fresh());

        (new VerifyExternalDomainReadinessJob($domain->id))->handle($connectionService);

        Queue::assertPushed(VerifyExternalDomainReadinessJob::class, function (VerifyExternalDomainReadinessJob $job) use ($domain): bool {
            return $job->storeDomainId === $domain->id
                && $job->delay !== null;
        });
    }

    public function test_it_does_not_requeue_active_external_domains(): void
    {
        Queue::fake();

        $store = Store::factory()->create();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $connectionService = \Mockery::mock(ExternalDomainConnectionService::class);
        $connectionService->shouldReceive('verify')
            ->once()
            ->with(\Mockery::on(fn (StoreDomain $candidate): bool => $candidate->is($domain)))
            ->andReturn($domain->fresh());

        (new VerifyExternalDomainReadinessJob($domain->id))->handle($connectionService);

        Queue::assertNotPushed(VerifyExternalDomainReadinessJob::class, fn (VerifyExternalDomainReadinessJob $job): bool => $job->storeDomainId === $domain->id);
    }
}
