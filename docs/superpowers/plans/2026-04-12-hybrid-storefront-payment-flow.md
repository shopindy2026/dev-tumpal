# Hybrid Storefront Payment Flow Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add merchant-controlled exact payment methods to Shopindy checkout and deliver a hybrid post-submit payment flow where QRIS and supported virtual-account methods render locally while redirect-style methods continue through Xendit.

**Architecture:** Introduce one exact-method catalog plus one store-scoped enablement table as the new payment-method truth. Route checkout through a bounded storefront runtime resolver that chooses either Session or Payment Request per selected method, then present the result on `/orders/{orderNumber}` using either local instructions or a one-time redirect processing state.

**Tech Stack:** Laravel, Eloquent, Blade storefront, Filament admin, TailwindCSS, Alpine.js, PHPUnit feature tests, Xendit API adapter services

---

## File structure and responsibilities

- Create `app/Services/XenditOwnedPaymentMethodCatalogService.php`
  - Single source of truth for exact Xendit method codes, labels, family grouping, and runtime classification.
- Create `database/migrations/2026_04_12_190000_create_store_payment_method_settings_table.php`
  - Store-scoped exact method enablement persistence.
- Create `app/Models/StorePaymentMethodSetting.php`
  - Store-scoped exact method setting model.
- Create `app/Services/StorePaymentMethodSettingService.php`
  - Ensures default enabled methods, updates store-specific enabled methods, enforces at least one enabled method.
- Create `database/migrations/2026_04_12_191000_add_storefront_instruction_fields_to_payment_attempts_table.php`
  - Adds bounded storefront payment-presentation fields to payment attempts.
- Create `app/Services/StorefrontPaymentRuntimeResolverService.php`
  - Resolves selected method into `session` or `payment_request` runtime and normalized presentation metadata.
- Create `app/Services/StorefrontOrderPaymentPresentationService.php`
  - Builds `/orders/{orderNumber}` page state: local instruction, redirect processing, or standard payment status.
- Create `tests/Feature/StorefrontHybridPaymentFlowTest.php`
  - Covers checkout method selection, local QR/VA rendering, and one-time redirect behavior.
- Modify `config/services.php`
  - Keep platform-supported exact methods explicit and stable.
- Modify `app/Services/XenditOwnedPaymentRuntimeConfigService.php`
  - Stop serving family preference truth; expose exact configured method codes.
- Modify `app/Http/Controllers/Admin/PaymentSettingsController.php`
  - Save exact enabled methods per store.
- Modify `app/Services/MerchantPaymentStatusService.php`
  - Surface exact enabled methods for merchant admin.
- Modify `app/Services/PlatformCoreOpsService.php`
  - Surface exact enabled methods and runtime class summaries for platform diagnostics.
- Modify `resources/views/filament/pages/payments.blade.php`
  - Replace family preference controls with exact method enable/disable controls.
- Modify `resources/views/filament/platform/pages/store-profile.blade.php`
  - Show enabled exact methods and runtime class support truth.
- Modify `app/Http/Controllers/Storefront/CheckoutController.php`
  - Validate selected method and keep redirect target on `/orders/{orderNumber}`.
- Modify `app/Services/CheckoutSubmitService.php`
  - Accept selected method, persist it on the created attempt, and call the runtime resolver.
- Modify `app/Services/CreatePaymentAttemptService.php`
  - Accept resolved runtime plan and persist storefront instruction payload.
- Modify `app/Services/XenditCreatePaymentService.php`
  - Restrict Session `allowed_payment_channels` to the selected method.
- Modify `app/Services/XenditCreatePaymentRequestService.php`
  - Accept selected method, normalize local instruction payload, and fall back cleanly when instruction data is incomplete.
- Modify `app/Services/RetryOrderPaymentService.php`
  - Reuse the latest selected method when generating a fresh attempt.
- Modify `app/Http/Controllers/Storefront/OrderStatusController.php`
  - Use the new presentation service and first-arrival redirect gate.
