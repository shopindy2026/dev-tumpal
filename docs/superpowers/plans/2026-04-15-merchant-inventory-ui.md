# Merchant Inventory UI Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a Filament-aligned merchant inventory page that shows current product and variant stock, supports manual add/remove actions, and displays inventory movement history.

**Architecture:** Build a dedicated `Inventory` Filament page under `Catalog` backed by a focused service that returns current stock rows and movement history rows scoped to the current store. Manual add/remove actions write stock updates and movement rows through the same inventory movement service instead of reusing product-edit save paths.

**Tech Stack:** Laravel, Filament Pages, Blade views inside Filament shell, Eloquent queries, PHPUnit feature tests

---

## File Structure

- Create: `app/Filament/Pages/Inventory.php`
- Create: `app/Services/MerchantInventoryService.php`
- Create: `resources/views/filament/pages/inventory.blade.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php`
- Modify: `app/Services/MerchantAccessService.php`
- Modify: `tests/Feature/ProductManagementTest.php`

### Task 1: Add merchant inventory page skeleton and permission wiring

**Files:**
- Create: `app/Filament/Pages/Inventory.php`
- Modify: `app/Services/MerchantAccessService.php`
- Test: `tests/Feature/ProductManagementTest.php`

- [ ] **Step 1: Write the failing test**

Add to `tests/Feature/ProductManagementTest.php`:

```php
public function test_inventory_page_is_available_for_store_admin(): void
{
    $user = User::factory()->create();
    $this->createStoreForUser($user, 'tokoku');

    $this->actingAs($user)
        ->get('/admin/inventory')
        ->assertOk()
        ->assertSee('Inventory')
        ->assertSee('Review current stock and inventory movement history for your store.');
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=inventory_page_is_available_for_store_admin`
Expected: FAIL because the page and permission wiring do not exist yet.

- [ ] **Step 3: Write minimal implementation**

Create `app/Filament/Pages/Inventory.php`:

```php
<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\MerchantAccessService;
use Filament\Pages\Page;

class Inventory extends Page
{
    use InteractsWithAdminStore;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-archive-box';
    protected static ?string $navigationLabel = 'Inventory';
    protected static string | \UnitEnum | null $navigationGroup = 'Catalog';
    protected static ?int $navigationSort = 3;
    protected static ?string $slug = 'inventory';
    protected static ?string $modulePermission = MerchantAccessService::MODULE_PRODUCTS;
    protected string $view = 'filament.pages.inventory';

    public ?Store $store = null;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);
        }
    }

    public function getTitle(): string
    {
        return 'Inventory';
    }

    public function getSubheading(): ?string
    {
        return 'Review current stock and inventory movement history for your store.';
    }
}
```

Create placeholder view `resources/views/filament/pages/inventory.blade.php`:

