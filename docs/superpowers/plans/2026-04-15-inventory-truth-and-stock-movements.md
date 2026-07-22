# Inventory Truth and Stock Movements Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Persist product inventory tracking and record truthful stock movement history for manual edits, reservations, payment consumption, expiry releases, retry re-reservations, and return restocks.

**Architecture:** Add a product-level `track_inventory` field plus an immutable `stock_movements` ledger. Existing services keep ownership of checkout, retry, payment-finalization, and return rules, while a shared movement-writer service standardizes event recording and before/after snapshots in the same transaction.

**Tech Stack:** Laravel, Eloquent models, MySQL migrations, Filament merchant admin, PHPUnit feature tests

---

## File Structure

- Create: `database/migrations/2026_04_15_000200_add_track_inventory_to_products_and_create_stock_movements_table.php`
- Create: `app/Models/StockMovement.php`
- Create: `app/Services/StockMovementRecorder.php`
- Modify: `app/Models/Product.php`
- Modify: `app/Models/ProductVariant.php`
- Modify: `app/Http/Controllers/Admin/ProductController.php`
- Modify: `app/Services/CheckoutSubmitService.php`
- Modify: `app/Services/RetryOrderPaymentService.php`
- Modify: `app/Services/ExpirePaymentAttemptService.php`
- Modify: `app/Services/FinalizeSuccessfulPaymentService.php`
- Modify: `app/Services/ReturnCompletionService.php`
- Modify: `tests/Feature/ProductManagementTest.php`
- Modify: `tests/Feature/PaymentCoreDomainTest.php`
- Modify: `tests/Feature/MerchantOrderOperationsTest.php`
- Modify: `tests/Feature/MerchantReturnsRefundsUiTest.php`

### Task 1: Add schema for inventory tracking and stock movements

**Files:**
- Create: `database/migrations/2026_04_15_000200_add_track_inventory_to_products_and_create_stock_movements_table.php`
- Test: `tests/Feature/PaymentCoreDomainTest.php`

- [ ] **Step 1: Write the failing test**

Add a schema test to `tests/Feature/PaymentCoreDomainTest.php`:

```php
public function test_inventory_tracking_and_stock_movements_schema_exist(): void
{
    $this->assertTrue(Schema::hasColumn('products', 'track_inventory'));
    $this->assertTrue(Schema::hasTable('stock_movements'));
    $this->assertTrue(Schema::hasColumns('stock_movements', [
        'store_id',
        'product_id',
        'variant_id',
        'actor_user_id',
        'event_type',
        'quantity_delta',
        'stock_before',
        'stock_after',
        'reserved_before',
        'reserved_after',
        'reference_type',
        'reference_id',
        'notes',
        'metadata_json',
    ]));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/PaymentCoreDomainTest.php --filter=inventory_tracking_and_stock_movements_schema_exist`
Expected: FAIL because `products.track_inventory` and `stock_movements` do not exist yet.

- [ ] **Step 3: Write minimal implementation**