- Modify `resources/views/storefront/themes/minimal/pages/checkout.blade.php`
  - Add customer-visible exact payment method selector.
- Modify `resources/views/storefront/shared/orders/status.blade.php`
  - Render local QR/VA instructions or one-time redirect processing state.
- Modify `resources/views/storefront/shared/orders/detail.blade.php`
  - Keep customer account order detail aligned with selected method truth.
- Modify `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
  - Cover exact per-store enabled methods and “at least one” validation.
- Modify `tests/Feature/PlatformAdminCoreOpsTest.php`
  - Cover platform diagnostics for exact enabled methods.
- Modify `tests/Feature/PaymentCoreDomainTest.php`
  - Cover checkout-selected method validation and Session restriction to one channel.
- Modify `tests/Feature/XenditAdapterIntegrationTest.php`
  - Cover runtime resolver behavior, local-instruction payload persistence, and fallback behavior.
- Modify `tests/Feature/CustomerAccountGuestTrackingTest.php`
  - Keep `/orders/{orderNumber}` and account order detail truthful after hybrid flow changes.

### Task 1: Add exact method catalog and store-scoped enablement persistence

**Files:**
- Create: `app/Services/XenditOwnedPaymentMethodCatalogService.php`
- Create: `database/migrations/2026_04_12_190000_create_store_payment_method_settings_table.php`
- Create: `app/Models/StorePaymentMethodSetting.php`
- Create: `app/Services/StorePaymentMethodSettingService.php`
- Modify: `config/services.php`
- Modify: `app/Services/XenditOwnedPaymentRuntimeConfigService.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] **Step 1: Write the failing persistence tests**

```php
public function test_store_payment_method_settings_default_all_platform_methods_to_enabled(): void
{
    $merchant = User::factory()->create();
    $store = $this->createStoreForUser($merchant, 'tokoku');

    $this->actingAs($merchant)->get('/admin/settings/payments')->assertOk();

    $this->assertDatabaseHas('store_payment_method_settings', [
        'store_id' => $store->id,
        'method_code' => 'QRIS',
        'is_enabled' => true,
    ]);
    $this->assertDatabaseHas('store_payment_method_settings', [
        'store_id' => $store->id,
        'method_code' => 'BCA_VIRTUAL_ACCOUNT',
        'is_enabled' => true,
    ]);
}

public function test_store_payment_method_settings_cannot_disable_every_method(): void
{
    $merchant = User::factory()->create();
    $this->createStoreForUser($merchant, 'tokoku');

    $this->actingAs($merchant)
        ->post('/admin/settings/payments/method-settings', [
            'enabled_method_codes' => [],
        ])
        ->assertSessionHasErrors('enabled_method_codes');
}
```

- [ ] **Step 2: Run the targeted test and confirm failure**

Run:

```bash
php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php --filter=store_payment_method_settings
```

Expected:

```text
FAIL  Tests\Feature\MerchantPaymentsSettingsDomainsTest
  Unknown table or route / missing payment method settings assertions
```

- [ ] **Step 3: Add the exact method catalog service**

```php
final class XenditOwnedPaymentMethodCatalogService
{
    public function supportedMethods(): array
    {
        return [
            ['code' => 'QRIS', 'label' => 'QRIS', 'family' => 'QR Codes', 'runtime_class' => 'local_render'],
            ['code' => 'BCA_VIRTUAL_ACCOUNT', 'label' => 'BCA Virtual Account', 'family' => 'Virtual Accounts', 'runtime_class' => 'local_render'],
            ['code' => 'BNI_VIRTUAL_ACCOUNT', 'label' => 'BNI Virtual Account', 'family' => 'Virtual Accounts', 'runtime_class' => 'local_render'],
            ['code' => 'BRI_DIRECT_DEBIT', 'label' => 'BRI Direct Debit', 'family' => 'Direct Debit', 'runtime_class' => 'redirect'],
            ['code' => 'DANA', 'label' => 'DANA', 'family' => 'E-wallets', 'runtime_class' => 'redirect'],
            ['code' => 'SHOPEEPAY', 'label' => 'ShopeePay', 'family' => 'E-wallets', 'runtime_class' => 'redirect'],
        ];
    }
}
```