```blade
<x-filament-panels::page>
    <x-filament::section heading="Current stock" description="Current tracked stock will appear here." />
    <x-filament::section heading="Inventory history" description="Inventory movement history will appear here." class="mt-6" />
</x-filament-panels::page>
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=inventory_page_is_available_for_store_admin`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Pages/Inventory.php resources/views/filament/pages/inventory.blade.php tests/Feature/ProductManagementTest.php
git commit -m "feat: add inventory page shell"
```

### Task 2: Build current stock listing

**Files:**
- Create: `app/Services/MerchantInventoryService.php`
- Modify: `app/Filament/Pages/Inventory.php`
- Modify: `resources/views/filament/pages/inventory.blade.php`
- Test: `tests/Feature/ProductManagementTest.php`

- [ ] **Step 1: Write the failing test**

Add to `tests/Feature/ProductManagementTest.php`:

```php
public function test_inventory_page_lists_product_and_variant_stock_rows_for_current_store_only(): void
{
    $user = User::factory()->create();
    $store = $this->createStoreForUser($user, 'tokoku');
    $otherUser = User::factory()->create();
    $otherStore = $this->createStoreForUser($otherUser, 'other');

    $product = Product::query()->create([
        'store_id' => $store->id,
        'status' => 'active',
        'title' => 'Main Shirt',
        'kode_barang' => 'INV-001',
        'slug' => 'main-shirt',
        'description_html' => null,
        'product_type' => 'fashion',
        'has_variants' => true,
        'track_inventory' => true,
        'option1_name' => 'Color',
        'option2_name' => 'Size',
        'price_amount' => 100000,
        'compare_at_price_amount' => null,
        'weight_grams' => 200,
        'length_mm' => null,
        'width_mm' => null,
        'height_mm' => null,
    ]);

    ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'INV-001-BLK-M',
        'option1_value' => 'Black',
        'option2_value' => 'M',
        'price_amount' => null,
        'stock_on_hand' => 7,
        'reserved_quantity' => 2,
        'is_default' => false,
    ]);

    $foreignProduct = Product::query()->create([
        'store_id' => $otherStore->id,
        'status' => 'active',
        'title' => 'Foreign Product',
        'kode_barang' => 'INV-999',
        'slug' => 'foreign-product',
        'description_html' => null,
        'product_type' => 'general',
        'has_variants' => false,
        'track_inventory' => true,
        'option1_name' => null,
        'option2_name' => null,
        'price_amount' => 50000,
        'compare_at_price_amount' => null,
        'weight_grams' => 100,
        'length_mm' => null,
        'width_mm' => null,
        'height_mm' => null,
    ]);

    ProductVariant::query()->create([
        'product_id' => $foreignProduct->id,
        'sku' => 'INV-999-DEFAULT',
        'option1_value' => null,
        'option2_value' => null,
        'price_amount' => null,
        'stock_on_hand' => 4,
        'reserved_quantity' => 0,
        'is_default' => true,
    ]);

    $this->actingAs($user)
        ->get('/admin/inventory')
        ->assertOk()
        ->assertSee('Main Shirt')
        ->assertSee('Black / M')
        ->assertSee('INV-001-BLK-M')
        ->assertSee('7')
        ->assertSee('2')
        ->assertDontSee('Foreign Product');
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=inventory_page_lists_product_and_variant_stock_rows_for_current_store_only`
Expected: FAIL because the page does not render current stock rows yet.

- [ ] **Step 3: Write minimal implementation**

Create `app/Services/MerchantInventoryService.php` with a `currentStockRows(Store $store, array $filters = []): Collection` method that loads:

- products for the current store
- variants
- product title
- kode barang
- variant label
- sku
- `track_inventory`
- `stock_on_hand`
- `reserved_quantity`
- available quantity computed as `max(0, stock_on_hand - reserved_quantity)`

Wire `app/Filament/Pages/Inventory.php` to pass rows into the view and render a Filament-aligned table in `resources/views/filament/pages/inventory.blade.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=inventory_page_lists_product_and_variant_stock_rows_for_current_store_only`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/MerchantInventoryService.php app/Filament/Pages/Inventory.php resources/views/filament/pages/inventory.blade.php tests/Feature/ProductManagementTest.php
git commit -m "feat: add current stock inventory listing"
```

### Task 3: Add manual add/remove stock actions from inventory page only

**Files:**
- Modify: `app/Services/MerchantInventoryService.php`
- Modify: `app/Filament/Pages/Inventory.php`
- Modify: `resources/views/filament/pages/inventory.blade.php`
- Test: `tests/Feature/ProductManagementTest.php`

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/ProductManagementTest.php`:

```php
public function test_inventory_page_manual_add_and_remove_actions_update_stock_and_write_movements(): void
{
    $user = User::factory()->create();
    $store = $this->createStoreForUser($user, 'tokoku');
    $product = Product::query()->create([
        'store_id' => $store->id,
        'status' => 'active',
        'title' => 'Manual Product',
        'kode_barang' => 'INV-010',
        'slug' => 'manual-product',
        'description_html' => null,
        'product_type' => 'general',
        'has_variants' => false,
        'track_inventory' => true,
        'option1_name' => null,
        'option2_name' => null,
        'price_amount' => 50000,
        'compare_at_price_amount' => null,
        'weight_grams' => 100,
        'length_mm' => null,
        'width_mm' => null,
        'height_mm' => null,
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'INV-010-DEFAULT',
        'option1_value' => null,
        'option2_value' => null,
        'price_amount' => null,
        'stock_on_hand' => 5,
        'reserved_quantity' => 0,
        'is_default' => true,
    ]);

    $this->actingAs($user)
        ->post('/admin/inventory/adjust', [
            'variant_id' => $variant->id,
            'direction' => 'add',
            'quantity' => 3,
            'notes' => 'Manual recount',
        ])->assertRedirect('/admin/inventory');

    $this->assertSame(8, (int) $variant->fresh()->stock_on_hand);
    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'actor_user_id' => $user->id,
        'event_type' => 'manual_add',
        'quantity_delta' => 3,
        'stock_before' => 5,
        'stock_after' => 8,
        'notes' => 'Manual recount',
    ]);

    $this->actingAs($user)
        ->post('/admin/inventory/adjust', [
            'variant_id' => $variant->id,
            'direction' => 'remove',
            'quantity' => 2,
            'notes' => 'Damaged item',
        ])->assertRedirect('/admin/inventory');

    $this->assertSame(6, (int) $variant->fresh()->stock_on_hand);
    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'actor_user_id' => $user->id,
        'event_type' => 'manual_remove',
        'quantity_delta' => -2,
        'stock_before' => 8,
        'stock_after' => 6,
        'notes' => 'Damaged item',
    ]);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=inventory_page_manual_add_and_remove_actions_update_stock_and_write_movements`
Expected: FAIL because no adjustment route/action exists yet.

- [ ] **Step 3: Write minimal implementation**

Implement in `app/Filament/Pages/Inventory.php` a POST action endpoint or page action handler that:

- validates `variant_id`, `direction`, `quantity`, `notes`
- ensures variant belongs to current store
- increments or decrements `stock_on_hand`
- rejects removal below zero with validation error
- writes `manual_add` or `manual_remove` movement rows through `StockMovementRecorder`

Render simple Filament-aligned action forms/buttons in `resources/views/filament/pages/inventory.blade.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=inventory_page_manual_add_and_remove_actions_update_stock_and_write_movements`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/MerchantInventoryService.php app/Filament/Pages/Inventory.php resources/views/filament/pages/inventory.blade.php tests/Feature/ProductManagementTest.php
git commit -m "feat: add manual inventory adjustments"
```

