<?php

namespace Tests\Feature;

use App\Filament\Platform\Pages\DomainOperations;
use App\Filament\Platform\Pages\ManagedDomainPricing;
use App\Filament\Platform\Pages\SystemSettings;
use App\Jobs\VerifyExternalDomainReadinessJob;
use App\Jobs\VerifyManagedDomainReadinessJob;
use App\Models\ManagedDomain;
use App\Models\PlatformAuditLog;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPaymentMethodRate;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\XenditSplitRule;
use App\Services\AddCustomDomainService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStoreNotificationDefaultsService;
use App\Services\ManagedDomainPricingSettingsService;
use App\Services\MerchantBillingLifecycleService;
use App\Services\SyncXenditSplitRuleRegistryService;
use App\Services\SystemSettingsService;
use App\Services\UpdateSubscriptionPlanPaymentMethodRatesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformSystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_platform_login(): void
    {
        $this->get($this->centralUrl('/platform/settings'))
            ->assertRedirect('/platform/login');
    }

    public function test_merchant_user_cannot_access_platform_settings(): void
    {
        $merchant = User::factory()->create();

        $this->actingAs($merchant)
            ->get($this->centralUrl('/platform/settings'))
            ->assertForbidden();
    }

    public function test_platform_operator_can_access_page_and_tenant_host_cannot_serve_it(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->createStoreWithIdentityDomain('tenant-a', 'tenant-a.localhost');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/settings'))
            ->assertOk()
            ->assertSee('System settings')
            ->assertSee('Manage global platform defaults and operational rules.')
            ->assertSee('Trial period days')
            ->assertSee('Maximum custom domains per store')
            ->assertSee('Email and deliverability')
            ->assertSee('Provider identity domain is always required')
            ->assertSee('Checkout requires active payment status');

        $this->actingAs($platformAdmin)
            ->get('http://tenant-a.localhost/platform/settings')
            ->assertNotFound();
    }

    public function test_platform_operator_can_access_managed_domain_pricing_page_and_tenant_host_cannot_serve_it(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->createStoreWithIdentityDomain('tenant-pricing', 'tenant-pricing.localhost');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/managed-domain-pricing'))
            ->assertOk()
            ->assertSee('Managed domain pricing')
            ->assertSee('Renewal pricing matrix')
            ->assertSee('Restore pricing overrides');

        $this->actingAs($platformAdmin)
            ->get('http://tenant-pricing.localhost/platform/managed-domain-pricing')
            ->assertNotFound();
    }

    public function test_platform_operator_can_access_domain_operations_page_and_tenant_host_cannot_serve_it(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createStoreWithIdentityDomain('tenant-domain-ops', 'tenant-domain-ops.localhost');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'pending-brand.com',
            'registrar_domain_id' => 'rc-domain-ops-001',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'external-brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/domain-operations'))
            ->assertOk()
            ->assertSee('Domain operations')
            ->assertSee('Managed domain queue')
            ->assertSee('Managed domain support queues')
            ->assertSee('Pending review')
            ->assertSee('DNS drift detected')
            ->assertSee('Renewal failed')
            ->assertSee('Identity fallback restored')
            ->assertSee('External domain queue')
            ->assertSee($managedDomain->domain_name)
            ->assertSee('external-brand.com');

        $this->actingAs($platformAdmin)
            ->get('http://tenant-domain-ops.localhost/platform/domain-operations')
            ->assertNotFound();
    }

    public function test_platform_domain_operations_page_can_dispatch_managed_and_external_rechecks(): void
    {
        Queue::fake();

        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createStoreWithIdentityDomain('tenant-domain-actions', 'tenant-domain-actions.localhost');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'managed-brand.com',
            'registrar_domain_id' => 'rc-domain-ops-002',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        $externalDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'external-brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        Livewire::actingAs($platformAdmin)
            ->test(DomainOperations::class)
            ->call('dispatchManagedReadinessChecks')
            ->call('dispatchExternalReadinessChecks')
            ->assertHasNoErrors();

        Queue::assertPushed(VerifyManagedDomainReadinessJob::class, fn (VerifyManagedDomainReadinessJob $job): bool => $job->managedDomainId === $managedDomain->id);
        Queue::assertPushed(VerifyExternalDomainReadinessJob::class, fn (VerifyExternalDomainReadinessJob $job): bool => $job->storeDomainId === $externalDomain->id);
    }

    public function test_platform_operator_can_save_managed_domain_pricing_matrix(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(ManagedDomainPricing::class)
            ->set('formData.currency', 'IDR')
            ->set('formData.restore_multiplier', 6)
            ->set('formData.renewal_amounts_json', "{\n    \"com\": 185000,\n    \"id\": 225000,\n    \"co.id\": 275000\n}\n")
            ->set('formData.restore_amounts_json', "{\n    \"id\": 1350000\n}\n")
            ->call('savePricing')
            ->assertHasNoErrors();

        $this->assertSame('IDR', app(ManagedDomainPricingSettingsService::class)->currency());
        $this->assertSame(6, app(ManagedDomainPricingSettingsService::class)->restoreMultiplier());
        $this->assertSame([
            'co.id' => 275000,
            'com' => 185000,
            'id' => 225000,
        ], app(ManagedDomainPricingSettingsService::class)->renewalAmounts());
        $this->assertSame([
            'id' => 1350000,
        ], app(ManagedDomainPricingSettingsService::class)->restoreAmounts());

        $this->assertDatabaseHas('system_settings', [
            'key' => 'managed_domains.currency',
            'value' => 'IDR',
            'updated_by' => $platformAdmin->id,
        ]);

        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'platform.managed_domain_pricing.updated',
            'entity_id' => 'managed_domains',
            'actor_user_id' => $platformAdmin->id,
        ]);
    }

    public function test_valid_settings_save_updates_rows_and_creates_platform_audit_entry(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create(['email' => 'platform-settings@test.local']);

        Livewire::actingAs($platformAdmin)
            ->test(SystemSettings::class)
            ->set('formData.billing.trial_days', 14)
            ->set('formData.billing.intro_price_amount', 15000)
            ->set('formData.billing.standard_monthly_price_amount', 120000)
            ->set('formData.billing.grace_period_days', 5)
            ->set('formData.billing.prepay_6m_discount_percent', 7.5)
            ->set('formData.platform_limits.max_custom_domains_per_store', 4)
            ->set('formData.notifications.default_language', 'en')
            ->set('formData.notifications.default_customer_email_enabled', false)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('system_settings', [
            'key' => 'billing.trial_days',
            'value' => '14',
            'updated_by' => $platformAdmin->id,
        ]);

        $this->assertDatabaseHas('system_settings', [
            'key' => 'platform_limits.max_custom_domains_per_store',
            'value' => '4',
            'updated_by' => $platformAdmin->id,
        ]);

        $audit = PlatformAuditLog::query()
            ->where('action', 'platform.system_settings.updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($platformAdmin->id, $audit->actor_user_id);
        $this->assertSame(['billing.trial_days', 'billing.intro_price_amount', 'billing.standard_monthly_price_amount', 'billing.prepay_6m_discount_percent', 'billing.grace_period_days', 'platform_limits.max_custom_domains_per_store', 'notifications.default_customer_email_enabled', 'notifications.default_language'], $audit->details_json['changed_keys']);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/audit?action=platform.system_settings.updated'))
            ->assertOk()
            ->assertSee('platform.system_settings.updated');
    }

    public function test_platform_operator_can_save_email_deliverability_settings(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(SystemSettings::class)
            ->set('formData.email.default_sender_domain', 'mail.shopindy.test')
            ->set('formData.email.platform_support_from_name', 'Shopindy Support')
            ->set('formData.email.platform_support_from_email', 'support@mail.shopindy.test')
            ->set('formData.email.platform_support_reply_to_email', 'help@shopindy.test')
            ->set('formData.email.platform_billing_from_name', 'Shopindy Billing')
            ->set('formData.email.platform_billing_from_email', 'billing@mail.shopindy.test')
            ->set('formData.email.platform_billing_reply_to_email', 'billing@shopindy.test')
            ->set('formData.email.platform_domains_from_name', 'Shopindy Domains')
            ->set('formData.email.platform_domains_from_email', 'domains@mail.shopindy.test')
            ->set('formData.email.platform_domains_reply_to_email', 'domains@shopindy.test')
            ->set('formData.email.store_notifications_from_email', 'notifications@mail.shopindy.test')
            ->set('formData.email.store_notifications_from_name_template', '{{store_name}} via Shopindy')
            ->set('formData.email.store_ops_from_name', 'Shopindy Store Alerts')
            ->set('formData.email.email_sending_enabled', true)
            ->set('formData.email.platform_email_enabled', true)
            ->set('formData.email.store_transactional_email_enabled', true)
            ->set('formData.email.test_recipient_email', 'deliverability@shopindy.test')
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('system_settings', [
            'key' => 'email.default_sender_domain',
            'value' => 'mail.shopindy.test',
            'updated_by' => $platformAdmin->id,
        ]);

        $this->assertDatabaseHas('system_settings', [
            'key' => 'email.store_notifications_from_email',
            'value' => 'notifications@mail.shopindy.test',
            'updated_by' => $platformAdmin->id,
        ]);

        $emailSettings = app(SystemSettingsService::class)->emailSettings();

        $this->assertSame('Shopindy Support', $emailSettings['platform_support_from_name']);
        $this->assertSame('support@mail.shopindy.test', $emailSettings['platform_support_from_email']);
        $this->assertSame('help@shopindy.test', $emailSettings['platform_support_reply_to_email']);
        $this->assertSame('notifications@mail.shopindy.test', $emailSettings['store_notifications_from_email']);
        $this->assertSame('deliverability@shopindy.test', $emailSettings['test_recipient_email']);

        $audit = PlatformAuditLog::query()
            ->where('action', 'platform.system_settings.updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('system_settings', $audit->entity_id);
        $this->assertContains('email.default_sender_domain', $audit->details_json['changed_keys']);
        $this->assertContains('email.store_notifications_from_email', $audit->details_json['changed_keys']);
    }

    public function test_email_from_addresses_must_use_default_sender_domain(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(SystemSettings::class)
            ->set('formData.email.default_sender_domain', 'mail.shopindy.id')
            ->set('formData.email.platform_support_from_email', 'support@shopindy.id')
            ->call('saveSettings')
            ->assertHasErrors(['formData.email.platform_support_from_email']);

        $this->assertDatabaseMissing('system_settings', [
            'key' => 'email.default_sender_domain',
            'value' => 'mail.shopindy.id',
        ]);
    }

    public function test_email_sender_names_reject_header_breaking_characters(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(SystemSettings::class)
            ->set('formData.email.platform_support_from_name', 'Shopindy <Support>')
            ->call('saveSettings')
            ->assertHasErrors(['formData.email.platform_support_from_name']);
    }

    public function test_invalid_values_are_rejected_atomically(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $before = SystemSetting::query()->pluck('value', 'key')->all();

        Livewire::actingAs($platformAdmin)
            ->test(SystemSettings::class)
            ->set('formData.billing.intro_price_amount', -1)
            ->set('formData.billing.grace_period_days', 99)
            ->set('formData.billing.prepay_12m_discount_percent', 101)
            ->set('formData.notifications.default_language', 'fr')
            ->call('saveSettings')
            ->assertHasErrors([
                'formData.billing.intro_price_amount',
                'formData.billing.grace_period_days',
                'formData.billing.prepay_12m_discount_percent',
                'formData.notifications.default_language',
            ]);

        $after = SystemSetting::query()->pluck('value', 'key')->all();

        $this->assertSame($before, $after);
        $this->assertDatabaseCount('platform_audit_logs', 0);
    }

    public function test_no_op_save_does_not_create_audit_entry(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(SystemSettings::class)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('platform_audit_logs', 0);
    }

    public function test_read_only_payload_is_ignored_and_not_persisted(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        app(SystemSettingsService::class)->updateSettings([
            'platform_limits' => [
                'max_custom_domains_per_store' => 4,
                'alias_domains_allowed' => false,
            ],
            'checkout_rules' => [
                'checkout_requires_active_payment_status' => false,
            ],
        ], $platformAdmin);

        $this->assertDatabaseHas('system_settings', [
            'key' => 'platform_limits.max_custom_domains_per_store',
            'value' => '4',
        ]);

        $this->assertDatabaseMissing('system_settings', [
            'key' => 'platform_limits.alias_domains_allowed',
        ]);

        $this->assertDatabaseMissing('system_settings', [
            'key' => 'checkout_rules.checkout_requires_active_payment_status',
        ]);
    }

    public function test_updated_settings_drive_billing_plan_and_grace_period_behavior(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createStoreWithIdentityDomain('billing-settings-store', 'billing-settings-store.localhost', now()->subDays(8));

        app(SystemSettingsService::class)->updateSettings([
            'billing' => [
                'trial_days' => 14,
                'intro_price_amount' => 15000,
                'intro_duration_months' => 4,
                'standard_monthly_price_amount' => 123000,
                'prepay_3m_enabled' => true,
                'prepay_6m_enabled' => true,
                'prepay_6m_discount_percent' => 6,
                'prepay_12m_enabled' => true,
                'prepay_12m_discount_percent' => 11,
                'grace_period_days' => 5,
                'reminder_schedule' => [
                    'invoice_created_enabled' => true,
                    'due_date_enabled' => true,
                    'overdue_enabled' => true,
                    'final_enabled' => true,
                ],
            ],
        ], $platformAdmin);

        $plan = app(EnsureStoreBillingDefaultsService::class)->ensureDefaultPlan();

        $this->assertSame(14, (int) $plan->trial_days);
        $this->assertSame(4, (int) $plan->intro_duration_months);
        $this->assertSame(15000, (int) $plan->intro_monthly_amount);
        $this->assertSame(123000, (int) $plan->standard_monthly_amount);

        SubscriptionInvoice::query()->create([
            'store_id' => $store->id,
            'store_subscription_id' => $store->subscription()->firstOrFail()->id,
            'invoice_number' => 'SUBINV-SETTINGS-001',
            'invoice_kind' => SubscriptionInvoice::KIND_RECURRING,
            'phase_snapshot' => 'standard',
            'price_snapshot_json' => ['phase' => 'standard'],
            'billing_period_starts_at' => now()->subMonth(),
            'billing_period_ends_at' => now(),
            'subtotal_amount' => 123000,
            'discount_amount' => 0,
            'total_amount' => 123000,
            'currency' => 'IDR',
            'status' => SubscriptionInvoice::STATUS_UNPAID,
            'issued_at' => now()->subDays(1),
            'due_at' => now()->subDay(),
            'notes' => 'Settings test invoice.',
        ]);

        $subscription = app(MerchantBillingLifecycleService::class)->syncForStore($store->fresh());
        $invoice = SubscriptionInvoice::query()
            ->where('store_subscription_id', $subscription->id)
            ->where('invoice_number', 'SUBINV-SETTINGS-001')
            ->firstOrFail();

        $this->assertSame(5, (int) $invoice->due_at?->diffInDays($subscription->grace_ends_at));
    }

    public function test_default_subscription_plan_can_persist_payment_method_commission_rates(): void
    {
        $plan = app(EnsureStoreBillingDefaultsService::class)->ensureDefaultPlan();

        $rate = $plan->paymentMethodRates()->updateOrCreate([
            'method_code' => 'QRIS',
        ], [
            'commission_percent' => '5.00',
        ]);

        $this->assertInstanceOf(SubscriptionPlanPaymentMethodRate::class, $rate);
        $this->assertDatabaseHas('subscription_plan_payment_method_rates', [
            'subscription_plan_id' => $plan->id,
            'method_code' => 'QRIS',
            'commission_percent' => '5.00',
        ]);
        $this->assertSame('5.00', number_format((float) $plan->fresh()->paymentMethodRates()->firstOrFail()->commission_percent, 2, '.', ''));
    }

    public function test_default_subscription_plan_materializes_all_owned_payment_method_rates_at_five_percent(): void
    {
        $plan = app(EnsureStoreBillingDefaultsService::class)->ensureDefaultPlan();
        $configuredCodes = config('services.xendit.owned_payment_method_codes');

        $this->assertCount(count($configuredCodes), $plan->paymentMethodRates);

        foreach ($configuredCodes as $code) {
            $this->assertDatabaseHas('subscription_plan_payment_method_rates', [
                'subscription_plan_id' => $plan->id,
                'method_code' => $code,
                'commission_percent' => '5.00',
            ]);
        }

        $planAgain = app(EnsureStoreBillingDefaultsService::class)->ensureDefaultPlan();
        $this->assertSame($plan->id, $planAgain->id);
        $this->assertCount(count($configuredCodes), $planAgain->fresh()->paymentMethodRates);
    }

    public function test_platform_billing_settings_sync_materializes_active_non_default_plan_rates_and_leaves_inactive_plans_untouched(): void
    {
        $configuredCodes = config('services.xendit.owned_payment_method_codes');

        $activePlan = SubscriptionPlan::query()->create([
            'code' => 'pro_merchant',
            'name' => 'Pro Merchant',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 14,
            'intro_duration_months' => 2,
            'intro_monthly_amount' => 25000,
            'standard_monthly_amount' => 149000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => true,
        ]);

        $inactivePlan = SubscriptionPlan::query()->create([
            'code' => 'archived_merchant',
            'name' => 'Archived Merchant',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 14,
            'intro_duration_months' => 2,
            'intro_monthly_amount' => 25000,
            'standard_monthly_amount' => 149000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => false,
        ]);

        app(EnsureStoreBillingDefaultsService::class)->syncDefaultPlanFromSettings(
            app(SystemSettingsService::class)->billingDefaults(),
        );

        $defaultPlan = SubscriptionPlan::query()->where('code', SubscriptionPlan::DEFAULT_CODE)->firstOrFail();

        $this->assertCount(count($configuredCodes), $defaultPlan->fresh()->paymentMethodRates);
        $this->assertCount(count($configuredCodes), $activePlan->fresh()->paymentMethodRates);
        $this->assertCount(0, $inactivePlan->fresh()->paymentMethodRates);

        app(EnsureStoreBillingDefaultsService::class)->syncDefaultPlanFromSettings(
            app(SystemSettingsService::class)->billingDefaults(),
        );

        $this->assertCount(count($configuredCodes), $defaultPlan->fresh()->paymentMethodRates);
        $this->assertCount(count($configuredCodes), $activePlan->fresh()->paymentMethodRates);
        $this->assertCount(0, $inactivePlan->fresh()->paymentMethodRates);
    }

    public function test_notification_defaults_apply_only_to_new_stores_when_enabled(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        app(SystemSettingsService::class)->updateSettings([
            'notifications' => [
                'default_customer_email_enabled' => false,
                'default_customer_whatsapp_enabled' => true,
                'default_merchant_email_enabled' => true,
                'default_merchant_whatsapp_enabled' => false,
                'default_language' => 'en',
                'auto_apply_to_new_stores' => true,
            ],
        ], $platformAdmin);

        $storeA = $this->createStoreWithIdentityDomain('notif-store-a', 'notif-store-a.localhost');
        $settingsA = app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($storeA);

        $this->assertFalse($settingsA->customer_email_enabled);
        $this->assertTrue($settingsA->customer_whatsapp_enabled);
        $this->assertTrue($settingsA->merchant_email_enabled);
        $this->assertFalse($settingsA->merchant_whatsapp_enabled);
        $this->assertSame('en', $settingsA->default_language);

        app(SystemSettingsService::class)->updateSettings([
            'notifications' => [
                'default_customer_email_enabled' => false,
                'default_customer_whatsapp_enabled' => false,
                'default_merchant_email_enabled' => false,
                'default_merchant_whatsapp_enabled' => false,
                'default_language' => 'en',
                'auto_apply_to_new_stores' => false,
            ],
        ], $platformAdmin);

        $storeB = $this->createStoreWithIdentityDomain('notif-store-b', 'notif-store-b.localhost');
        $settingsB = app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($storeB);

        $this->assertTrue($settingsB->customer_email_enabled);
        $this->assertTrue($settingsB->customer_whatsapp_enabled);
        $this->assertTrue($settingsB->merchant_email_enabled);
        $this->assertTrue($settingsB->merchant_whatsapp_enabled);
        $this->assertSame('id', $settingsB->default_language);
    }

    public function test_custom_domain_cap_reads_from_system_settings(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createStoreWithIdentityDomain('domain-cap-store', 'domain-cap-store.localhost');

        app(SystemSettingsService::class)->updateSettings([
            'platform_limits' => [
                'max_custom_domains_per_store' => 4,
            ],
        ], $platformAdmin);

        $service = app(AddCustomDomainService::class);

        $service->add($store, 'one-example.com');
        $service->add($store, 'two-example.com');
        $service->add($store, 'three-example.com');
        $service->add($store, 'four-example.com');

        $this->expectException(ValidationException::class);
        $service->add($store, 'five-example.com');
    }

    public function test_ready_split_rule_rows_are_reused_without_calling_the_provider_again(): void
    {
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');
        Http::fake();

        XenditSplitRule::query()->create([
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => 'QRIS',
            'commission_percent' => '3.00',
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            'provider_split_rule_id' => 'splitru_qris_3pct',
            'sync_status' => XenditSplitRule::STATUS_READY,
        ]);

        $row = app(SyncXenditSplitRuleRegistryService::class)->ensureReady('QRIS', '3.00');

        $this->assertSame(XenditSplitRule::STATUS_READY, $row->sync_status);
        $this->assertSame('splitru_qris_3pct', $row->provider_split_rule_id);
        $this->assertNull($row->last_error_message);

        Http::assertNothingSent();
    }

    public function test_platform_can_update_a_plan_commission_matrix_and_keep_sync_status_visibility_when_some_methods_fail_sync(): void
    {
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');

        $plan = SubscriptionPlan::query()->create([
            'code' => 'growth_merchant',
            'name' => 'Growth merchant',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 7,
            'intro_duration_months' => 3,
            'intro_monthly_amount' => 15000,
            'standard_monthly_amount' => 119000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => true,
        ]);

        $supportedCodes = config('services.xendit.owned_payment_method_codes');
        $rates = array_fill_keys($supportedCodes, '5.00');
        $rates['QRIS'] = '3.00';
        $rates['DANA'] = '4.00';

        $this->mock(SyncXenditSplitRuleRegistryService::class, function ($mock) use ($rates): void {
            foreach ($rates as $methodCode => $commissionPercent) {
                $mock->shouldReceive('ensureReady')
                    ->once()
                    ->with($methodCode, $commissionPercent)
                    ->andReturn(
                        XenditSplitRule::query()->updateOrCreate([
                            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
                            'environment_key' => 'sandbox-master-account',
                            'method_code' => $methodCode,
                            'commission_percent' => $commissionPercent,
                            'currency' => 'IDR',
                            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
                        ], [
                            'provider_split_rule_id' => $methodCode === 'DANA' ? null : 'splitru_'.strtolower($methodCode).'_'.str_replace('.', '', $commissionPercent),
                            'sync_status' => $methodCode === 'DANA'
                                ? XenditSplitRule::STATUS_SYNC_FAILED
                                : XenditSplitRule::STATUS_READY,
                            'last_synced_at' => $methodCode === 'DANA' ? null : now(),
                            'last_error_message' => $methodCode === 'DANA' ? 'provider exploded' : null,
                        ]),
                    );
            }
        });

        $statuses = app(UpdateSubscriptionPlanPaymentMethodRatesService::class)->updateRates($plan, $rates);

        $this->assertDatabaseHas('subscription_plan_payment_method_rates', [
            'subscription_plan_id' => $plan->id,
            'method_code' => 'QRIS',
            'commission_percent' => '3.00',
        ]);
        $this->assertDatabaseHas('subscription_plan_payment_method_rates', [
            'subscription_plan_id' => $plan->id,
            'method_code' => 'DANA',
            'commission_percent' => '4.00',
        ]);
        $this->assertSame('ready', $statuses['QRIS']['sync_status']);
        $this->assertSame('splitru_qris_300', $statuses['QRIS']['provider_split_rule_id']);
        $this->assertSame('sync_failed', $statuses['DANA']['sync_status']);
        $this->assertSame('provider exploded', $statuses['DANA']['last_error_message']);
    }

    public function test_plan_commission_matrix_rejects_values_that_round_to_one_hundred_percent(): void
    {
        $plan = SubscriptionPlan::query()->create([
            'code' => 'precision_guard',
            'name' => 'Precision Guard',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 7,
            'intro_duration_months' => 3,
            'intro_monthly_amount' => 10000,
            'standard_monthly_amount' => 99000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => true,
        ]);

        $rates = array_fill_keys(config('services.xendit.owned_payment_method_codes'), '5.00');
        $rates['QRIS'] = '99.999';

        try {
            app(UpdateSubscriptionPlanPaymentMethodRatesService::class)->updateRates($plan, $rates);
            $this->fail('Expected the commission matrix update to reject values that round to 100.00%.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Commission percentage must be between 0.00 and 99.99.',
                $exception->errors()['QRIS'][0] ?? null,
            );
        }
    }

    public function test_plan_commission_matrix_rejects_negative_values_that_round_to_zero(): void
    {
        $plan = SubscriptionPlan::query()->create([
            'code' => 'negative_precision_guard',
            'name' => 'Negative Precision Guard',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 7,
            'intro_duration_months' => 3,
            'intro_monthly_amount' => 10000,
            'standard_monthly_amount' => 99000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => true,
        ]);

        $rates = array_fill_keys(config('services.xendit.owned_payment_method_codes'), '5.00');
        $rates['QRIS'] = '-0.001';

        try {
            app(UpdateSubscriptionPlanPaymentMethodRatesService::class)->updateRates($plan, $rates);
            $this->fail('Expected the commission matrix update to reject negative values even when they round to 0.00%.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Commission percentage must be between 0.00 and 99.99.',
                $exception->errors()['QRIS'][0] ?? null,
            );
        }
    }

    private function createStoreWithIdentityDomain(string $handle, string $hostname, ?Carbon $createdAt = null): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $handle)),
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => $handle.'@store.test',
            'contact_phone' => '08123456789',
        ]);

        if ($createdAt instanceof Carbon) {
            $store->forceFill([
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->saveQuietly();
        }

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store->fresh());

        return $store->fresh();
    }

    private function centralUrl(string $path): string
    {
        return 'http://127.0.0.1:8000'.$path;
    }
}