- [ ] **Step 4: Add the store-scoped settings persistence**

```php
Schema::create('store_payment_method_settings', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('store_id')->constrained()->cascadeOnDelete();
    $table->string('method_code', 80);
    $table->boolean('is_enabled')->default(true);
    $table->timestamps();

    $table->unique(['store_id', 'method_code']);
});
```

```php
final class StorePaymentMethodSettingService
{
    public function enabledMethodCodes(Store $store): array
    {
        return $this->ensureDefaults($store)
            ->where('is_enabled', true)
            ->pluck('method_code')
            ->values()
            ->all();
    }

    public function updateEnabledMethodCodes(Store $store, array $codes): void
    {
        if ($codes === []) {
            throw ValidationException::withMessages([
                'enabled_method_codes' => 'At least one payment method must remain enabled.',
            ]);
        }
    }
}
```

- [ ] **Step 5: Re-run the targeted test and confirm it passes**

Run:

```bash
php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php --filter=store_payment_method_settings
```

Expected:

```text
PASS  Tests\Feature\MerchantPaymentsSettingsDomainsTest
```

- [ ] **Step 6: Commit**

```bash
git add config/services.php app/Services/XenditOwnedPaymentRuntimeConfigService.php app/Services/XenditOwnedPaymentMethodCatalogService.php app/Services/StorePaymentMethodSettingService.php app/Models/StorePaymentMethodSetting.php database/migrations/2026_04_12_190000_create_store_payment_method_settings_table.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
git commit -m "feat: add exact store payment method settings"
```

### Task 2: Replace merchant/platform family preferences with exact enabled methods

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/Admin/PaymentSettingsController.php`
- Modify: `app/Services/MerchantPaymentStatusService.php`
- Modify: `app/Services/PlatformCoreOpsService.php`
- Modify: `resources/views/filament/pages/payments.blade.php`
- Modify: `resources/views/filament/platform/pages/store-profile.blade.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`

- [ ] **Step 1: Write the failing merchant/platform UI tests**

```php
public function test_merchant_payments_settings_page_renders_exact_method_checkboxes(): void
{
    $merchant = User::factory()->create();
    $this->createStoreForUser($merchant, 'tokoku');

    $this->actingAs($merchant)
        ->get('/admin/settings/payments')
        ->assertSee('BCA Virtual Account')
        ->assertSee('QRIS')
        ->assertSee('name="enabled_method_codes[]"', false)
        ->assertDontSee('Preferred for your store');
}

public function test_platform_store_profile_shows_exact_enabled_methods(): void
{
    $platformAdmin = User::factory()->platformAdmin()->create();
    $store = $this->createPublishedStore('ops-store', 'ops-store.localhost', User::factory()->create());

    $response = $this->actingAs($platformAdmin)->get($this->centralUrl('/platform/stores/'.$store->id));

    $response->assertSee('Enabled payment methods');
}
```

- [ ] **Step 2: Run the targeted tests and confirm failure**

Run:

```bash
php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/PlatformAdminCoreOpsTest.php --filter=payment
```

Expected:

```text
FAIL  merchant UI still shows Preferred / Not preferred family controls
```

- [ ] **Step 3: Add bounded merchant save route and controller action**

```php
Route::post('/settings/payments/method-settings', [PaymentSettingsController::class, 'updateMethodSettings'])
    ->name('settings.payments.method-settings.update');
