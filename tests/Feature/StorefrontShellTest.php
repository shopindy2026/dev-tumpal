<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreDomain;
use App\Models\StoreMenu;
use App\Models\StoreTheme;
use App\Services\StoreThemeService;
use App\Support\StorefrontCart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StorefrontShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_renders_from_published_theme_and_current_menus(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->seedCollectionAndProducts($store);
        $collection = StoreCollection::query()->firstOrFail();

        $mainMenu = StoreMenu::query()->where('store_id', $store->id)->where('key', 'main')->firstOrFail();
        $footerMenu = StoreMenu::query()->where('store_id', $store->id)->where('key', 'footer')->firstOrFail();

        $mainMenu->items()->createMany([
            ['position' => 0, 'label' => 'Shop all', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => '/collections', 'parent_id' => null, 'open_new_tab' => false],
            ['position' => 1, 'label' => 'Summer picks', 'link_type' => 'collection', 'link_ref_id' => $collection->id, 'url' => null, 'parent_id' => null, 'open_new_tab' => false],
        ]);

        $footerMenu->items()->create([
            'position' => 0,
            'label' => 'Contact',
            'link_type' => 'page',
            'link_ref_id' => $store->storePages()->where('type', 'contact')->value('id'),
            'url' => null,
            'parent_id' => null,
            'open_new_tab' => false,
        ]);

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $theme->draft_settings_json = [
            'sections' => [
                [
                    'id' => 'draft_only',
                    'type' => 'hero',
                    'settings' => [
                        'heading' => 'Draft only heading',
                        'subheading' => '',
                        'primary_cta_label' => '',
                        'primary_cta_url' => '',
                        'secondary_cta_label' => '',
                        'secondary_cta_url' => '',
                        'image_url' => '',
                        'enabled' => true,
                    ],
                ],
            ],
        ];
        $theme->published_settings_json = [
            'sections' => [
                [
                    'id' => 'announcement',
                    'type' => 'announcement_bar',
                    'settings' => [
                        'text' => 'Free delivery for orders above IDR 300,000.',
                        'link_label' => 'Browse now',
                        'link_url' => '/collections',
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'hero',
                    'type' => 'hero',
                    'settings' => [
                        'heading' => 'Minimal home heading',
                        'subheading' => 'Published theme data should drive the live storefront.',
                        'primary_cta_label' => 'Shop now',
                        'primary_cta_url' => '/collections',
                        'secondary_cta_label' => 'Our story',
                        'secondary_cta_url' => '#story',
                        'image_url' => '',
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'collections',
                    'type' => 'collections_grid',
                    'settings' => [
                        'heading' => 'Browse featured collections',
                        'collection_ids' => [$collection->id],
                        'max_items' => 4,
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'products',
                    'type' => 'featured_products',
                    'settings' => [
                        'heading' => 'Top sellers',
                        'product_ids' => [$product->id],
                        'source_collection_id' => null,
                        'max_items' => 4,
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'story',
                    'type' => 'story_block',
                    'settings' => [
                        'heading' => 'Built for mobile browsing',
                        'text' => 'The live storefront should stay clean and calm on small screens.',
                        'image_url' => '',
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'footer',
                    'type' => 'footer_cta',
                    'settings' => [
                        'heading' => 'Ready to browse the full catalog?',
                        'text' => 'Keep shoppers moving toward your best products.',
                        'cta_label' => 'Browse catalog',
                        'cta_url' => '/collections',
                        'enabled' => true,
                    ],
                ],
            ],
        ];
        $theme->save();

        $response = $this->get($this->tenantUrl('/'));

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'Home')
                ->where('theme.key', 'minimal')
                ->where('homepageSections.0.settings.text', 'Free delivery for orders above IDR 300,000.')
                ->where('homepageSections.1.settings.heading', 'Minimal home heading')
                ->where('homepageSections.2.settings.heading', 'Browse featured collections')
                ->where('homepageSections.2.collections.0.name', 'Summer Picks')
                ->where('homepageSections.3.settings.heading', 'Top sellers')
                ->where('homepageSections.3.products.0.title', 'Daily Tee')
                ->where('navigation.main.0.label', 'Shop all')
                ->where('navigation.footer.0.label', 'Contact')
                ->whereNot('homepageSections.1.settings.heading', 'Draft only heading'));
    }

    public function test_homepage_uses_configured_theme_house_without_blade_fallback(): void
    {
        $store = $this->createPublishedStore();
        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $theme->update([
            'preset_key' => 'skincare',
            'published_settings_json' => [
                'sections' => [
                    [
                        'id' => 'hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Fallback to minimal view',
                            'subheading' => 'Missing theme-specific pages should still render.',
                            'primary_cta_label' => '',
                            'primary_cta_url' => '',
                            'secondary_cta_label' => '',
                            'secondary_cta_url' => '',
                            'image_url' => '',
                            'enabled' => true,
                        ],
                    ],
                ],
            ],
        ]);

        $this->get($this->tenantUrl('/'))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'Home')
                ->where('theme.key', 'skincare')
                ->where('homepageSections.0.settings.heading', 'Fallback to minimal view'));
    }

    public function test_storefront_shell_exposes_global_visual_theme_settings(): void
    {
        $store = $this->createPublishedStore();
        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $theme->update([
            'global_settings_json' => array_merge($theme->global_settings_json ?? [], [
                'background_color' => '#FAFAF5',
                'font_preset' => 'editorial',
                'button_style' => 'sharp',
                'page_width' => 'compact',
            ]),
        ]);

        $this->get($this->tenantUrl('/'))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('theme.global.backgroundColor', '#FAFAF5')
                ->where('theme.global.fontPreset', 'editorial')
                ->where('theme.global.buttonStyle', 'sharp')
                ->where('theme.global.pageWidth', 'compact'));
    }

    public function test_store_page_renders_as_inertia_without_blade_fallback(): void
    {
        $store = $this->createPublishedStore();

        $store->storePages()->where('type', 'contact')->update([
            'title' => 'Contact Tokoku',
            'content_html' => '<p>Reach us through WhatsApp or email.</p>',
        ]);

        $this->get($this->tenantUrl('/pages/contact'))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'PageShow')
                ->where('theme.key', 'minimal')
                ->where('storePage.slug', 'contact')
                ->where('storePage.title', 'Contact Tokoku')
                ->where('storePage.contentHtml', '<p>Reach us through WhatsApp or email.</p>')
                ->where('storePage.fallbackCopy', null));
    }

    public function test_storefront_html_payloads_are_sanitized_before_react_rendering(): void
    {
        $store = $this->createPublishedStore();

        $unsafeHtml = '<p>Safe <strong>copy</strong></p><script>alert(1)</script><a href="javascript:alert(1)" onclick="alert(1)">Bad</a><a href="/collections">Ok</a><img src="data:image/svg+xml,<svg onload=alert(1)>" alt="bad"><img src="/storage/s/1/themes/images/hero.webp" alt="ok">';
        $expectedHtml = '<p>Safe <strong>copy</strong></p><a rel="noopener noreferrer">Bad</a><a href="/collections" rel="noopener noreferrer">Ok</a><img alt="bad" /><img src="/storage/s/1/themes/images/hero.webp" alt="ok" />';

        $store->storePages()->where('type', 'contact')->update([
            'title' => 'Contact Tokoku',
            'content_html' => $unsafeHtml,
        ]);

        $this->get($this->tenantUrl('/pages/contact'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('storePage.contentHtml', $expectedHtml));

        [$product] = $this->seedCollectionAndProducts($store);
        $product->update([
            'description_html' => $unsafeHtml,
        ]);

        $this->get($this->tenantUrl('/products/daily-tee'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('product.descriptionHtml', $expectedHtml));
    }

    public function test_about_page_fallback_renders_as_inertia_without_blade_fallback(): void
    {
        $store = $this->createPublishedStore();
        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $theme->update([
            'published_settings_json' => [
                'sections' => [
                    [
                        'id' => 'story',
                        'type' => 'story_block',
                        'settings' => [
                            'heading' => 'Our story',
                            'text' => 'A small Indonesian merchant building carefully curated products.',
                            'image_url' => '',
                            'enabled' => true,
                        ],
                    ],
                ],
            ],
        ]);

        $this->get($this->tenantUrl('/pages/about'))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'PageShow')
                ->where('theme.key', 'minimal')
                ->where('storePage.slug', 'about')
                ->where('storePage.title', 'About Tokoku')
                ->where('storePage.contentHtml', null)
                ->where('storePage.fallbackCopy', 'A small Indonesian merchant building carefully curated products.'));
    }

    public function test_collection_page_renders_filters_and_simple_product_can_be_quick_added_to_cart(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->seedCollectionAndProducts($store);

        $response = $this->get($this->tenantUrl('/collections/summer-picks'));

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'CollectionShow')
                ->where('collectionPage.heading', 'Summer Picks')
                ->where('collectionPage.currentCollection.slug', 'summer-picks')
                ->where('collectionPage.products.data.0.title', 'Daily Tee')
                ->where('collectionPage.filters.availableTypes.0.label', 'Fashion')
                ->where('collectionPage.quickAddProducts.0.title', 'Daily Tee'));

        $this->post($this->tenantUrl('/cart/items'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->get($this->tenantUrl('/cart'))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'CartShow')
                ->where('cart.items.0.product_title', 'Daily Tee')
                ->where('cart.item_count', 1)
                ->where('cart.subtotal_amount', 110000));
    }

    public function test_back_add_to_cart_sets_open_cart_flash_for_storefront_drawer(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->seedCollectionAndProducts($store);

        $productUrl = $this->tenantUrl('/products/daily-tee');

        $this->from($productUrl)
            ->post($this->tenantUrl('/cart/items'), [
                'product_id' => $product->id,
                'quantity' => 1,
                'redirect_to' => 'back',
            ])
            ->assertRedirect($productUrl)
            ->assertSessionHas('open_cart', true);

        $this->get($productUrl)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('flash.openCart', true)
                ->where('cart.item_count', 1));
    }

    public function test_drawer_cart_updates_and_removals_can_return_back_with_drawer_open(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->seedCollectionAndProducts($store);

        $productUrl = $this->tenantUrl('/products/daily-tee');

        $this->from($productUrl)
            ->post($this->tenantUrl('/cart/items'), [
                'product_id' => $product->id,
                'quantity' => 2,
                'redirect_to' => 'back',
            ])
            ->assertRedirect($productUrl);

        $lineKey = app(StorefrontCart::class)->summary($store)['items'][0]['line_key'];

        $this->from($productUrl)
            ->patch($this->tenantUrl('/cart/items/'.$lineKey), [
                'quantity' => 3,
                'redirect_to' => 'back',
            ])
            ->assertRedirect($productUrl)
            ->assertSessionHas('open_cart', true);

        $this->get($productUrl)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('flash.openCart', true)
                ->where('cart.item_count', 3)
                ->where('cart.items.0.quantity', 3));

        $this->from($productUrl)
            ->delete($this->tenantUrl('/cart/items/'.$lineKey), [
                'redirect_to' => 'back',
            ])
            ->assertRedirect($productUrl)
            ->assertSessionHas('open_cart', true);

        $this->get($productUrl)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('flash.openCart', true)
                ->where('cart.item_count', 0));
    }

    public function test_json_cart_mutations_return_updated_cart_summary_without_redirects(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->seedCollectionAndProducts($store);

        $addResponse = $this->postJson($this->tenantUrl('/cart/items'), [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $addResponse
            ->assertOk()
            ->assertJsonPath('status', 'Added to cart')
            ->assertJsonPath('cart.item_count', 2)
            ->assertJsonPath('cart.items.0.quantity', 2)
            ->assertJsonPath('cart.items.0.line_total_amount', 220000);

        $lineKey = $addResponse->json('cart.items.0.line_key');

        $this->patchJson($this->tenantUrl('/cart/items/'.$lineKey), [
            'quantity' => 3,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'Cart updated')
            ->assertJsonPath('cart.item_count', 3)
            ->assertJsonPath('cart.items.0.quantity', 3)
            ->assertJsonPath('cart.items.0.line_total_amount', 330000);

        $this->deleteJson($this->tenantUrl('/cart/items/'.$lineKey))
            ->assertOk()
            ->assertJsonPath('status', 'Item removed')
            ->assertJsonPath('cart.item_count', 0)
            ->assertJsonCount(0, 'cart.items');
    }

    public function test_collection_filter_state_is_independent_and_sort_persists(): void
    {
        $store = $this->createPublishedStore();
        $this->seedCollectionAndProducts($store);

        $response = $this->get($this->tenantUrl('/collections/summer-picks?options[]=Black&stock[]=in_stock&sort=price_low_high'));

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'CollectionShow')
                ->where('collectionPage.filters.selectedTypes', [])
                ->where('collectionPage.filters.selectedOptionValues', ['Black'])
                ->where('collectionPage.filters.selectedStock', ['in_stock'])
                ->where('collectionPage.filters.selectedSort', 'price_low_high'));
    }

    public function test_variant_product_requires_variant_selection_before_adding_to_cart(): void
    {
        $store = $this->createPublishedStore();
        [, $variantProduct] = $this->seedCollectionAndProducts($store);

        $response = $this->from($this->tenantUrl('/collections/summer-picks'))
            ->post($this->tenantUrl('/cart/items'), [
                'product_id' => $variantProduct->id,
                'quantity' => 1,
            ]);

        $response->assertRedirect($this->tenantUrl('/collections/summer-picks'));
        $response->assertSessionHasErrors([
            'variant_id' => 'Choose a variant before adding this product.',
        ]);
    }

    public function test_product_page_shows_gallery_variant_order_specs_and_related_products(): void
    {
        $store = $this->createPublishedStore();
        [, $variantProduct, $relatedProduct] = $this->seedCollectionAndProducts($store);

        $response = $this->get($this->tenantUrl('/products/signature-shirt'));

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'ProductShow')
                ->where('product.title', 'Signature Shirt')
                ->where('product.defaultVariantId', $variantProduct->variants->firstWhere('is_default', true)?->id)
                ->where('product.variantGroups.0.label', 'Warna')
                ->where('product.variantGroups.1.label', 'Ukuran')
                ->where('product.specs.0.label', 'Material')
                ->where('product.specs.0.value', 'Cotton twill')
                ->where('product.relatedProducts.1.title', $relatedProduct->title));
    }

    public function test_product_page_uses_option_value_images_before_falling_back_to_product_images(): void
    {
        $store = $this->createPublishedStore();
        $sizeImagePath = 's/'.$store->id.'/products/123/images/ukuran-m.jpg';
        $resolvedSizeImageUrl = asset('storage/'.$sizeImagePath);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Layered Variant Shirt',
            'slug' => 'layered-variant-shirt',
            'description_html' => 'Variant images should resolve from option values before product fallback.',
            'product_type' => 'fashion',
            'has_variants' => true,
            'option1_name' => 'Warna',
            'option2_name' => 'Ukuran',
            'price_amount' => 190000,
            'compare_at_price_amount' => null,
            'cost_price' => 95000,
            'weight_grams' => 320,
            'variant_builder_json' => [
                'active_groups' => ['warna', 'ukuran', 'lainnya'],
                'warna' => [
                    ['value' => 'Black', 'image_url' => 'https://cdn.local/warna-black.jpg', 'image_alt_text' => 'Black swatch'],
                ],
                'ukuran' => [
                    ['value' => 'M', 'image_url' => $sizeImagePath, 'image_alt_text' => 'Size M detail'],
                ],
                'lainnya' => [
                    ['group_name' => 'Material', 'value' => 'Cotton', 'image_url' => null, 'image_alt_text' => null],
                ],
            ],
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/product-fallback.jpg',
            'position' => 0,
            'alt_text' => 'Product fallback',
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'LAYER-BLK-M-COTTON',
            'option1_value' => 'Black',
            'option2_value' => 'M',
            'option3_value' => 'Cotton',
            'price_amount' => 190000,
            'cost_price' => 95000,
            'compare_at_price_amount' => null,
            'weight_grams' => 320,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'LAYER-BLK-M-LINEN',
            'option1_value' => 'Black',
            'option2_value' => 'M',
            'option3_value' => 'Linen',
            'price_amount' => 195000,
            'cost_price' => 98000,
            'compare_at_price_amount' => null,
            'weight_grams' => 325,
            'stock_on_hand' => 3,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $response = $this->get($this->tenantUrl('/products/layered-variant-shirt'));

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'ProductShow')
                ->where('product.variantGroups.0.label', 'Warna')
                ->where('product.variantGroups.1.label', 'Ukuran')
                ->where('product.variantGroups.2.label', 'Material')
                ->where('product.variants.0.images.0.url', 'https://cdn.local/warna-black.jpg')
                ->where('product.variants.0.images.1.url', $resolvedSizeImageUrl)
                ->where('product.gallery.0.url', 'https://cdn.local/product-fallback.jpg'));
    }

    public function test_product_page_uses_multiple_option_value_gallery_images(): void
    {
        $store = $this->createPublishedStore();

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Bottle Serum',
            'slug' => 'bottle-serum',
            'description_html' => 'Skincare sizes can each have their own gallery.',
            'product_type' => 'skincare',
            'has_variants' => true,
            'option1_name' => 'Ukuran',
            'option2_name' => null,
            'price_amount' => 190000,
            'compare_at_price_amount' => null,
            'cost_price' => 95000,
            'weight_grams' => 320,
            'variant_builder_json' => [
                'active_groups' => ['ukuran'],
                'warna' => [],
                'ukuran' => [
                    [
                        'value' => '50ml',
                        'image_url' => 'https://cdn.local/serum-50-front.jpg',
                        'image_alt_text' => '50ml front',
                        'images' => [
                            ['url' => 'https://cdn.local/serum-50-front.jpg', 'alt_text' => '50ml front', 'position' => 0],
                            ['url' => 'https://cdn.local/serum-50-box.jpg', 'alt_text' => '50ml box', 'position' => 1],
                        ],
                    ],
                ],
                'lainnya' => [],
            ],
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/serum-product.jpg',
            'position' => 0,
            'alt_text' => 'Product fallback',
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SERUM-50',
            'option1_value' => '50ml',
            'price_amount' => 190000,
            'cost_price' => 95000,
            'compare_at_price_amount' => null,
            'weight_grams' => 320,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $response = $this->get($this->tenantUrl('/products/bottle-serum'));

        $response
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'ProductShow')
                ->where('product.variants.0.images.0.url', 'https://cdn.local/serum-50-front.jpg')
                ->where('product.variants.0.images.0.altText', '50ml front')
                ->where('product.variants.0.images.1.url', 'https://cdn.local/serum-50-box.jpg')
                ->where('product.variants.0.images.1.altText', '50ml box')
                ->where('product.gallery.0.url', 'https://cdn.local/serum-product.jpg'));
    }

    public function test_checkout_shell_shows_current_price_change_notice_from_cart_snapshot(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->seedCollectionAndProducts($store);

        $this->post($this->tenantUrl('/cart/items'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $variant = $product->variants()->firstOrFail();
        $variant->update(['price_amount' => 125000]);

        $response = $this->get($this->tenantUrl('/checkout'));

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'CheckoutShow')
                ->where('checkout.cart.items.0.has_price_change', true)
                ->where('checkout.cart.items.0.snapshot_price_amount', 110000)
                ->where('checkout.cart.items.0.price_amount', 125000));
    }

    public function test_cart_add_rejects_foreign_store_products(): void
    {
        $store = $this->createPublishedStore(handle: 'tokoku', hostname: 'tokoku.localhost');
        $foreignStore = $this->createPublishedStore(handle: 'other-shop', hostname: 'other-shop.localhost');
        [$foreignProduct] = $this->seedCollectionAndProducts($foreignStore);

        $this->post($this->tenantUrl('/cart/items', 'tokoku.localhost'), [
            'product_id' => $foreignProduct->id,
            'quantity' => 1,
        ])->assertNotFound();
    }

    private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost'): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => 'support@'.$handle.'.test',
            'contact_phone' => '628123456789',
            'logo_path' => null,
            'hero_product_id' => null,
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

        return $store;
    }

    /**
     * @return array{0: Product, 1: Product, 2: Product}
     */
    private function seedCollectionAndProducts(Store $store): array
    {
        $collection = StoreCollection::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'name' => 'Summer Picks',
            'slug' => 'summer-picks',
            'description' => 'Warm-weather staples',
            'image_url' => 'https://cdn.local/collection.jpg',
            'manual_sort' => true,
            'rules_json' => null,
        ]);

        $simpleProduct = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Daily Tee',
            'slug' => 'daily-tee',
            'description_html' => 'A clean everyday essential.',
            'product_type' => 'fashion',
            'has_variants' => false,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 110000,
            'compare_at_price_amount' => 135000,
            'weight_grams' => 240,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $simpleProduct->id,
            'sku' => 'TEE-001',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => 110000,
            'stock_on_hand' => 12,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        ProductImage::query()->create([
            'product_id' => $simpleProduct->id,
            'url' => 'https://cdn.local/daily-tee.jpg',
            'position' => 0,
            'alt_text' => 'Daily Tee',
        ]);

        $variantProduct = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Signature Shirt',
            'slug' => 'signature-shirt',
            'description_html' => 'Premium construction with a calm, minimal presentation.',
            'product_type' => 'fashion',
            'has_variants' => true,
            'option1_name' => 'Color',
            'option2_name' => 'Size',
            'price_amount' => 185000,
            'compare_at_price_amount' => null,
            'weight_grams' => 320,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $blackSmall = ProductVariant::query()->create([
            'product_id' => $variantProduct->id,
            'sku' => 'SHIRT-BLK-S',
            'option1_value' => 'Black',
            'option2_value' => 'S',
            'price_amount' => 185000,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);
        ProductVariant::query()->create([
            'product_id' => $variantProduct->id,
            'sku' => 'SHIRT-BLK-M',
            'option1_value' => 'Black',
            'option2_value' => 'M',
            'price_amount' => 185000,
            'stock_on_hand' => 3,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);
        ProductVariant::query()->create([
            'product_id' => $variantProduct->id,
            'sku' => 'SHIRT-IVR-S',
            'option1_value' => 'Ivory',
            'option2_value' => 'S',
            'price_amount' => 189000,
            'stock_on_hand' => 4,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        ProductImage::query()->create([
            'product_id' => $variantProduct->id,
            'url' => 'https://cdn.local/shirt-main.jpg',
            'position' => 0,
            'alt_text' => 'Signature Shirt',
        ]);

        $blackSmall->images()->create([
            'url' => 'https://cdn.local/shirt-black-small.jpg',
            'position' => 0,
            'alt_text' => 'Signature Shirt Black Small',
        ]);

        $variantProduct->specs()->createMany([
            ['key' => 'material', 'value' => 'Cotton twill', 'position' => 0],
            ['key' => 'fit_model', 'value' => 'Relaxed fit', 'position' => 1],
        ]);

        $relatedProduct = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Relaxed Trousers',
            'slug' => 'relaxed-trousers',
            'description_html' => 'Cut to pair with the signature shirt.',
            'product_type' => 'fashion',
            'has_variants' => false,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 210000,
            'compare_at_price_amount' => null,
            'weight_grams' => 400,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $relatedProduct->id,
            'sku' => 'TRS-001',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => 210000,
            'stock_on_hand' => 9,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        ProductImage::query()->create([
            'product_id' => $relatedProduct->id,
            'url' => 'https://cdn.local/trousers.jpg',
            'position' => 0,
            'alt_text' => 'Relaxed Trousers',
        ]);

        $collection->items()->createMany([
            ['product_id' => $simpleProduct->id, 'position' => 0],
            ['product_id' => $variantProduct->id, 'position' => 1],
            ['product_id' => $relatedProduct->id, 'position' => 2],
        ]);

        return [$simpleProduct, $variantProduct, $relatedProduct];
    }

    private function tenantUrl(string $path, string $hostname = 'tokoku.localhost'): string
    {
        return 'http://'.$hostname.$path;
    }
}
