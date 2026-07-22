<?php

namespace Tests\Feature;

use App\Filament\Platform\Pages\CmsFaq;
use App\Filament\Platform\Pages\CmsNavigation;
use App\Filament\Platform\Pages\CmsPageEditor;
use App\Filament\Platform\Pages\CmsPricing;
use App\Filament\Platform\Pages\CmsSettings;
use App\Filament\Platform\Pages\CmsTestimonials;
use App\Models\PlatformAuditLog;
use App\Models\PlatformFaqItem;
use App\Models\PlatformSitePage;
use App\Models\PlatformSiteSetting;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\User;
use App\Services\Platform\Landing\PlatformLandingFaqService;
use App\Services\Platform\Landing\PlatformLandingPageService;
use App\Services\Platform\Landing\PlatformLandingPublicPayloadService;
use App\Services\Platform\Landing\PlatformLandingSettingsService;
use App\Services\SystemSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformLandingCmsTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_cms_routes_are_central_only(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $this->createTenantStore('cms-tenant', 'cms-tenant.localhost');

        $this->get($this->centralUrl('/platform/cms'))
            ->assertRedirect('/platform/login');

        $this->actingAs($merchant)
            ->get($this->centralUrl('/platform/cms'))
            ->assertForbidden();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms'))
            ->assertOk()
            ->assertSee('Platform CMS')
            ->assertSee('Manage public marketing pages, navigation, reusable content, FAQ, and global site settings.');

        $this->actingAs($platformAdmin)
            ->get('http://cms-tenant.localhost/platform/cms')
            ->assertNotFound();
    }

    public function test_pages_index_and_editor_render_expected_contract_sections(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(PlatformLandingPageService::class)->ensureDefaults();
        $homePage = PlatformSitePage::query()->where('page_key', 'home')->firstOrFail();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms/pages'))
            ->assertOk()
            ->assertSee('Landing pages')
            ->assertSee('Homepage')
            ->assertSee('Pricing');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms/pages/'.$homePage->id))
            ->assertOk()
            ->assertSee('Page settings')
            ->assertSee('SEO settings')
            ->assertSee('Sections list')
            ->assertSee('Section editor')
            ->assertSee('Publish actions');
    }

    public function test_faq_edit_link_opens_editor_with_get_instead_of_livewire_update_click(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(PlatformLandingFaqService::class)->ensureDefaults();
        $faq = PlatformFaqItem::query()->firstOrFail();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms/faq?page=1'))
            ->assertOk()
            ->assertSee('href="http://localhost/platform/cms/faq?page=1&amp;selected_faq='.$faq->id.'#faq-editor"', false)
            ->assertDontSee('wire:click="selectFaq('.$faq->id.')"', false);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms/faq?page=1&selected_faq='.$faq->id))
            ->assertOk()
            ->assertSee($faq->answer_en);
    }

    public function test_faq_items_can_be_deleted_from_platform_cms_without_being_reseeded(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(PlatformLandingFaqService::class)->ensureDefaults();
        $faq = PlatformFaqItem::query()->firstOrFail();
        $remainingFaq = PlatformFaqItem::query()
            ->whereKeyNot($faq->id)
            ->firstOrFail();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms/faq?page=1&selected_faq='.$faq->id))
            ->assertOk()
            ->assertSee('wire:click="deleteFaq('.$faq->id.')"', false)
            ->assertSee('Delete FAQ item');

        Livewire::actingAs($platformAdmin)
            ->test(CmsFaq::class)
            ->call('deleteFaq', $faq->id)
            ->assertHasNoErrors()
            ->assertSee('href="http://localhost/platform/cms/faq?page=1&amp;selected_faq='.$remainingFaq->id.'#faq-editor"', false)
            ->assertDontSee('/livewire-', false);

        $this->assertDatabaseMissing('platform_faq_items', [
            'id' => $faq->id,
        ]);
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'cms.faq.deleted',
            'entity_type' => 'PlatformFaqItem',
            'entity_id' => (string) $faq->id,
        ]);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms/faq?page=1'))
            ->assertOk();

        $this->assertDatabaseMissing('platform_faq_items', [
            'id' => $faq->id,
        ]);
    }

    public function test_page_draft_publish_flow_persists_and_audits_without_noisy_republish(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(PlatformLandingPageService::class)->ensureDefaults();
        $homePage = PlatformSitePage::query()->where('page_key', 'home')->firstOrFail();
        $heroSection = $homePage->sections()->where('section_type', 'hero')->firstOrFail();

        Livewire::actingAs($platformAdmin)
            ->test(CmsPageEditor::class, ['page' => $homePage->id])
            ->set('pageForm.name', 'Homepage refreshed')
            ->set('pageForm.seo_title_id', 'Beranda Tokoku')
            ->set('pageForm.seo_title_en', 'Tokoku home')
            ->call('savePageSettings')
            ->assertHasNoErrors()
            ->call('selectSection', $heroSection->id)
            ->set('selectedSectionForm.title_id', 'Toko online untuk UMKM')
            ->set('selectedSectionForm.title_en', 'Online stores for small businesses')
            ->set('selectedSectionForm.body_id', 'Kelola katalog, checkout, dan operasi bisnis dalam satu tempat.')
            ->set('selectedSectionForm.body_en', 'Run catalog, checkout, and operations in one place.')
            ->call('saveSelectedSection')
            ->assertHasNoErrors()
            ->call('publishPage')
            ->assertHasNoErrors();

        $homePage = $homePage->fresh();

        $this->assertSame('Homepage refreshed', $homePage->name);
        $this->assertNotNull($homePage->published_at);
        $this->assertSame($platformAdmin->id, $homePage->published_by);
        $this->assertFalse($homePage->has_unpublished_changes);
        $this->assertSame('Homepage refreshed', data_get($homePage->published_payload_json, 'name'));
        $publishedHero = collect(data_get($homePage->published_payload_json, 'sections', []))
            ->firstWhere('section_type', 'hero');
        $this->assertSame('Toko online untuk UMKM', data_get($publishedHero, 'settings.title_id'));

        $auditCount = PlatformAuditLog::query()->count();

        Livewire::actingAs($platformAdmin)
            ->test(CmsPageEditor::class, ['page' => $homePage->id])
            ->call('publishPage')
            ->assertHasNoErrors();

        $this->assertSame($auditCount, PlatformAuditLog::query()->count());
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'cms.page.updated',
            'entity_id' => (string) $homePage->id,
        ]);
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'cms.page.published',
            'entity_id' => (string) $homePage->id,
        ]);
    }

    public function test_invalid_section_type_duplicate_unique_section_and_missing_bilingual_fields_are_rejected(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(PlatformLandingPageService::class)->ensureDefaults();
        $homePage = PlatformSitePage::query()->where('page_key', 'home')->firstOrFail();
        $heroSection = $homePage->sections()->where('section_type', 'hero')->firstOrFail();

        Livewire::actingAs($platformAdmin)
            ->test(CmsPageEditor::class, ['page' => $homePage->id])
            ->set('newSectionType', 'pricing_cards')
            ->call('addSection')
            ->assertHasErrors(['newSectionType']);

        Livewire::actingAs($platformAdmin)
            ->test(CmsPageEditor::class, ['page' => $homePage->id])
            ->set('newSectionType', 'hero')
            ->call('addSection')
            ->assertHasErrors(['newSectionType']);

        Livewire::actingAs($platformAdmin)
            ->test(CmsPageEditor::class, ['page' => $homePage->id])
            ->call('selectSection', $heroSection->id)
            ->set('selectedSectionForm.title_id', 'Judul')
            ->set('selectedSectionForm.title_en', '')
            ->set('selectedSectionForm.body_id', 'Isi Indonesia')
            ->set('selectedSectionForm.body_en', 'English body')
            ->call('saveSelectedSection')
            ->assertHasErrors(['selectedSectionForm.title_en']);
    }

    public function test_navigation_settings_faq_library_and_pricing_updates_persist_and_audit(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(CmsNavigation::class)
            ->set('formData.header_groups.0.label_en', 'Main navigation')
            ->set('formData.header_groups.0.items.0.label_en', 'Plans')
            ->call('saveNavigation')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('platform_navigation_groups', [
            'location' => 'header',
            'label_en' => 'Main navigation',
        ]);
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'cms.navigation.updated',
            'entity_id' => 'navigation',
        ]);

        Livewire::actingAs($platformAdmin)
            ->test(CmsSettings::class)
            ->set('formData.brand.brand_name_en', 'Tokoku Platform')
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('platform_site_settings', [
            'key' => 'brand.brand_name_en',
            'value' => 'Tokoku Platform',
        ]);
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'cms.settings.updated',
            'entity_id' => 'site_settings',
        ]);

        app(PlatformLandingFaqService::class)->ensureDefaults();
        $faq = PlatformFaqItem::query()->firstOrFail();

        Livewire::actingAs($platformAdmin)
            ->test(CmsFaq::class)
            ->call('selectFaq', $faq->id)
            ->set('editorForm.question_en', 'How quickly can I go live?')
            ->call('saveFaq')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('platform_faq_items', [
            'id' => $faq->id,
            'question_en' => 'How quickly can I go live?',
        ]);
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'cms.faq.updated',
            'entity_id' => (string) $faq->id,
        ]);

        Livewire::actingAs($platformAdmin)
            ->test(CmsTestimonials::class)
            ->call('createNew')
            ->set('editorForm.name', 'Warung Sari')
            ->set('editorForm.role_or_company', 'Merchant')
            ->set('editorForm.quote_id', 'Toko kami terasa lebih siap jualan.')
            ->set('editorForm.quote_en', 'Our store feels more ready to sell.')
            ->set('editorForm.sort_order', 2)
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('platform_testimonials', [
            'name' => 'Warung Sari',
        ]);
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'cms.library.updated',
            'entity_type' => 'PlatformTestimonial',
        ]);

        $billingTruth = app(SystemSettingsService::class)->editableSettings()['billing']['standard_monthly_price_amount'];

        Livewire::actingAs($platformAdmin)
            ->test(CmsPricing::class)
            ->set('formData.hero_title_en', 'Simple pricing for every growth stage')
            ->call('savePricingContent')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('platform_site_settings', [
            'key' => 'pricing_content.hero_title_en',
            'value' => 'Simple pricing for every growth stage',
        ]);
        $this->assertSame($billingTruth, app(SystemSettingsService::class)->editableSettings()['billing']['standard_monthly_price_amount']);
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'cms.pricing.updated',
            'entity_id' => 'pricing_content',
        ]);
    }

    public function test_platform_settings_can_upload_brand_assets_and_public_payload_exposes_urls(): void
    {
        Storage::fake('public');
        config(['media.disk' => 'public']);

        $platformAdmin = User::factory()->platformAdmin()->create();
        $settingsService = app(PlatformLandingSettingsService::class);

        $result = $settingsService->updateSettings(
            $settingsService->editableSettings(),
            $platformAdmin,
            [
                'brand_logo' => UploadedFile::fake()->image('shopindy-logo.png', 320, 120),
                'brand_icon' => UploadedFile::fake()->image('shopindy-icon.png', 96, 96),
                'default_og_image' => UploadedFile::fake()->image('shopindy-og.png', 1200, 630),
            ],
        );

        $logoPath = data_get($result['values'], 'brand.brand_logo');
        $iconPath = data_get($result['values'], 'brand.brand_icon');
        $ogImagePath = data_get($result['values'], 'seo.default_og_image');

        $this->assertIsString($logoPath);
        $this->assertIsString($iconPath);
        $this->assertIsString($ogImagePath);
        $this->assertStringStartsWith('platform/landing/brand-logo/', $logoPath);
        $this->assertStringStartsWith('platform/landing/brand-icon/', $iconPath);
        $this->assertStringStartsWith('platform/landing/seo-og-image/', $ogImagePath);

        Storage::disk('public')->assertExists($logoPath);
        Storage::disk('public')->assertExists($iconPath);
        Storage::disk('public')->assertExists($ogImagePath);

        $shell = app(PlatformLandingPublicPayloadService::class)->shell('id');

        $this->assertStringContainsString('/storage/'.$logoPath, data_get($shell, 'site.brand.logo'));
        $this->assertStringContainsString('/storage/'.$iconPath, data_get($shell, 'site.brand.icon'));
        $this->assertStringContainsString('/storage/'.$ogImagePath, data_get($shell, 'site.seo.default_og_image'));
    }

    public function test_platform_settings_page_accepts_brand_asset_uploads(): void
    {
        Storage::fake('public');
        config(['media.disk' => 'public']);

        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(CmsSettings::class)
            ->set('formData.asset_uploads.brand_logo', UploadedFile::fake()->image('cms-logo.png', 320, 120))
            ->set('formData.asset_uploads.brand_icon', UploadedFile::fake()->image('cms-icon.png', 96, 96))
            ->call('saveSettings')
            ->assertHasNoErrors();

        $logoPath = PlatformSiteSetting::query()->where('key', 'brand.brand_logo')->value('value');
        $iconPath = PlatformSiteSetting::query()->where('key', 'brand.brand_icon')->value('value');

        $this->assertIsString($logoPath);
        $this->assertIsString($iconPath);
        Storage::disk('public')->assertExists($logoPath);
        Storage::disk('public')->assertExists($iconPath);
    }

    public function test_platform_settings_page_uses_uploaders_instead_of_asset_url_inputs(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms/settings'))
            ->assertOk()
            ->assertSee('Brand logo')
            ->assertSee('Brand icon / favicon')
            ->assertSee('Default OG image')
            ->assertDontSee('Brand logo URL / path')
            ->assertDontSee('Brand icon / favicon URL / path')
            ->assertDontSee('Default OG image URL / path');
    }

    public function test_platform_settings_can_update_theme_colors_and_public_payload_exposes_them(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $settingsService = app(PlatformLandingSettingsService::class);
        $settings = $settingsService->editableSettings();

        data_set($settings, 'theme.primary_color', '#0f766e');
        data_set($settings, 'theme.primary_foreground_color', '#ffffff');
        data_set($settings, 'theme.primary_glow_color', '#14b8a6');
        data_set($settings, 'theme.accent_color', '#ccfbf1');
        data_set($settings, 'theme.accent_foreground_color', '#134e4a');

        $settingsService->updateSettings($settings, $platformAdmin);

        $this->assertDatabaseHas('platform_site_settings', [
            'key' => 'theme.primary_color',
            'value' => '#0f766e',
        ]);
        $this->assertDatabaseHas('platform_site_settings', [
            'key' => 'theme.primary_glow_color',
            'value' => '#14b8a6',
        ]);

        $shell = app(PlatformLandingPublicPayloadService::class)->shell('id');

        $this->assertSame('#0f766e', data_get($shell, 'site.theme.primary_color'));
        $this->assertSame('#ffffff', data_get($shell, 'site.theme.primary_foreground_color'));
        $this->assertSame('#14b8a6', data_get($shell, 'site.theme.primary_glow_color'));
        $this->assertSame('#ccfbf1', data_get($shell, 'site.theme.accent_color'));
        $this->assertSame('#134e4a', data_get($shell, 'site.theme.accent_foreground_color'));
    }

    public function test_platform_settings_page_exposes_brand_theme_color_pickers(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/cms/settings'))
            ->assertOk()
            ->assertSee('Brand theme')
            ->assertSee('Primary color')
            ->assertSee('Primary text color')
            ->assertSee('Gradient end color')
            ->assertSee('Accent color')
            ->assertSee('Accent text color');
    }

    public function test_platform_cms_regression_paths_leave_existing_platform_pages_available(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)->followingRedirects()->get($this->centralUrl('/platform'))->assertOk();
        $this->actingAs($platformAdmin)->get($this->centralUrl('/platform/settings'))->assertOk();
        $this->actingAs($platformAdmin)->get($this->centralUrl('/platform/risk'))->assertOk();
        $this->actingAs($platformAdmin)->get($this->centralUrl('/platform/analytics'))->assertOk();
    }

    private function createTenantStore(string $handle, string $hostname): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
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