```

```php
public function updateMethodSettings(Request $request, StorePaymentMethodSettingService $service): RedirectResponse
{
    $validated = $request->validate([
        'enabled_method_codes' => ['required', 'array', 'min:1'],
        'enabled_method_codes.*' => ['required', 'string', 'max:80'],
    ]);

    $service->updateEnabledMethodCodes($request->user()->currentStore, $validated['enabled_method_codes']);

    return redirect('/admin/settings/payments')->with('status', 'Payment methods updated.');
}
```

- [ ] **Step 4: Replace the merchant/platform read-model truth**

```php
'paymentMethods' => $this->storePaymentMethodSettingService->groupedMethods($store),
'paymentMethodControlTruth' => [
    'headline' => 'Choose which payment methods customers can use during checkout',
    'body' => 'These controls are scoped to this store only.',
],
```

- [ ] **Step 5: Update the merchant and platform views**

```blade
@foreach ($paymentMethods as $group)
    <div class="space-y-3">
        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $group['family'] }}</h3>
        @foreach ($group['methods'] as $method)
            <label class="flex items-center justify-between rounded-xl border border-gray-200 bg-white px-4 py-3">
                <span>{{ $method['label'] }}</span>
                <input type="checkbox" name="enabled_method_codes[]" value="{{ $method['code'] }}" @checked($method['enabled'])>
            </label>
        @endforeach
    </div>
@endforeach
```

- [ ] **Step 6: Re-run the targeted tests and confirm they pass**

Run:

```bash
php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/PlatformAdminCoreOpsTest.php --filter=payment
```

Expected:

```text
PASS  MerchantPaymentsSettingsDomainsTest
PASS  PlatformAdminCoreOpsTest
```

- [ ] **Step 7: Commit**

```bash
git add routes/web.php app/Http/Controllers/Admin/PaymentSettingsController.php app/Services/MerchantPaymentStatusService.php app/Services/PlatformCoreOpsService.php resources/views/filament/pages/payments.blade.php resources/views/filament/platform/pages/store-profile.blade.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/PlatformAdminCoreOpsTest.php
git commit -m "feat: surface exact merchant payment methods"
```

### Task 3: Add storefront checkout method selection and validation

**Files:**
- Modify: `app/Http/Controllers/Storefront/CheckoutController.php`
- Modify: `app/Services/CheckoutSubmitService.php`
- Modify: `resources/views/storefront/themes/minimal/pages/checkout.blade.php`
- Create: `tests/Feature/StorefrontHybridPaymentFlowTest.php`
- Modify: `tests/Feature/PaymentCoreDomainTest.php`

- [ ] **Step 1: Write the failing storefront checkout tests**

```php
public function test_checkout_lists_only_methods_enabled_for_the_store(): void
{
    $store = $this->createPublishedStore();
    app(StorePaymentMethodSettingService::class)->updateEnabledMethodCodes($store, ['QRIS', 'BCA_VIRTUAL_ACCOUNT']);

    $this->get($this->tenantUrl('/checkout'))
        ->assertSee('QRIS')
        ->assertSee('BCA Virtual Account')
        ->assertDontSee('ShopeePay');
}

public function test_checkout_requires_payment_method_code(): void
{
    $store = $this->createPublishedStore();

    $this->post($this->tenantUrl('/checkout'), [
        'email' => 'shopper@example.com',
        'name' => 'Shopper Example',
        'phone' => '081234567890',
        'address_line1' => 'Jl. Merdeka No. 10',
        ...$this->checkoutShippingFields(),
    ])->assertSessionHasErrors('payment_method_code');
}

private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost'): Store
{
    $store = Store::query()->create([
        'name' => ucfirst(str_replace('-', ' ', $handle)),
        'handle' => $handle,
        'category_primary' => 'fashion',
        'storefront_mode' => 'catalog',
        'status' => 'published',
        'contact_email' => 'support@'.$handle.'.test',
        'contact_phone' => '628123456789',
    ]);

    StoreDomain::query()->create([
        'store_id' => $store->id,
        'hostname' => $hostname,
        'type' => 'identity',
        'is_primary' => true,
        'status' => 'active',
        'is_apex' => false,
    ]);

    app(StoreThemeService::class)->ensureForStore($store);
    app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store);
    $this->prepareStoreShipping($store);

    return $store;
}