### Task 4: Add inventory history table and filters

**Files:**
- Modify: `app/Services/MerchantInventoryService.php`
- Modify: `app/Filament/Pages/Inventory.php`
- Modify: `resources/views/filament/pages/inventory.blade.php`
- Test: `tests/Feature/ProductManagementTest.php`

- [ ] **Step 1: Write the failing test**

Add to `tests/Feature/ProductManagementTest.php`:

```php
public function test_inventory_page_history_filters_by_event_type_and_actor(): void
{
    $user = User::factory()->create(['name' => 'Merchant Actor']);
    $store = $this->createStoreForUser($user, 'tokoku');
    $product = Product::query()->create([
        'store_id' => $store->id,
        'status' => 'active',
        'title' => 'History Product',
        'kode_barang' => 'INV-020',
        'slug' => 'history-product',
        'description_html' => null,
        'product_type' => 'general',
        'has_variants' => false,
        'track_inventory' => true,
        'option1_name' => null,
        'option2_name' => null,
        'price_amount' => 50000,
        'compare_at_price_amount' => null,
        'weight_grams' => 100,
        'length_mm' => null,
        'width_mm' => null,
        'height_mm' => null,
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'INV-020-DEFAULT',
        'option1_value' => null,
        'option2_value' => null,
        'price_amount' => null,
        'stock_on_hand' => 5,
        'reserved_quantity' => 0,
        'is_default' => true,
    ]);

    StockMovement::query()->create([
        'store_id' => $store->id,
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'actor_user_id' => $user->id,
        'event_type' => 'manual_add',
        'quantity_delta' => 2,
        'stock_before' => 5,
        'stock_after' => 7,
        'reserved_before' => 0,
        'reserved_after' => 0,
    ]);

    StockMovement::query()->create([
        'store_id' => $store->id,
        'product_id' => $product->id,
        'variant_id' => $variant->id,
        'actor_user_id' => null,
        'event_type' => 'reservation_created',
        'quantity_delta' => 0,
        'stock_before' => 7,
        'stock_after' => 7,
        'reserved_before' => 0,
        'reserved_after' => 1,
    ]);

    $this->actingAs($user)
        ->get('/admin/inventory?event_type=manual_add&actor='.$user->id)
        ->assertOk()
        ->assertSee('manual_add')
        ->assertSee('Merchant Actor')
        ->assertDontSee('reservation_created');
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=inventory_page_history_filters_by_event_type_and_actor`
Expected: FAIL because movement history filters are not wired yet.

- [ ] **Step 3: Write minimal implementation**

Extend `app/Services/MerchantInventoryService.php` with a `movementHistory(Store $store, array $filters = []): LengthAwarePaginator` method that:

- scopes by current store
- optionally filters by `event_type`
- optionally filters by `actor_user_id`
- eager loads product, variant, and actor
- sorts newest first

Render the movement history table and filter form in `resources/views/filament/pages/inventory.blade.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ProductManagementTest.php --filter=inventory_page_history_filters_by_event_type_and_actor`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/MerchantInventoryService.php app/Filament/Pages/Inventory.php resources/views/filament/pages/inventory.blade.php tests/Feature/ProductManagementTest.php
git commit -m "feat: add inventory movement history"
```