Create `database/migrations/2026_04_15_000200_add_track_inventory_to_products_and_create_stock_movements_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('track_inventory')->default(true)->after('has_variants');
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 40);
            $table->integer('quantity_delta');
            $table->integer('stock_before');
            $table->integer('stock_after');
            $table->integer('reserved_before')->default(0);
            $table->integer('reserved_after')->default(0);
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'created_at']);
            $table->index(['product_id', 'created_at']);
            $table->index(['variant_id', 'created_at']);
            $table->index(['actor_user_id', 'created_at']);
            $table->index(['event_type', 'created_at']);
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('track_inventory');
        });
    }
};
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/PaymentCoreDomainTest.php --filter=inventory_tracking_and_stock_movements_schema_exist`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_04_15_000200_add_track_inventory_to_products_and_create_stock_movements_table.php tests/Feature/PaymentCoreDomainTest.php
git commit -m "feat: add stock movement schema"
```

### Task 2: Add model and recorder service

**Files:**
- Create: `app/Models/StockMovement.php`
- Create: `app/Services/StockMovementRecorder.php`
- Modify: `app/Models/Product.php`
- Modify: `app/Models/ProductVariant.php`
- Test: `tests/Feature/ProductManagementTest.php`

- [ ] **Step 1: Write the failing test**

Add a test to `tests/Feature/ProductManagementTest.php`:

```php
public function test_creating_simple_product_persists_track_inventory_default_true(): void
{
    $user = User::factory()->create();
    $store = $this->createStoreForUser($user, 'tokoku');

    $this->actingAs($user)->post('/admin/products', [
        'title' => 'Tracked Product',
        'kode_barang' => 'TRK-001',
        'description_html' => null,
        'price_amount' => 100000,
        'weight_grams' => 250,
        'status' => 'draft',
        'product_type' => 'general',
        'simple_stock' => 5,
        'simple_sku' => 'TRK-SIMPLE',
    ]);

    $product = Product::query()->where('store_id', $store->id)->firstOrFail();

    $this->assertTrue((bool) $product->track_inventory);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=creating_simple_product_persists_track_inventory_default_true`
Expected: FAIL because the model/controller do not persist `track_inventory` yet.

- [ ] **Step 3: Write minimal implementation**

Create `app/Models/StockMovement.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'product_id',
        'variant_id',
        'actor_user_id',
        'event_type',
        'quantity_delta',
        'stock_before',
        'stock_after',
        'reserved_before',
        'reserved_after',
        'reference_type',
        'reference_id',
        'notes',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
```

Create `app/Services/StockMovementRecorder.php`:

```php
<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;

class StockMovementRecorder
{
    public function record(
        Product $product,
        ?ProductVariant $variant,
        string $eventType,
        int $quantityDelta,
        int $stockBefore,
        int $stockAfter,
        int $reservedBefore = 0,
        int $reservedAfter = 0,
        ?int $actorUserId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null,
        array $metadata = [],
    ): StockMovement {
        return StockMovement::query()->create([
            'store_id' => $product->store_id,
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'actor_user_id' => $actorUserId,
            'event_type' => $eventType,
            'quantity_delta' => $quantityDelta,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $reservedAfter,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
            'metadata_json' => $metadata === [] ? null : $metadata,
        ]);
    }
}
```

Update `app/Models/Product.php` and `app/Models/ProductVariant.php` to include fillable/casts/relations for `track_inventory` and `stockMovements()`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=creating_simple_product_persists_track_inventory_default_true`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Models/StockMovement.php app/Services/StockMovementRecorder.php app/Models/Product.php app/Models/ProductVariant.php tests/Feature/ProductManagementTest.php
git commit -m "feat: add stock movement model and recorder"
```

### Task 3: Persist track_inventory and manual movement rows from product save flows

**Files:**
- Modify: `app/Http/Controllers/Admin/ProductController.php`
- Modify: `tests/Feature/ProductManagementTest.php`

- [ ] **Step 1: Write the failing test**

Add tests to `tests/Feature/ProductManagementTest.php`:

```php
public function test_product_save_persists_track_inventory_false_and_writes_manual_remove_movement(): void
{
    $user = User::factory()->create();
    $store = $this->createStoreForUser($user, 'tokoku');
    $product = Product::query()->create([
        'store_id' => $store->id,
        'status' => 'draft',
        'title' => 'Tracked Product',
        'kode_barang' => 'TRK-002',
        'slug' => 'tracked-product',
        'description_html' => null,
        'product_type' => 'general',
        'has_variants' => false,
        'track_inventory' => true,
        'option1_name' => null,
        'option2_name' => null,
        'price_amount' => 100000,
        'compare_at_price_amount' => null,
        'weight_grams' => 200,
        'length_mm' => null,
        'width_mm' => null,
        'height_mm' => null,
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'TRK-002-DEFAULT',
        'option1_value' => null,
        'option2_value' => null,
        'price_amount' => null,
        'stock_on_hand' => 8,
        'reserved_quantity' => 0,
        'is_default' => true,
    ]);

    $this->actingAs($user)->put('/admin/products/'.$product->id, [
        'title' => 'Tracked Product',
        'kode_barang' => 'TRK-002',
        'description_html' => null,
        'price_amount' => 100000,
        'weight_grams' => 200,
        'status' => 'draft',
        'product_type' => 'general',
        'track_inventory' => '0',
        'simple_stock' => 3,
        'simple_sku' => 'TRK-002-DEFAULT',
    ])->assertRedirect('/admin/products/'.$product->id.'/edit');

    $this->assertFalse((bool) $product->fresh()->track_inventory);
    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'actor_user_id' => $user->id,
        'event_type' => 'manual_remove',
        'quantity_delta' => -5,
        'stock_before' => 8,
        'stock_after' => 3,
    ]);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=product_save_persists_track_inventory_false_and_writes_manual_remove_movement`
Expected: FAIL because controller does not persist `track_inventory` or record movement rows.

- [ ] **Step 3: Write minimal implementation**

Update `app/Http/Controllers/Admin/ProductController.php` to:

- validate `track_inventory`
- persist `products.track_inventory`
- compare old/new stock for default variant and submitted variants
- write `manual_add` / `manual_remove` via `StockMovementRecorder`
- record `actor_user_id` from `$request->user()?->id`

Use reference fields:

```php
'reference_type' => Product::class,
'reference_id' => $target->id,
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=product_save_persists_track_inventory_false_and_writes_manual_remove_movement`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Admin/ProductController.php tests/Feature/ProductManagementTest.php
git commit -m "feat: persist inventory tracking and manual stock movements"
```