private function tenantUrl(string $path, string $hostname = 'tokoku.localhost'): string
{
    return 'http://'.$hostname.$path;
}
```

- [ ] **Step 2: Run the targeted tests and confirm failure**

Run:

```bash
php artisan test tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/PaymentCoreDomainTest.php --filter=checkout
```

Expected:

```text
FAIL  payment_method_code field missing from checkout validation and view
```

- [ ] **Step 3: Add exact method selection to checkout**

```php
$validated = $request->validate([
    'email' => ['required', 'string', 'email', 'max:190'],
    'name' => ['required', 'string', 'max:120'],
    'phone' => ['required', 'string', 'max:40'],
    'address_line1' => ['required', 'string', 'max:255'],
    'payment_method_code' => ['required', 'string', 'max:80'],
    'shipping_destination_payload' => ['required', 'string', 'max:4000'],
    'shipping_courier_code' => ['required', 'string', 'max:40'],
    'shipping_service_code' => ['required', 'string', 'max:80'],
]);
```

```blade
@foreach ($checkoutPaymentMethods as $method)
    <label class="flex items-center gap-3 rounded-[1.25rem] border border-slate-200 bg-slate-50 px-4 py-4">
        <input type="radio" name="payment_method_code" value="{{ $method['code'] }}" @checked(old('payment_method_code', $defaultPaymentMethodCode) === $method['code'])>
        <span>
            <span class="block font-semibold text-slate-950">{{ $method['label'] }}</span>
            <span class="block text-sm text-slate-500">{{ $method['family'] }}</span>
        </span>
    </label>
@endforeach
```

- [ ] **Step 4: Pass the selected method into checkout submission**

```php
$order = $checkoutSubmitService->submit($this->currentStore(), $validated, [
    'selected_payment_method_code' => $validated['payment_method_code'],
    'utm_source' => $request->query('utm_source'),
]);
```

- [ ] **Step 5: Re-run the targeted tests and confirm they pass**

Run:

```bash
php artisan test tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/PaymentCoreDomainTest.php --filter=checkout
```

Expected:

```text
PASS  checkout now renders and validates merchant-enabled specific methods
```

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Storefront/CheckoutController.php app/Services/CheckoutSubmitService.php resources/views/storefront/themes/minimal/pages/checkout.blade.php tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/PaymentCoreDomainTest.php
git commit -m "feat: add checkout payment method selection"
```

### Task 4: Add hybrid runtime resolver and persist storefront instruction truth

**Files:**
- Create: `database/migrations/2026_04_12_191000_add_storefront_instruction_fields_to_payment_attempts_table.php`
- Create: `app/Services/StorefrontPaymentRuntimeResolverService.php`
- Modify: `app/Models/PaymentAttempt.php`
- Modify: `app/Services/CreatePaymentAttemptService.php`
- Modify: `app/Services/XenditCreatePaymentService.php`
- Modify: `app/Services/XenditCreatePaymentRequestService.php`
- Modify: `app/Services/RetryOrderPaymentService.php`
- Modify: `tests/Feature/XenditAdapterIntegrationTest.php`
- Modify: `tests/Feature/PaymentCoreDomainTest.php`

- [ ] **Step 1: Write the failing runtime tests**

```php
public function test_session_runtime_restricts_allowed_channels_to_the_selected_method(): void
{
    $context = $this->createXenditPaymentCoreContext();

    $attempt = app(CreatePaymentAttemptService::class)->create(
        $context['order'],
        $context['payment_intent'],
        $context['provider_account'],
        null,
        ['runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION, 'channel_code' => 'DANA']
    );

    Http::assertSent(fn (HttpRequest $request) =>
        $request->url() === 'https://api.xendit.test/sessions'
        && (json_decode($request->body(), true)['allowed_payment_channels'] ?? null) === ['DANA']
    );
}

public function test_qris_payment_request_persists_local_instruction_payload(): void
{
    $context = $this->createXenditPaymentCoreContext();

    $attempt = app(CreatePaymentAttemptService::class)->create(
        $context['order'],
        $context['payment_intent'],
        $context['provider_account'],
        null,
        ['runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST, 'channel_code' => 'QRIS']
    );

    $this->assertSame('QRIS', $attempt->xendit_channel_code);
    $this->assertSame('local_render', $attempt->customer_instruction_mode);
    $this->assertSame('QR_STRING', data_get($attempt->customer_instruction_payload_json, 'descriptor'));
}
```

