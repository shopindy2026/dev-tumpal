<?php

namespace Tests\Feature;

use App\Models\PlatformFaqItem;
use App\Models\PlatformSitePage;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\User;
use App\Services\Platform\Landing\PlatformLandingFaqService;
use App\Services\Platform\Landing\PlatformLandingPageService;
use App\Services\Platform\Landing\PlatformLandingPricingService;
use App\Services\Platform\Landing\PlatformLandingPublishService;
use App\Services\SystemSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformLandingFrontendRendererTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_payload_endpoints_are_central_only(): void
    {
        $this->createTenantStore('marketing-tenant', 'marketing-tenant.localhost');

        $this->get($this->centralUrl('/api/marketing/shell'))
            ->assertOk()
            ->assertJsonPath('site.brand.name', 'Tokoku');

        $this->get('http://marketing-tenant.localhost/api/marketing/shell')
            ->assertNotFound();
    }

    public function test_page_endpoint_returns_published_localized_payload_only(): void
    {
        $actor = User::factory()->platformAdmin()->create();
        $pageService = app(PlatformLandingPageService::class);
        $pageService->ensureDefaults();

        $homePage = PlatformSitePage::query()->where('page_key', 'home')->firstOrFail();
        $homePage->forceFill([
            'seo_title_id' => 'Beranda Tokoku',
            'seo_title_en' => 'Tokoku Home',
        ])->save();

        $homePage->sections()->update([
            'draft_settings_json' => [
                'title_id' => 'Bangun toko online Anda',
                'title_en' => 'Build your online storefront',
                'body_id' => 'Semua yang Anda butuhkan untuk mulai berjualan.',
                'body_en' => 'Everything you need to start selling.',
                'cta_label_id' => 'Mulai gratis',
                'cta_label_en' => 'Start free',
                'cta_url' => '/merchant/register',
            ],
        ]);

        app(PlatformLandingPublishService::class)->publishPage($homePage->fresh('sections'), $actor);

        $homePage->sections()->firstOrFail()->update([
            'draft_settings_json' => [
                'title_id' => 'Judul draft baru',
                'title_en' => 'New draft title',
            ],
        ]);

        $response = $this->getJson($this->centralUrl('/api/marketing/page?slug=/&locale=en'));

        $response->assertOk()
            ->assertJsonPath('page.page_key', 'home')
            ->assertJsonPath('page.seo.title', 'Tokoku Home')
            ->assertJsonPath('page.sections.0.settings.title', 'Build your online storefront')
            ->assertJsonMissing(['title' => 'New draft title']);
    }

    public function test_initial_live_pages_are_bootstrapped_as_published_public_payloads(): void
    {
        app(PlatformLandingPageService::class)->ensureDefaults();

        $this->getJson($this->centralUrl('/api/marketing/page?slug=/'))
            ->assertOk()
            ->assertJsonPath('page.page_key', 'home');

        $this->getJson($this->centralUrl('/api/marketing/page?slug=pricing'))
            ->assertOk()
            ->assertJsonPath('page.page_key', 'pricing');

        $this->getJson($this->centralUrl('/api/marketing/page?slug=faq'))
            ->assertOk()
            ->assertJsonPath('page.page_key', 'faq');
    }

    public function test_homepage_payload_returns_generated_marketing_library_defaults(): void
    {
        app(PlatformLandingPageService::class)->ensureDefaults();

        $response = $this->getJson($this->centralUrl('/api/marketing/page?slug=/&locale=id'));

        $response->assertOk()
            ->assertJsonPath('page.page_key', 'home');

        $sections = collect($response->json('page.sections'));
        $logos = collect(data_get($sections->firstWhere('section_type', 'logo_strip'), 'settings.logos'));
        $features = collect(data_get($sections->firstWhere('section_type', 'feature_grid'), 'settings.features'));
        $testimonials = collect(data_get($sections->firstWhere('section_type', 'testimonial_block'), 'settings.testimonials'));

        $this->assertCount(6, $logos);
        $this->assertCount(6, $features);
        $this->assertCount(3, $testimonials);
        $this->assertSame('Dapur Bunda', $logos->first()['name']);
        $this->assertSame('Tema storefront siap pakai', $features->first()['title']);
        $this->assertSame('Rina Pertiwi', $testimonials->first()['name']);
    }

    public function test_future_page_families_stay_private_until_explicitly_published(): void
    {
        app(PlatformLandingPageService::class)->ensureDefaults();

        $this->getJson($this->centralUrl('/api/marketing/page?slug=enterprise'))
            ->assertNotFound();
    }

    public function test_pricing_endpoint_keeps_truth_separate_from_cms_copy(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $pricingService = app(PlatformLandingPricingService::class);

        $pricingService->save([
            'hero_title_id' => 'Harga yang jujur',
            'hero_title_en' => 'Fair pricing',
            'hero_body_id' => 'Copy pemasaran',
            'hero_body_en' => 'Marketing copy',
            'support_title_id' => 'Butuh bantuan?',
            'support_title_en' => 'Need help?',
            'support_body_id' => 'Hubungi tim kami.',
            'support_body_en' => 'Talk to our team.',
            'sales_cta_label_id' => 'Hubungi tim',
            'sales_cta_label_en' => 'Talk to sales',
            'sales_cta_url' => 'https://example.com/sales',
        ], $platformAdmin);

        $response = $this->getJson($this->centralUrl('/api/marketing/pricing?locale=en'));

        $response->assertOk()
            ->assertJsonPath('content.hero_title', 'Fair pricing')
            ->assertJsonPath(
                'truth.standard_monthly_price_amount',
                app(SystemSettingsService::class)->standardMonthlyPriceAmount(),
            )
            ->assertJsonPath('truth.currency', 'IDR');
    }

    public function test_faq_endpoint_returns_localized_grouped_items(): void
    {
        app(PlatformLandingFaqService::class)->ensureDefaults();

        PlatformFaqItem::query()->create([
            'category' => 'pricing',
            'faq_group' => 'pricing',
            'question_id' => 'Berapa lama masa trial?',
            'question_en' => 'How long is the trial?',
            'answer_id' => 'Tujuh hari.',
            'answer_en' => 'Seven days.',
            'sort_order' => 2,
            'is_visible' => true,
            'is_featured_home' => false,
            'is_featured_pricing' => true,
        ]);

        $this->getJson($this->centralUrl('/api/marketing/faq?locale=en&group=pricing'))
            ->assertOk()
            ->assertJsonPath('categories.0.key', 'pricing')
            ->assertJsonPath('items.0.question', 'How long is the trial?');
    }

    public function test_default_faq_content_matches_public_marketing_question_library(): void
    {
        app(PlatformLandingFaqService::class)->ensureDefaults();

        $response = $this->getJson($this->centralUrl('/api/marketing/faq?locale=id'));

        $response->assertOk()
            ->assertJsonPath('categories.0.key', 'Umum')
            ->assertJsonPath('items.0.question', 'Apa itu Shopindy?');

        $this->assertCount(18, $response->json('items'));
        $this->assertContains('Tema & Toko', collect($response->json('categories'))->pluck('key')->all());
        $this->assertContains('Akun & Billing', collect($response->json('categories'))->pluck('key')->all());
        $this->assertTrue(
            collect($response->json('items'))->contains(
                fn (array $item): bool => $item['question'] === 'Apakah saya bisa custom tampilan toko?'
                    && $item['category'] === 'Tema & Toko',
            ),
        );
    }

    public function test_shell_endpoint_returns_navigation_and_locale_context(): void
    {
        $response = $this->getJson($this->centralUrl('/api/marketing/shell?locale=en'));

        $response->assertOk()
            ->assertJsonPath('locale', 'en')
            ->assertJsonPath('site.brand.name', 'Tokoku')
            ->assertJsonPath('navigation.header_groups.0.items.0.url', '/pricing');
    }

    private function createTenantStore(string $handle, string $hostname): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle).' Store',
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => $handle.'@store.test',
            'contact_phone' => '08123456789',
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        return $store;
    }

    private function centralUrl(string $path): string
    {
        return 'http://localhost'.$path;
    }
}