### Task 4: Record checkout reservation and retry reactivation movements

**Files:**
- Modify: `app/Services/CheckoutSubmitService.php`
- Modify: `app/Services/RetryOrderPaymentService.php`
- Modify: `tests/Feature/PaymentCoreDomainTest.php`
- Modify: `tests/Feature/MerchantOrderOperationsTest.php`

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/PaymentCoreDomainTest.php`:

```php
public function test_checkout_submission_records_reservation_created_stock_movement(): void
{
    $store = $this->createPublishedStore();
    [$product, $variant] = $this->createCheckoutProduct($store);
    $this->activateProviderForCheckout($store);
    $this->seedReadySplitRuleForStore($store, 'DANA', '5.00', 'splitru_dana_500');

    $this->post($this->tenantUrl('/cart/items'), [
        'product_id' => $product->id,
        'quantity' => 2,
    ])->assertRedirect();

    $this->post($this->tenantUrl('/checkout'), [
        'email' => 'shopper@example.com',
        'name' => 'Shopper Example',
        'phone' => '081234567890',
        'address_line1' => 'Jl. Merdeka No. 10',
        'address_line2' => 'Unit A',
        'payment_method_code' => 'DANA',
        ...$this->checkoutShippingFields(),
    ])->assertRedirect();

    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'event_type' => 'reservation_created',
        'quantity_delta' => 0,
        'stock_before' => 10,
        'stock_after' => 10,
        'reserved_before' => 0,
        'reserved_after' => 2,
    ]);
}
```

Add to `tests/Feature/MerchantOrderOperationsTest.php`:

```php
public function test_retry_records_reservation_reactivated_stock_movement(): void
{
    $store = $this->createPublishedStore();
    [$product, $variant] = $this->createCheckoutProduct($store);
    $merchant = $this->createMerchantAdmin($store);
    $order = $this->checkoutOrder($store, $product);
    $attempt = $order->fresh()->latestVisiblePaymentAttempt();

    WebhookEvent::query()->create([
        'store_id' => $store->id,
        'provider_code' => 'xendit',
        'event_key' => 'evt-expired-retry-'.$attempt->id,
        'event_type' => 'payment.expired',
        'status' => 'pending',
        'payload_json' => [
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ],
    ]);

    app(ExpirePaymentAttemptService::class)->expire($attempt->fresh());

    $this->actingAs($merchant)
        ->post('/admin/orders/'.$order->id.'/retry-payment')
        ->assertRedirect();

    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'actor_user_id' => $merchant->id,
        'event_type' => 'reservation_reactivated',
    ]);
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PaymentCoreDomainTest.php --filter=checkout_submission_records_reservation_created_stock_movement`
Expected: FAIL because reservation movement rows do not exist.

Run: `php artisan test tests/Feature/MerchantOrderOperationsTest.php --filter=retry_records_reservation_reactivated_stock_movement`
Expected: FAIL because retry movement rows do not exist.

- [ ] **Step 3: Write minimal implementation**

Update:

- `app/Services/CheckoutSubmitService.php`
- `app/Services/RetryOrderPaymentService.php`

to call `StockMovementRecorder` immediately after each `reserved_quantity` mutation.

For reservation events use:

```php
$recorder->record(
    product: $variant->product,
    variant: $variant,
    eventType: 'reservation_created',
    quantityDelta: 0,
    stockBefore: (int) $variant->stock_on_hand,
    stockAfter: (int) $variant->stock_on_hand,
    reservedBefore: $reservedBefore,
    reservedAfter: $reservedAfter,
    actorUserId: auth()->id(),
    referenceType: Order::class,
    referenceId: $order->id,
    metadata: ['order_item_quantity' => (int) $item['quantity']],
);
```

Use `reservation_reactivated` in the retry path.

- [ ] **Step 4: Run tests to verify they pass**

Run:

- `php artisan test tests/Feature/PaymentCoreDomainTest.php --filter=checkout_submission_records_reservation_created_stock_movement`
- `php artisan test tests/Feature/MerchantOrderOperationsTest.php --filter=retry_records_reservation_reactivated_stock_movement`

Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/CheckoutSubmitService.php app/Services/RetryOrderPaymentService.php tests/Feature/PaymentCoreDomainTest.php tests/Feature/MerchantOrderOperationsTest.php
git commit -m "feat: record reservation stock movements"
```