- [ ] **Step 2: Run the targeted tests and confirm failure**

Run:

```bash
php artisan test tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/PaymentCoreDomainTest.php --filter=selected_method
```

Expected:

```text
FAIL  session still sends full channel list and payment request does not persist normalized instruction payload
```

- [ ] **Step 3: Add bounded payment-attempt presentation fields**

```php
Schema::table('payment_attempts', function (Blueprint $table): void {
    $table->string('customer_instruction_mode', 40)->nullable()->after('xendit_channel_code');
    $table->json('customer_instruction_payload_json')->nullable()->after('customer_instruction_mode');
});
```

```php
protected $fillable = [
    'xendit_channel_code',
    'customer_instruction_mode',
    'customer_instruction_payload_json',
];
```

- [ ] **Step 4: Add the runtime resolver and wire it through attempt creation**

```php
final class StorefrontPaymentRuntimeResolverService
{
    public function resolve(string $methodCode): array
    {
        return match ($this->catalog->method($methodCode)['runtime_class']) {
            'local_render' => [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => $methodCode,
            ],
            default => [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => $methodCode,
            ],
        };
    }
}
```

```php
'allowed_payment_channels' => [$channelCode],
```

- [ ] **Step 5: Normalize local instruction payload from Payment Request**

```php
return [
    'customer_instruction_mode' => $localInstruction !== null ? 'local_render' : 'redirect',
    'customer_instruction_payload_json' => $localInstruction,
    'provider_checkout_url' => $localInstruction === null ? $this->redirectUrl($data) : null,
];
```

Use a normalized payload shape such as:

```php
[
    'type' => 'qris',
    'descriptor' => 'QR_STRING',
    'value' => '000201...',
    'expires_at' => '2026-04-13T10:00:00+00:00',
]
```

- [ ] **Step 6: Preserve the last selected method on retry**

```php
$selectedChannelCode = $lockedOrder->latestVisiblePaymentAttempt()?->xendit_channel_code;
$runtimePlan = $selectedChannelCode
    ? $this->storefrontPaymentRuntimeResolverService->resolve($selectedChannelCode)
    : ['runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION];
```

- [ ] **Step 7: Re-run the targeted tests and confirm they pass**

Run:

```bash
php artisan test tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/PaymentCoreDomainTest.php --filter=selected_method
```

Expected:

```text
PASS  hybrid runtime resolver chooses session vs payment request correctly
```

- [ ] **Step 8: Commit**

```bash
git add app/Models/PaymentAttempt.php app/Services/StorefrontPaymentRuntimeResolverService.php app/Services/CreatePaymentAttemptService.php app/Services/XenditCreatePaymentService.php app/Services/XenditCreatePaymentRequestService.php app/Services/RetryOrderPaymentService.php database/migrations/2026_04_12_191000_add_storefront_instruction_fields_to_payment_attempts_table.php tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/PaymentCoreDomainTest.php
git commit -m "feat: add hybrid storefront payment runtime resolver"
```

### Task 5: Render local instructions on `/orders/{orderNumber}` and add one-time redirect processing

**Files:**
- Create: `app/Services/StorefrontOrderPaymentPresentationService.php`
- Modify: `app/Http/Controllers/Storefront/OrderStatusController.php`
- Modify: `resources/views/storefront/shared/orders/status.blade.php`
- Modify: `resources/views/storefront/shared/orders/detail.blade.php`
- Modify: `tests/Feature/StorefrontHybridPaymentFlowTest.php`
- Modify: `tests/Feature/CustomerAccountGuestTrackingTest.php`

- [ ] **Step 1: Write the failing order-page tests**

