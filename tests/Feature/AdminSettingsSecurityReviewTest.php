<?php

namespace Tests\Feature;

use App\Contracts\RegistrarGateway;
use App\Filament\Pages\Domains;
use App\Filament\Pages\DomainsAdd;
use App\Filament\Pages\DomainsBuy;
use App\Filament\Pages\DomainsDetail;
use App\Filament\Pages\ManagedDomainDetail;
use App\Filament\Pages\Notifications;
use App\Filament\Pages\NotificationTemplates;
use App\Filament\Pages\PaymentOnboardingStatus;
use App\Filament\Pages\Payments;
use App\Filament\Pages\ShippingPackage;
use App\Filament\Pages\ShippingSettings;
use App\Filament\Pages\ShippingStatus;
use App\Filament\Pages\ShippingTestRates;
use App\Models\ManagedDomain;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AdminSettingsSecurityReviewTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  class-string  $pageClass
     */
    #[DataProvider('settingsPagesWithoutRouteParameters')]
    public function test_settings_pages_recheck_current_store_access_between_livewire_requests(string $pageClass): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store);

        $component = Livewire::actingAs($admin)->test($pageClass);

        $this->removeMembership($store, $admin);

        $this->expectException(NotFoundHttpException::class);

        $this->invokeGetViewData($component->instance());
    }

    /**
     * @param  class-string  $pageClass
     */
    #[DataProvider('settingsPagesWithoutRouteParameters')]
    public function test_settings_pages_store_scope_cannot_be_tampered_through_livewire_state(string $pageClass): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('other', 'other.localhost');
        $admin = $this->createMerchantMembership($store);

        $component = Livewire::actingAs($admin)->test($pageClass);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('store', $otherStore);
    }

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function settingsPagesWithoutRouteParameters(): array
    {
        return [
            'payment onboarding status' => [PaymentOnboardingStatus::class],
            'domains overview' => [Domains::class],
            'domains add' => [DomainsAdd::class],
            'shipping overview' => [ShippingSettings::class],
            'shipping package' => [ShippingPackage::class],
            'shipping status' => [ShippingStatus::class],
            'shipping test rates' => [ShippingTestRates::class],
            'notifications overview' => [Notifications::class],
            'notification templates' => [NotificationTemplates::class],
        ];
    }

    public function test_payments_overview_rechecks_current_store_access_before_saving_method_settings(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store);

        $component = Livewire::actingAs($admin)->test(Payments::class);

        $this->removeMembership($store, $admin);

        $this->expectException(NotFoundHttpException::class);

        $component->instance()->saveMethodSettings();
    }

    public function test_domain_detail_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store);
        $domain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->firstOrFail();

        $component = Livewire::actingAs($admin)
            ->test(DomainsDetail::class, ['domain' => (string) $domain->id]);

        $this->removeMembership($store, $admin);

        $this->expectException(NotFoundHttpException::class);

        $this->invokeGetViewData($component->instance());
    }

    public function test_domain_detail_record_scope_cannot_be_tampered_through_livewire_state(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('other', 'other.localhost');
        $admin = $this->createMerchantMembership($store);
        $domain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->firstOrFail();
        $foreignDomain = StoreDomain::query()
            ->where('store_id', $otherStore->id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->firstOrFail();

        $component = Livewire::actingAs($admin)
            ->test(DomainsDetail::class, ['domain' => (string) $domain->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('domainRecord', $foreignDomain);
    }

    public function test_managed_domain_detail_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store);
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'tokoku.id',
        ]);

        $component = Livewire::actingAs($admin)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id]);

        $this->removeMembership($store, $admin);

        $this->expectException(NotFoundHttpException::class);

        $this->invokeGetViewData($component->instance());
    }

    public function test_managed_domain_record_scope_cannot_be_tampered_through_livewire_state(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('other', 'other.localhost');
        $admin = $this->createMerchantMembership($store);
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'tokoku.id',
        ]);
        $foreignManagedDomain = ManagedDomain::factory()->create([
            'store_id' => $otherStore->id,
            'domain_name' => 'other.id',
        ]);

        $component = Livewire::actingAs($admin)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('managedDomainRecord', $foreignManagedDomain);
    }

    public function test_domains_buy_rechecks_current_store_access_before_starting_checkout(): void
    {
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('app.env', 'testing');

        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('checkAvailability')
            ->zeroOrMoreTimes()
            ->with('brand.com')
            ->andReturn([[
                'domain' => 'brand.com',
                'status' => 'available',
                'available' => true,
                'price' => 175000,
                'currency' => 'IDR',
                'raw' => [],
            ]]);
        $this->app->instance(RegistrarGateway::class, $gateway);

        $component = Livewire::actingAs($admin)
            ->test(DomainsBuy::class)
            ->set('selectedDomain', 'brand.com')
            ->set('selectedPriceAmount', 175000)
            ->set('contactFullName', 'Test Buyer')
            ->set('contactEmail', 'buyer@example.test')
            ->set('contactPhoneCountryCode', '62')
            ->set('contactPhone', '81234567890')
            ->set('contactCompanyName', 'Test Commerce')
            ->set('contactAddressLine1', 'Jl. Merdeka 1')
            ->set('contactCity', 'Bandung')
            ->set('contactProvince', 'Jawa Barat')
            ->set('contactCountryCode', 'ID')
            ->set('contactPostalCode', '40111');

        $this->removeMembership($store, $admin);

        try {
            $component->instance()->startCheckout();
            $this->fail('Expected stale domain checkout access to abort.');
        } catch (NotFoundHttpException) {
            $this->assertDatabaseMissing('managed_domains', [
                'domain_name' => 'brand.com',
            ]);
        }
    }

    private function createStore(string $handle, ?string $hostname = null): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => $handle.'@example.test',
            'contact_phone' => '628123456789',
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname ?? $handle.'.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        return $store;
    }

    private function createMerchantMembership(Store $store): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-admin@example.test',
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => StoreUser::ROLE_ADMIN,
            'permissions_json' => null,
        ]);

        return $user;
    }

    private function removeMembership(Store $store, User $user): void
    {
        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->delete();

        auth()->setUser($user->fresh());
    }

    private function invokeGetViewData(object $component): void
    {
        $method = new ReflectionMethod($component::class, 'getViewData');
        $method->setAccessible(true);
        $method->invoke($component);
    }
}
