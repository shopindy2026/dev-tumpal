<?php

namespace Tests\Feature;

use App\Jobs\ProcessNotificationOutboxJob;
use App\Models\ManagedDomain;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\NotificationOutbox;
use App\Models\NotificationTemplate;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Models\XenditSplitRule;
use App\Services\CreateSubscriptionPrepayOrderService;
use App\Services\EnqueueDomainNotificationOutboxService;
use App\Services\EnqueueNotificationOutboxService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStoreNotificationDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\ExpirePaymentAttemptService;
use App\Services\FinalizeSuccessfulPaymentService;
use App\Services\ManageNotificationTemplatesService;
use App\Services\MerchantBillingSchedulerService;
use App\Services\MerchantFulfillmentService;
use App\Services\NotificationEventCatalog;
use App\Services\ProcessNotificationOutboxService;
use App\Services\SendNotificationEmailService;
use App\Services\StoreThemeService;
use App\Services\XenditSplitRuleRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class NotificationsTemplatesAndOutboxTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payments.checkout_payment_readiness_bypass', false);
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.fonnte.base_url', 'https://api.fonnte.test');
        config()->set('services.fonnte.token', null);
        config()->set('services.fonnte.local_fake', true);

        $this->configureRajaOngkir();

        Http::fake(function ($request) {
            if ($request->url() === 'https://api.resend.com/emails') {
                return Http::response(['id' => 'email_outbox_123'], 200);
            }

            $rajaOngkirResponse = $this->fakeRajaOngkirResponse($request);

            if ($rajaOngkirResponse !== null) {
                return $rajaOngkirResponse;
            }

            return Http::response([], 404);
        });
    }

    public function test_merchant_admin_can_view_notification_settings_screen(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->get('/admin/settings/notifications')
            ->assertOk()
            ->assertSee('Notifikasi')
            ->assertSee('Kelola channel, template, dan pengiriman notifikasi toko.')
            ->assertSee('Back to Settings')
            ->assertSee('/admin/settings', false)
            ->assertSee('Ringkasan')
            ->assertSee('Domain alerts')
            ->assertSee('Billing reminders')
            ->assertSee('Notifikasi pelanggan')
            ->assertSee('Notifikasi merchant')
            ->assertSee('Pengaturan tambahan')
            ->assertSee('Preview email pelanggan')
            ->assertSee('Customer templates')
            ->assertSee('Merchant templates')
            ->assertSee('Billing templates')
            ->assertSee('Simpan perubahan')
            ->assertDontSee('Notification channels summary')
            ->assertDontSee('Customer notification toggles')
            ->assertDontSee('Merchant notification toggles')
            ->assertDontSee('Billing notification note')
            ->assertDontSee('Template management entry points')
            ->assertDontSee('Delivery status note');
    }

    public function test_staff_without_permission_cannot_access_notification_settings(): void
    {
        $store = $this->createPublishedStore();
        $staff = $this->createMerchantStaff($store);

        $this->actingAs($staff)
            ->get('/admin/settings/notifications')
            ->assertNotFound();
    }

    public function test_notification_toggles_persist_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->put('/admin/settings/notifications', [
                'customer_whatsapp_enabled' => '0',
                'customer_email_enabled' => '1',
                'merchant_whatsapp_enabled' => '0',
                'merchant_email_enabled' => '1',
                'default_language' => 'en',
                'sender_display_name' => 'Tokoku Care',
                'reply_to_email' => 'care@tokoku.test',
            ])
            ->assertRedirect('/admin/settings/notifications')
            ->assertSessionHas('status', 'Notification settings updated.');

        $this->assertDatabaseHas('store_notification_settings', [
            'store_id' => $store->id,
            'customer_whatsapp_enabled' => 0,
            'customer_email_enabled' => 1,
            'merchant_whatsapp_enabled' => 0,
            'merchant_email_enabled' => 1,
            'default_language' => 'en',
            'sender_display_name' => 'Tokoku Care',
            'reply_to_email' => 'care@tokoku.test',
        ]);
    }

    public function test_notification_sender_display_name_rejects_header_breaking_characters(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->from('/admin/settings/notifications')
            ->put('/admin/settings/notifications', [
                'customer_whatsapp_enabled' => '0',
                'customer_email_enabled' => '1',
                'merchant_whatsapp_enabled' => '0',
                'merchant_email_enabled' => '1',
                'default_language' => 'en',
                'sender_display_name' => 'Tokoku <Care>',
                'reply_to_email' => 'care@tokoku.test',
            ])
            ->assertRedirect('/admin/settings/notifications')
            ->assertSessionHasErrors(['sender_display_name']);

        $this->assertDatabaseMissing('store_notification_settings', [
            'store_id' => $store->id,
            'sender_display_name' => 'Tokoku <Care>',
        ]);
    }

    public function test_template_list_shows_effective_templates_for_default_and_override_combinations(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($store);

        $this->assertSame(32, NotificationTemplate::query()
            ->where('scope', NotificationTemplate::SCOPE_PLATFORM_DEFAULT)
            ->count());

        app(ManageNotificationTemplatesService::class)->saveAndApply($store, $this->routeKey(NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_EMAIL), [
            'subject' => 'Pembayaran untuk {{order_number}} diterima',
            'body' => 'Halo {{customer_name}}, pembayaran pesanan {{order_number}} sudah diterima.',
            'is_active' => true,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/notifications/templates')
            ->assertOk()
            ->assertSee('Notification templates')
            ->assertSee('Manage and customize the messages your store sends to customers.')
            ->assertSee('Back to Notifications')
            ->assertSee('/admin/settings/notifications', false)
            ->assertSee('Templates')
            ->assertSee('Channels')
            ->assertSee('Languages')
            ->assertSee('Search events')
            ->assertSee('Order created')
            ->assertSee('Sent when a new order is created.')
            ->assertSee('Platform default')
            ->assertSee('Manage event')
            ->assertSee('Edit')
            ->assertSee('Preview')
            ->assertDontSee('Filters and scope')
            ->assertDontSee('Templates table')
            ->assertDontSee('Reset and help note');

        $this->actingAs($merchant)
            ->get('/admin/settings/notifications/templates?event=order_paid')
            ->assertOk()
            ->assertSee('Order paid')
            ->assertSee('Store override');
    }

    public function test_editing_template_creates_and_updates_store_override(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $routeKey = $this->routeKey(NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_EMAIL);

        $this->actingAs($merchant)
            ->post('/admin/settings/notifications/templates/'.$routeKey, [
                'intent' => 'apply',
                'subject' => 'Pembayaran pesanan {{order_number}} diterima',
                'body' => 'Halo {{customer_name}}, pesanan {{order_number}} sudah dibayar.',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/settings/notifications/templates')
            ->assertSessionHas('status', 'Notification template saved and applied.');

        $template = $this->overrideTemplate($store, NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_EMAIL);

        $this->assertNotNull($template);
        $this->assertSame('Pembayaran pesanan {{order_number}} diterima', $template->subject);
        $this->assertNotNull($template->published_at);

        $this->actingAs($merchant)
            ->post('/admin/settings/notifications/templates/'.$routeKey, [
                'intent' => 'apply',
                'subject' => 'Pembayaran order {{order_number}} sudah masuk',
                'body' => 'Halo {{customer_name}}, kami sudah menerima pembayaran untuk {{order_number}}.',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/settings/notifications/templates');

        $this->assertSame(1, NotificationTemplate::query()
            ->where('template_key', $this->storeTemplateKey($store, NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_EMAIL, NotificationTemplate::LANGUAGE_ID))
            ->count());

        $this->assertDatabaseHas('notification_templates', [
            'template_key' => $this->storeTemplateKey($store, NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_EMAIL, NotificationTemplate::LANGUAGE_ID),
            'subject' => 'Pembayaran order {{order_number}} sudah masuk',
        ]);
    }

    public function test_reset_to_default_restores_platform_default_behavior(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $routeKey = $this->routeKey(NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_EMAIL);

        app(ManageNotificationTemplatesService::class)->saveAndApply($store, $routeKey, [
            'subject' => 'Override {{order_number}}',
            'body' => 'Override body {{order_number}}',
            'is_active' => true,
        ]);

        $this->actingAs($merchant)
            ->post('/admin/settings/notifications/templates/'.$routeKey.'/reset')
            ->assertRedirect('/admin/settings/notifications/templates')
            ->assertSessionHas('status', 'Template reset to platform default.');

        $this->assertDatabaseMissing('notification_templates', [
            'template_key' => $this->storeTemplateKey($store, NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_EMAIL, NotificationTemplate::LANGUAGE_ID),
            'scope' => NotificationTemplate::SCOPE_STORE_OVERRIDE,
        ]);
    }

    public function test_email_template_requires_subject_on_apply(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $routeKey = $this->routeKey(NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_EMAIL);

        $this->actingAs($merchant)
            ->from('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->post('/admin/settings/notifications/templates/'.$routeKey, [
                'intent' => 'apply',
                'subject' => '',
                'body' => 'Halo {{customer_name}}, pembayaran {{order_number}} diterima.',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->assertSessionHasErrors('subject');
    }

    public function test_body_is_required_for_all_templates_on_apply(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $routeKey = $this->routeKey(NotificationOutbox::EVENT_ORDER_PAID, NotificationTemplate::CHANNEL_WHATSAPP);

        $this->actingAs($merchant)
            ->from('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->post('/admin/settings/notifications/templates/'.$routeKey, [
                'intent' => 'apply',
                'body' => '',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->assertSessionHasErrors('body');
    }

    public function test_order_created_apply_fails_without_required_payment_link_and_expiry_time_variables(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $routeKey = $this->routeKey(NotificationOutbox::EVENT_ORDER_CREATED, NotificationTemplate::CHANNEL_EMAIL);

        $this->actingAs($merchant)
            ->from('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->post('/admin/settings/notifications/templates/'.$routeKey, [
                'intent' => 'apply',
                'subject' => 'Pesanan {{order_number}} dibuat',
                'body' => 'Halo {{customer_name}}, pesanan Anda sudah dibuat.',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->assertSessionHasErrors('required_variables');
    }

    public function test_order_shipped_apply_fails_without_required_courier_and_tracking_number_variables(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $routeKey = $this->routeKey(NotificationOutbox::EVENT_ORDER_SHIPPED, NotificationTemplate::CHANNEL_WHATSAPP);

        $this->actingAs($merchant)
            ->from('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->post('/admin/settings/notifications/templates/'.$routeKey, [
                'intent' => 'apply',
                'body' => 'Pesanan {{order_number}} sudah dikirim.',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->assertSessionHasErrors('required_variables');
    }

    public function test_save_draft_can_persist_incomplete_template_and_live_preview_renders_sample_variables(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $routeKey = $this->routeKey(NotificationOutbox::EVENT_ORDER_CREATED, NotificationTemplate::CHANNEL_EMAIL);

        $this->actingAs($merchant)
            ->post('/admin/settings/notifications/templates/'.$routeKey, [
                'intent' => 'draft',
                'subject' => '',
                'body' => 'Draft preview for {{customer_name}} and {{order_number}}',
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->assertSessionHas('status', 'Notification template draft saved.');

        $template = $this->overrideTemplate($store, NotificationOutbox::EVENT_ORDER_CREATED, NotificationTemplate::CHANNEL_EMAIL);

        $this->assertNotNull($template);
        $this->assertNull($template->published_at);
        $this->assertSame('Draft preview for {{customer_name}} and {{order_number}}', $template->draft_body);
        $this->assertNotNull($template->draft_saved_at);

        $this->actingAs($merchant)
            ->get('/admin/settings/notifications/templates/'.$routeKey.'/edit')
            ->assertOk()
            ->assertSee('Back to Templates')
            ->assertSee('/admin/settings/notifications/templates', false)
            ->assertSee('Live preview')
            ->assertSee('Toko Contoh')
            ->assertSee('Ayu')
            ->assertSee('ORD-EXAMPLE123');
    }

    public function test_order_created_enqueues_customer_notifications_when_toggle_enabled_and_target_exists(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $this->checkoutOrder($store, $product);

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_ORDER_CREATED)
            ->count());

        Queue::assertPushed(ProcessNotificationOutboxJob::class);
    }

    public function test_order_paid_enqueues_customer_and_merchant_notifications_where_configured(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertInstanceOf(PaymentAttempt::class, $attempt);

        app(FinalizeSuccessfulPaymentService::class)->finalize($attempt, [
            'provider_payment_request_id' => $attempt->provider_payment_request_id ?? 'paid-attempt-'.$attempt->id,
        ]);

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_ORDER_PAID)
            ->count());

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_MERCHANT_ORDER_PAID)
            ->count());
    }

    public function test_order_shipped_enqueues_only_when_tracking_data_exists(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertInstanceOf(PaymentAttempt::class, $attempt);
        app(FinalizeSuccessfulPaymentService::class)->finalize($attempt, []);

        $fulfillment = app(MerchantFulfillmentService::class);
        $fulfillment->markShipped($order->fresh());

        $this->assertSame(0, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_ORDER_SHIPPED)
            ->count());

        $fulfillment->saveTracking($order->fresh(), [
            'courier_name' => 'JNE',
            'tracking_number' => 'JNE123456789',
        ], true);

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_ORDER_SHIPPED)
            ->count());
    }

    public function test_order_expired_enqueues_correctly(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertInstanceOf(PaymentAttempt::class, $attempt);
        app(ExpirePaymentAttemptService::class)->expire($attempt);

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_ORDER_EXPIRED)
            ->count());
    }

    public function test_billing_invoice_created_enqueues_merchant_billing_notifications(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore();

        app(CreateSubscriptionPrepayOrderService::class)->create($store, 3);

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_BILLING_INVOICE_CREATED)
            ->count());
    }

    public function test_billing_invoice_reminder_enqueues_from_scheduler_path(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore(handle: 'billing-reminder-store', hostname: 'billing-reminder-store.localhost', createdAt: now()->subDays(6));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:enqueue-reminders')->assertExitCode(0);

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_BILLING_INVOICE_CREATED)
            ->count());

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER)
            ->count());
    }

    public function test_disabled_toggle_prevents_outbox_creation(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore();
        app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($store)->forceFill([
            'customer_whatsapp_enabled' => false,
            'customer_email_enabled' => false,
        ])->save();

        [$product] = $this->createCheckoutProduct($store);
        $this->checkoutOrder($store, $product);

        $this->assertSame(0, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_ORDER_CREATED)
            ->count());
    }

    public function test_inactive_effective_template_prevents_outbox_creation(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore();
        $settings = app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($store);
        $settings->forceFill([
            'customer_whatsapp_enabled' => false,
            'customer_email_enabled' => true,
        ])->save();

        $manager = app(ManageNotificationTemplatesService::class);
        $manager->saveAndApply($store, $this->routeKey(NotificationOutbox::EVENT_ORDER_CREATED, NotificationTemplate::CHANNEL_EMAIL), [
            'subject' => 'Bayar pesanan {{order_number}}',
            'body' => 'Silakan bayar lewat {{payment_link}} sebelum {{expiry_time}}.',
            'is_active' => false,
        ]);

        [$product] = $this->createCheckoutProduct($store);
        $this->checkoutOrder($store, $product);

        $this->assertSame(0, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_ORDER_CREATED)
            ->count());
    }

    public function test_queued_outbox_row_can_be_processed_to_sent_on_success(): void
    {
        config()->set('services.resend.key', 'test-resend-api-key');

        $store = $this->createPublishedStore();
        $store->notificationSettings()->update([
            'sender_display_name' => 'Tokoku Care',
            'reply_to_email' => 'care@tokoku.test',
        ]);

        $outbox = $this->createEmailOutbox($store, NotificationOutbox::EVENT_ORDER_PAID);

        $processed = app(ProcessNotificationOutboxService::class)->process($outbox);

        $this->assertSame(NotificationOutbox::STATUS_SENT, $processed->status);
        $this->assertNotNull($processed->sent_at);
        $this->assertNull($processed->last_error);
        $this->assertSame(1, (int) $processed->attempt_count);
        $this->assertSame('email_outbox_123', $processed->provider_message_id);
        $this->assertSame('resend', data_get($processed->payload_json, 'delivery_result.transport'));
        $this->assertSame('Tokoku Care', $processed->sender_name);
        $this->assertSame('notifications@shopindy.email', $processed->sender_email);
        $this->assertSame('care@tokoku.test', $processed->reply_to_email);

        Http::assertSent(function ($request) use ($outbox): bool {
            $payload = $request->data();

            return $request->url() === 'https://api.resend.com/emails'
                && $request->hasHeader('Authorization', 'Bearer test-resend-api-key')
                && data_get($payload, 'from') === 'Tokoku Care <notifications@shopindy.email>'
                && data_get($payload, 'to.0') === $outbox->recipient
                && data_get($payload, 'reply_to') === 'care@tokoku.test'
                && data_get($payload, 'subject') === 'Test subject'
                && str_contains((string) data_get($payload, 'text'), 'Test notification body')
                && str_contains((string) data_get($payload, 'html'), 'Test notification body');
        });
    }

    public function test_failed_send_increments_attempts_and_stores_error_without_marking_sent(): void
    {
        $store = $this->createPublishedStore();
        $outbox = $this->createEmailOutbox($store, NotificationOutbox::EVENT_ORDER_PAID);

        $mock = Mockery::mock(SendNotificationEmailService::class);
        $mock->shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('SMTP transport failed.'));

        $this->app->instance(SendNotificationEmailService::class, $mock);

        $processed = $this->app->make(ProcessNotificationOutboxService::class)->process($outbox);

        $this->assertSame(NotificationOutbox::STATUS_FAILED, $processed->status);
        $this->assertSame(1, (int) $processed->attempt_count);
        $this->assertNotNull($processed->failed_at);
        $this->assertNull($processed->sent_at);
        $this->assertSame('SMTP transport failed.', $processed->last_error);
    }

    public function test_local_dev_fake_whatsapp_mode_stays_truthful_and_does_not_pretend_production_delivery(): void
    {
        $store = $this->createPublishedStore();
        $outbox = NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_ORDER_PAID,
            'audience' => NotificationOutbox::AUDIENCE_CUSTOMER,
            'channel' => NotificationOutbox::CHANNEL_WHATSAPP,
            'language' => NotificationTemplate::LANGUAGE_ID,
            'recipient' => '081234567890',
            'subject' => null,
            'body' => 'Pesanan Anda sudah dibayar.',
            'target_type' => Order::class,
            'target_id' => 1,
            'dedupe_key' => 'wa-local-fake-'.$store->id,
            'payload_json' => [],
            'status' => NotificationOutbox::STATUS_PENDING,
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        $processed = app(ProcessNotificationOutboxService::class)->process($outbox);

        $this->assertSame(NotificationOutbox::STATUS_SENT, $processed->status);
        $this->assertSame('local-fake-wa-'.$outbox->id, $processed->provider_message_id);
        $this->assertTrue((bool) data_get($processed->payload_json, 'delivery_result.local_fake'));
        $this->assertSame('local_fake', data_get($processed->payload_json, 'delivery_result.transport'));
    }

    public function test_duplicate_enqueue_is_prevented_for_the_same_event_target_channel_and_variant(): void
    {
        Queue::fake();

        $store = $this->createPublishedStore(handle: 'dupes-store', hostname: 'dupes-store.localhost', createdAt: now()->subDays(6));
        $scheduler = app(MerchantBillingSchedulerService::class);
        $scheduler->generateRecurringInvoices();

        $invoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        $service = app(EnqueueNotificationOutboxService::class);
        $first = $service->billingInvoiceReminder($invoice, 'due_soon');
        $second = $service->billingInvoiceReminder($invoice, 'due_soon');

        $this->assertSame(2, $first);
        $this->assertSame(0, $second);
        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER)
            ->count());
    }

    public function test_domain_notification_enqueue_renders_catalog_defaults_and_creates_a_single_outbox_row(): void
    {
        $store = $this->createPublishedStore(handle: 'domain-store', hostname: 'domain-store.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-domain-1',
            'lifecycle_status' => 'pending_review',
            'is_storefront_ready' => false,
        ]);

        $created = app(EnqueueDomainNotificationOutboxService::class)->pendingReview($managedDomain, 'pending_review');

        $this->assertSame(1, $created);

        $outbox = NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW)
            ->firstOrFail();

        $this->assertSame('merchant', $outbox->audience);
        $this->assertSame('email', $outbox->channel);
        $this->assertSame($store->contact_email, $outbox->recipient);
        $this->assertStringContainsString($store->name, $outbox->body);
        $this->assertStringNotContainsString('{{store_name}}', $outbox->body);
    }

    private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost', $createdAt = null): Store
    {
        $store = Store::query()->create([
            'name' => 'Tokoku',
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => 'support@'.$handle.'.test',
            'contact_phone' => '628123456789',
        ]);

        if ($createdAt !== null) {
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

        app(StoreThemeService::class)->ensureForStore($store);
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store->fresh());
        app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($store->fresh());
        $this->prepareStoreShipping($store->fresh());

        return $store->fresh();
    }

    /**
     * @return array{0: Product, 1: ProductVariant}
     */
    private function createCheckoutProduct(Store $store): array
    {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Checkout Tee',
            'slug' => 'checkout-tee-'.$store->id,
            'description_html' => 'Checkout test product.',
            'product_type' => 'fashion',
            'has_variants' => false,
            'price_amount' => 110000,
            'weight_grams' => 200,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'CHECKOUT-'.$store->id,
            'price_amount' => 110000,
            'stock_on_hand' => 10,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        return [$product, $variant];
    }

    private function createMerchantAdmin(Store $store): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-merchant@example.com',
            'password' => 'merchant-pass',
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $user;
    }

    private function createMerchantStaff(Store $store): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-staff@example.com',
            'password' => 'merchant-pass',
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'staff',
            'permissions_json' => [],
        ]);

        return $user;
    }

    private function activateProviderForCheckout(Store $store): PaymentProviderAccount
    {
        $providerAccount = $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->first();

        if (! $providerAccount instanceof PaymentProviderAccount) {
            $defaults = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);
            $providerAccount = $defaults['provider_account'];
        }

        $providerAccount->requirementRows()->delete();
        $providerAccount->forceFill([
            'provider_account_id' => 'subacct-'.$store->id,
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'payments_enabled' => true,
            'payouts_enabled' => true,
            'provider_next_action' => null,
            'missing_requirements_json' => [],
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_READY,
            'webhook_configured_at' => now(),
            'last_webhook_received_at' => now(),
            'activated_at' => now(),
        ])->save();

        $profile = MerchantPaymentOnboardingProfile::query()->updateOrCreate(
            ['payment_provider_account_id' => $providerAccount->id],
            [
                'store_id' => $store->id,
                'business_name' => $store->name,
                'business_email' => $store->contact_email ?? 'payments@'.$store->handle.'.test',
                'status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            ],
        );

        MerchantPaymentPlatformReview::query()->updateOrCreate(
            ['payment_provider_account_id' => $providerAccount->id],
            [
                'store_id' => $store->id,
                'merchant_payment_onboarding_profile_id' => $profile->id,
                'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
                'submitted_at' => now(),
                'reviewed_at' => now(),
                'reviewed_by_user_id' => null,
                'rejection_note' => null,
            ],
        );

        $this->seedReadySplitRulesForStore($store);

        return $providerAccount->fresh();
    }

    private function seedReadySplitRulesForStore(Store $store): void
    {
        $ratesByMethod = collect(config('services.xendit.owned_payment_method_codes'))
            ->mapWithKeys(fn (string $methodCode): array => [$methodCode => '5.00'])
            ->all();

        foreach ($ratesByMethod as $methodCode => $commissionPercent) {
            $normalizedPercent = number_format((float) $commissionPercent, 2, '.', '');
            XenditSplitRule::query()->updateOrCreate([
                'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
                'environment_key' => app(XenditSplitRuleRegistryService::class)->environmentKey(),
                'method_code' => (string) $methodCode,
                'commission_percent' => $normalizedPercent,
                'currency' => 'IDR',
                'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            ], [
                'provider_split_rule_id' => 'splitru_'.strtolower((string) $methodCode).'_'.str_replace('.', '', $normalizedPercent),
                'sync_status' => XenditSplitRule::STATUS_READY,
                'last_synced_at' => now(),
                'last_error_message' => null,
            ]);
        }

        $subscription = app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        foreach ($ratesByMethod as $methodCode => $commissionPercent) {
            $subscription->subscriptionPlan->paymentMethodRates()->updateOrCreate([
                'method_code' => (string) $methodCode,
            ], [
                'commission_percent' => number_format((float) $commissionPercent, 2, '.', ''),
            ]);
        }
    }

    private function checkoutOrder(Store $store, Product $product): Order
    {
        $this->activateProviderForCheckout($store);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'checkout-'.$store->id.'@example.com',
            'name' => 'Checkout Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 1',
            'address_line2' => null,
            'payment_method_code' => 'DANA',
            ...$this->checkoutShippingFields(),
        ])->assertRedirect();

        return Order::query()->where('store_id', $store->id)->latest('id')->firstOrFail();
    }

    private function createEmailOutbox(Store $store, string $eventKey): NotificationOutbox
    {
        return NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => $eventKey,
            'audience' => NotificationOutbox::AUDIENCE_CUSTOMER,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => NotificationTemplate::LANGUAGE_ID,
            'recipient' => 'customer@example.com',
            'subject' => 'Test subject',
            'body' => 'Test notification body',
            'target_type' => Order::class,
            'target_id' => 1,
            'dedupe_key' => 'email-outbox-'.$store->id.'-'.$eventKey,
            'payload_json' => [],
            'status' => NotificationOutbox::STATUS_PENDING,
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);
    }

    private function routeKey(string $eventKey, string $channel, string $language = NotificationTemplate::LANGUAGE_ID): string
    {
        return app(NotificationEventCatalog::class)->routeKey($eventKey, $channel, $language);
    }

    private function storeTemplateKey(Store $store, string $eventKey, string $channel, string $language): string
    {
        return app(EnsureStoreNotificationDefaultsService::class)->storeTemplateKey($store, $eventKey, $channel, $language);
    }

    private function overrideTemplate(Store $store, string $eventKey, string $channel, string $language = NotificationTemplate::LANGUAGE_ID): ?NotificationTemplate
    {
        return NotificationTemplate::query()
            ->where('template_key', $this->storeTemplateKey($store, $eventKey, $channel, $language))
            ->first();
    }

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    private function tenantUrl(string $path, string $hostname = 'tokoku.localhost'): string
    {
        return 'http://'.$hostname.'/'.ltrim($path, '/');
    }
}