```php
public function test_qris_order_page_renders_local_payment_instructions(): void
{
    [$order] = $this->createOrderWithPresentationAttempt('QRIS', 'local_render', [
        'type' => 'qris',
        'descriptor' => 'QR_STRING',
        'value' => '000201...',
        'expires_at' => now()->addHour()->toIso8601String(),
    ]);

    $this->get($this->tenantUrl('/orders/'.$order->order_number))
        ->assertSee('Scan this QR code')
        ->assertSee('QRIS')
        ->assertSee('IDR');
}

public function test_redirect_style_method_auto_redirects_only_once(): void
{
    [$order] = $this->createOrderWithPresentationAttempt('DANA', 'redirect', null, 'https://checkout.xendit.test/dana-123');

    $this->get($this->tenantUrl('/orders/'.$order->order_number))
        ->assertSee('Payment processing')
        ->assertSee('Redirecting you to secure payment');

    $this->get($this->tenantUrl('/orders/'.$order->order_number))
        ->assertSee('Continue payment')
        ->assertDontSee('Redirecting you to secure payment');
}

private function createOrderWithPresentationAttempt(
    string $channelCode,
    string $instructionMode,
    ?array $instructionPayload,
    ?string $providerCheckoutUrl = null,
): array {
    $store = $this->createPublishedStore();
    [$product] = $this->createCheckoutProduct($store);
    $order = $this->checkoutOrder($store, $product);
    $attempt = $order->fresh()->latestVisiblePaymentAttempt();

    $attempt->forceFill([
        'xendit_channel_code' => $channelCode,
        'customer_instruction_mode' => $instructionMode,
        'customer_instruction_payload_json' => $instructionPayload,
        'provider_checkout_url' => $providerCheckoutUrl,
    ])->save();

    return [$order->fresh(), $attempt->fresh()];
}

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
        'payment_method_code' => 'QRIS',
        ...$this->checkoutShippingFields(),
    ])->assertRedirect();

    return Order::query()->where('store_id', $store->id)->latest('id')->firstOrFail();
}

private function primaryHostname(Store $store): string
{
    return (string) $store->domains()->where('is_primary', true)->value('hostname');
}

private function activateProviderForCheckout(Store $store): PaymentProviderAccount
{
    $providerAccount = app(CreateSubAccountService::class)->provisionForStore(
        $store,
        EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
    );

    $providerAccount->forceFill([
        'status' => PaymentProviderAccount::STATUS_ACTIVE,
        'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
        'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
        'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
        'payments_enabled' => true,
        'payouts_enabled' => true,
        'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_READY,
        'webhook_configured_at' => now(),
        'last_webhook_received_at' => now(),
        'activated_at' => now(),
    ])->save();

    MerchantPaymentPlatformReview::query()->updateOrCreate(
        ['payment_provider_account_id' => $providerAccount->id],
        [
            'store_id' => $store->id,
            'merchant_payment_onboarding_profile_id' => null,
            'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
            'submitted_at' => now(),
            'reviewed_at' => now(),
        ],
    );

    return $providerAccount->fresh();
}
```

- [ ] **Step 2: Run the targeted tests and confirm failure**

Run:

```bash
php artisan test tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/CustomerAccountGuestTrackingTest.php --filter=order_page
```

Expected:

```text
FAIL  order page still only shows generic hosted checkout summary
```

- [ ] **Step 3: Add the presentation service**

```php
final class StorefrontOrderPaymentPresentationService
{
    public function build(Order $order, ?PaymentAttempt $attempt, Request $request): array
    {
        if ($attempt?->customer_instruction_mode === 'local_render') {
            return ['page_mode' => 'local_instruction', 'instruction' => $attempt->customer_instruction_payload_json];
        }

        if ($this->shouldAutoRedirect($order, $attempt, $request)) {
            return ['page_mode' => 'redirect_processing', 'redirect_url' => $attempt->provider_checkout_url];
        }

        return ['page_mode' => 'standard_status'];
    }
}
```

- [ ] **Step 4: Gate the one-time redirect with session state**