### Task 5: Record expiry release, paid consumption, and return restock movements

**Files:**
- Modify: `app/Services/ExpirePaymentAttemptService.php`
- Modify: `app/Services/FinalizeSuccessfulPaymentService.php`
- Modify: `app/Services/ReturnCompletionService.php`
- Modify: `tests/Feature/MerchantOrderOperationsTest.php`
- Modify: `tests/Feature/MerchantReturnsRefundsUiTest.php`

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/MerchantOrderOperationsTest.php`:

```php
public function test_expiry_and_paid_flows_record_release_and_consumption_movements(): void
{
    $store = $this->createPublishedStore();
    [$product, $variant] = $this->createCheckoutProduct($store);
    $order = $this->checkoutOrder($store, $product);
    $attempt = $order->fresh()->latestVisiblePaymentAttempt();

    app(ExpirePaymentAttemptService::class)->expire($attempt->fresh());

    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'event_type' => 'reservation_released',
    ]);

    $paidOrder = $this->checkoutOrder($store, $product);
    $this->markOrderPaidViaWebhook($paidOrder);

    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'event_type' => 'stock_consumed_paid',
    ]);
}
```

Add to `tests/Feature/MerchantReturnsRefundsUiTest.php`:

```php
public function test_return_completion_records_restocked_return_stock_movement(): void
{
    $store = $this->createPublishedStore('returns-restock', 'returns-restock.localhost');
    $merchant = $this->createMerchantAdmin($store);
    $order = $this->createPaidOrderFixture($store);
    $orderItem = $order->items()->firstOrFail();
    $variant = $orderItem->variant()->firstOrFail();
    $product = $orderItem->product()->firstOrFail();
    $returnRecord = $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: true);

    $this->actingAs($merchant)
        ->post('/admin/returns/'.$returnRecord->id.'/complete')
        ->assertRedirect('/admin/returns/'.$returnRecord->id);

    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'actor_user_id' => $merchant->id,
        'event_type' => 'restocked_return',
        'quantity_delta' => 1,
    ]);
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run:

- `php artisan test tests/Feature/MerchantOrderOperationsTest.php --filter=expiry_and_paid_flows_record_release_and_consumption_movements`
- `php artisan test tests/Feature/MerchantReturnsRefundsUiTest.php --filter=return_completion_records_restocked_return_stock_movement`

Expected: FAIL because these movement rows are not recorded yet.

- [ ] **Step 3: Write minimal implementation**

Update:

- `app/Services/ExpirePaymentAttemptService.php` to record `reservation_released`
- `app/Services/FinalizeSuccessfulPaymentService.php` to record `stock_consumed_paid`
- `app/Services/ReturnCompletionService.php` to record `restocked_return`

Use actor user id from explicit method context where available. For system/background flows, use null.

- [ ] **Step 4: Run tests to verify they pass**

Run:

- `php artisan test tests/Feature/MerchantOrderOperationsTest.php --filter=expiry_and_paid_flows_record_release_and_consumption_movements`
- `php artisan test tests/Feature/MerchantReturnsRefundsUiTest.php --filter=return_completion_records_restocked_return_stock_movement`

Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/ExpirePaymentAttemptService.php app/Services/FinalizeSuccessfulPaymentService.php app/Services/ReturnCompletionService.php tests/Feature/MerchantOrderOperationsTest.php tests/Feature/MerchantReturnsRefundsUiTest.php
git commit -m "feat: record lifecycle stock movements"
```

