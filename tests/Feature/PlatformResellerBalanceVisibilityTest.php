<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlatformResellerBalanceVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_see_resellercamp_balance_context_on_domain_operations_page(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');
        config()->set('services.resellercamp.warning_balance', 5000000);
        config()->set('services.resellercamp.critical_balance', 1500000);

        Http::fake([
            'https://api.resellercamp.test/account/balance' => Http::response([
                'data' => [
                    'balance' => 1200000,
                    'currency' => 'IDR',
                ],
            ], 200),
        ]);

        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/domain-operations'))
            ->assertOk()
            ->assertSee('ResellerCamp balance')
            ->assertSee('Current balance')
            ->assertSee('IDR 1,200,000')
            ->assertSee('Warning threshold')
            ->assertSee('IDR 5,000,000')
            ->assertSee('Critical threshold')
            ->assertSee('IDR 1,500,000')
            ->assertSee('critical');
    }

    public function test_domain_operations_page_survives_resellercamp_balance_connection_failures(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake(function () {
            throw new ConnectionException('DNS lookup failed.');
        });

        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/domain-operations'))
            ->assertOk()
            ->assertSee('ResellerCamp balance')
            ->assertSee('Unavailable')
            ->assertSee('ResellerCamp balance is temporarily unavailable.');
    }

    private function centralUrl(string $path): string
    {
        return 'http://127.0.0.1:8000'.$path;
    }
}