```php
$sessionKey = sprintf('storefront.order-payment.redirected.%d.%d', $order->id, $attempt->id);

if (! $request->session()->get($sessionKey)) {
    $request->session()->put($sessionKey, true);

    return true;
}

return false;
```

- [ ] **Step 5: Update the storefront order views**

```blade
@if ($paymentPresentation['page_mode'] === 'redirect_processing')
    <div x-data="{ started: false }" x-init="if (! started) { started = true; setTimeout(() => window.location.href = '{{ $paymentPresentation['redirect_url'] }}', 900) }">
        <h2 class="text-3xl font-semibold tracking-tight text-slate-950">Payment processing</h2>
        <p class="mt-2 text-sm leading-7 text-slate-600">Redirecting you to secure payment...</p>
        <a href="{{ $paymentPresentation['redirect_url'] }}" class="sf-button-primary mt-4 inline-flex">Continue now</a>
    </div>
@elseif ($paymentPresentation['page_mode'] === 'local_instruction')
    @include('storefront.shared.orders.partials.local-payment-instruction', ['instruction' => $paymentPresentation['instruction']])
@endif
```

- [ ] **Step 6: Re-run the targeted tests and confirm they pass**

Run:

```bash
php artisan test tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/CustomerAccountGuestTrackingTest.php --filter=order_page
```

Expected:

```text
PASS  local instruction and one-time redirect behavior works
```

- [ ] **Step 7: Commit**

```bash
git add app/Services/StorefrontOrderPaymentPresentationService.php app/Http/Controllers/Storefront/OrderStatusController.php resources/views/storefront/shared/orders/status.blade.php resources/views/storefront/shared/orders/detail.blade.php tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/CustomerAccountGuestTrackingTest.php
git commit -m "feat: add hybrid storefront order payment page"
```

### Task 6: Run regression verification and prove no drift in payment core

**Files:**
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`
- Test: `tests/Feature/StorefrontHybridPaymentFlowTest.php`
- Test: `tests/Feature/PaymentCoreDomainTest.php`
- Test: `tests/Feature/XenditAdapterIntegrationTest.php`
- Test: `tests/Feature/CustomerAccountGuestTrackingTest.php`
- Test: `tests/Feature/MerchantFinanceOperationsTest.php`
- Test: `tests/Feature/MerchantReturnsRefundsUiTest.php`

- [ ] **Step 1: Clear and rebuild compiled Blade views**

Run:

```bash
php artisan view:clear
php artisan view:cache
```

Expected:

```text
Compiled views cleared successfully.
Blade templates cached successfully.
```

- [ ] **Step 2: Run the directly affected merchant/platform/runtime suites**

Run:

```bash
php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/PlatformAdminCoreOpsTest.php tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/PaymentCoreDomainTest.php tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/CustomerAccountGuestTrackingTest.php
```

Expected:

```text
PASS  all directly affected payment settings, checkout, runtime, and order-page tests
```

- [ ] **Step 3: Run finance/refund regression suites touched indirectly by attempt/runtime changes**

Run:

```bash
php artisan test tests/Feature/MerchantFinanceOperationsTest.php tests/Feature/MerchantReturnsRefundsUiTest.php
```

Expected:

```text
PASS  no refund/payout/ledger regressions from hybrid storefront payment changes
```

- [ ] **Step 4: Final consistency check**

Confirm these business truths remain intact before closing:

```text
- Owned account model unchanged
- merchant-scoped settings remain store-scoped
- at least one payment method stays enabled
- selected method restricts the runtime request
- QRIS and supported VA methods only render locally when provider payload is sufficient
- redirect-style methods only auto-redirect on first fresh arrival
- payment success still depends on provider/webhook truth
```

- [ ] **Step 5: Commit**

```bash
git add tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/PlatformAdminCoreOpsTest.php tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/PaymentCoreDomainTest.php tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/CustomerAccountGuestTrackingTest.php tests/Feature/MerchantFinanceOperationsTest.php tests/Feature/MerchantReturnsRefundsUiTest.php
git commit -m "test: verify hybrid storefront payment flow regressions"
```
