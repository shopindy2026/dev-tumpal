<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformSitePage;
use App\Models\PlatformSiteSection;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlatformLandingPageService
{
    public function __construct(
        private readonly PlatformLandingRegistryService $registry,
        private readonly PlatformAuditService $auditService,
        private readonly PlatformLandingPayloadService $payloadService,
    ) {
    }

    public function ensureDefaults(): void
    {
        DB::transaction(function (): void {
            foreach ($this->registry->pageRegistry() as $pageKey => $definition) {
                $page = PlatformSitePage::query()->firstOrCreate(
                    ['page_key' => $pageKey],
                    [
                        'page_type' => $definition['page_type'],
                        'name' => $definition['name'],
                        'slug' => $definition['slug'],
                        'status' => 'draft',
                        'is_enabled' => true,
                        'locale_visibility_json' => ['id' => true, 'en' => true],
                        'has_unpublished_changes' => false,
                    ],
                );

                foreach ($this->initialSectionBlueprint($pageKey, $page->page_type) as $sectionType) {
                    $this->ensureSectionExists(
                        $page,
                        $sectionType,
                        $this->defaultSectionSettings($page->page_key, $sectionType),
                    );
                }

                $this->bootstrapInitialPublishedPage($page->fresh('sections'));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $this->ensureDefaults();

        return PlatformSitePage::query()
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters): void {
                $search = trim((string) $filters['search']);
                $query->where(function ($nested) use ($search): void {
                    $nested->where('name', 'like', '%'.$search.'%')
                        ->orWhere('page_key', 'like', '%'.$search.'%')
                        ->orWhere('slug', 'like', '%'.$search.'%');
                });
            })
            ->when(filled($filters['page_type'] ?? null), fn ($query) => $query->where('page_type', (string) $filters['page_type']))
            ->when(filled($filters['status'] ?? null), function ($query) use ($filters): void {
                $status = (string) $filters['status'];

                match ($status) {
                    'draft' => $query->whereNull('published_at'),
                    'published' => $query->whereNotNull('published_at')->where('has_unpublished_changes', false),
                    'draft_changes' => $query->whereNotNull('published_at')->where('has_unpublished_changes', true),
                    default => null,
                };
            })
            ->orderBy('page_type')
            ->paginate(20);
    }

    public function findPage(int|string $pageId): PlatformSitePage
    {
        $this->ensureDefaults();

        return PlatformSitePage::query()
            ->with('sections')
            ->findOrFail($pageId);
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $this->ensureDefaults();

        $pages = PlatformSitePage::query()->withCount('sections')->get();

        return [
            'counts' => [
                'total_pages' => $pages->count(),
                'published_pages' => $pages->whereNotNull('published_at')->count(),
                'draft_pages' => $pages->whereNull('published_at')->count(),
                'pages_with_draft_changes' => $pages->where('has_unpublished_changes', true)->count(),
            ],
            'recent_pages' => $pages->sortByDesc('updated_at')->take(5)->values(),
            'quick_links' => [
                ['label' => 'Landing pages', 'url' => '/platform/cms/pages'],
                ['label' => 'Navigation', 'url' => '/platform/cms/navigation'],
                ['label' => 'Site settings', 'url' => '/platform/cms/settings'],
                ['label' => 'FAQ', 'url' => '/platform/cms/faq'],
                ['label' => 'Pricing content', 'url' => '/platform/cms/pricing'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function updateDraftMetadata(PlatformSitePage $page, array $payload, User $actor): array
    {
        $validated = Validator::make($payload, [
            'name' => ['required', 'string', 'max:255'],
            'page_type' => ['required', Rule::in(collect($this->registry->pageTypeOptions())->pluck('value')->all())],
            'slug' => ['required', 'string', 'max:255', Rule::unique('platform_site_pages', 'slug')->ignore($page->id)],
            'is_enabled' => ['required', 'boolean'],
            'locale_visibility_json.id' => ['required', 'boolean'],
            'locale_visibility_json.en' => ['required', 'boolean'],
            'seo_title_id' => ['nullable', 'string', 'max:255'],
            'seo_title_en' => ['nullable', 'string', 'max:255'],
            'seo_description_id' => ['nullable', 'string'],
            'seo_description_en' => ['nullable', 'string'],
            'og_title_id' => ['nullable', 'string', 'max:255'],
            'og_title_en' => ['nullable', 'string', 'max:255'],
            'og_description_id' => ['nullable', 'string'],
            'og_description_en' => ['nullable', 'string'],
            'og_image' => ['nullable', 'string', 'max:2048'],
            'is_noindex' => ['required', 'boolean'],
        ])->validate();

        $original = Arr::only($page->toArray(), array_keys($validated));
        $normalizedOriginal = $this->normalizePagePayload($original);
        $normalizedValidated = $this->normalizePagePayload($validated);

        if ($normalizedOriginal === $normalizedValidated) {
            return ['changed' => false, 'page' => $page->fresh('sections')];
        }

        $page->forceFill($validated + [
            'draft_updated_at' => now(),
            'draft_updated_by' => $actor->id,
            'has_unpublished_changes' => true,
        ])->save();

        $changedFields = collect(array_keys($normalizedValidated))
            ->filter(fn (string $key): bool => ($normalizedValidated[$key] ?? null) !== ($normalizedOriginal[$key] ?? null))
            ->values()
            ->all();

        $this->auditService->logCmsMutation($actor, 'cms.page.updated', 'PlatformSitePage', (string) $page->id, [
            'page_key' => $page->page_key,
            'changed_fields' => $changedFields,
        ]);

        return ['changed' => true, 'page' => $page->fresh('sections')];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizePagePayload(array $payload): array
    {
        $payload['slug'] = trim((string) ($payload['slug'] ?? ''));
        $payload['locale_visibility_json'] = [
            'id' => (bool) data_get($payload, 'locale_visibility_json.id', true),
            'en' => (bool) data_get($payload, 'locale_visibility_json.en', true),
        ];

        return $payload;
    }

    /**
     * @return list<string>
     */
    private function initialSectionBlueprint(string $pageKey, string $pageType): array
    {
        $required = $this->registry->requiredSectionsForPageType($pageType);

        return match ($pageKey) {
            'home' => ['announcement_bar', 'hero', 'logo_strip', 'feature_grid', 'testimonial_block', 'pricing_preview', 'faq_preview', 'footer_cta'],
            'pricing' => ['pricing_cards', 'comparison_section', 'faq_full_list', 'cta_band'],
            'faq' => ['faq_full_list', 'cta_band'],
            default => $required,
        };
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function ensureSectionExists(PlatformSitePage $page, string $sectionType, array $settings): void
    {
        /** @var PlatformSiteSection|null $existing */
        $existing = $page->sections()->where('section_type', $sectionType)->first();

        if ($existing !== null) {
            if ($this->isUntouchedBootstrapCandidate($page) && empty($existing->draft_settings_json)) {
                $existing->forceFill(['draft_settings_json' => $settings])->save();
                $page->forceFill(['has_unpublished_changes' => true])->save();
            }

            return;
        }

        $page->sections()->create([
            'section_type' => $sectionType,
            'section_key' => $page->page_key.'-'.$sectionType,
            'sort_order' => (int) $page->sections()->max('sort_order') + 1,
            'is_enabled' => true,
            'draft_settings_json' => $settings,
            'published_settings_json' => [],
        ]);

        $page->forceFill(['has_unpublished_changes' => true])->save();
    }

    private function bootstrapInitialPublishedPage(PlatformSitePage $page): void
    {
        if (! $this->isUntouchedBootstrapCandidate($page)) {
            return;
        }

        if (! in_array($page->page_key, ['home', 'pricing', 'faq'], true)) {
            return;
        }

        foreach ($page->sections as $section) {
            $section->forceFill([
                'published_settings_json' => $section->draft_settings_json ?? [],
            ])->save();
        }

        $page->forceFill([
            'status' => 'published',
            'published_at' => now(),
            'published_by' => null,
            'published_payload_json' => $this->payloadService->publishedPagePayload($page->fresh('sections')),
            'has_unpublished_changes' => false,
        ])->save();
    }

    private function isUntouchedBootstrapCandidate(PlatformSitePage $page): bool
    {
        return $page->published_at === null
            && $page->draft_updated_at === null
            && $page->draft_updated_by === null;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultSectionSettings(string $pageKey, string $sectionType): array
    {
        return match ($sectionType) {
            'announcement_bar' => [
                'message_id' => 'Bangun storefront yang rapi, checkout lokal, dan operasi bisnis dari satu sistem.',
                'message_en' => 'Launch a polished storefront, local checkout, and back-office operations from one system.',
                'cta_label_id' => 'Mulai gratis',
                'cta_label_en' => 'Start free',
                'cta_url' => $this->centralAppUrl('/merchant/register'),
            ],
            'hero', 'enterprise_hero' => [
                'eyebrow_id' => 'Platform commerce untuk UMKM',
                'eyebrow_en' => 'Commerce infrastructure for growing businesses',
                'title_id' => 'Bangun toko online yang siap tumbuh.',
                'title_en' => 'Build an online store that is ready to grow.',
                'body_id' => 'Kelola katalog, checkout, pembayaran, pengiriman, dan operasi toko dari satu tempat yang lebih rapi.',
                'body_en' => 'Run catalog, checkout, payments, shipping, and store operations from one cleaner operating system.',
                'cta_label_id' => 'Mulai gratis',
                'cta_label_en' => 'Start free',
                'cta_url' => $this->centralAppUrl('/merchant/register'),
                'media_url' => null,
            ],
            'logo_strip' => [
                'heading_id' => 'Dipakai oleh merchant yang ingin tampil lebih serius',
                'heading_en' => 'Used by merchants who want a more serious brand presence',
                'library_collection' => 'logos',
            ],
            'feature_grid', 'product_feature_grid' => [
                'title_id' => 'Satu platform untuk jualan, operasional, dan pertumbuhan',
                'title_en' => 'One platform for selling, operations, and growth',
                'body_id' => 'Dari katalog sampai billing, setiap bagian tetap terhubung dan lebih mudah dioperasikan.',
                'body_en' => 'From catalog to billing, each stage stays connected and easier to operate.',
                'library_collection' => 'features',
            ],
            'testimonial_block' => [
                'heading_id' => 'Merchant ingin frontend yang terasa siap pakai',
                'heading_en' => 'Merchants want a frontend that already feels launch-ready',
                'library_collection' => 'testimonials',
            ],
            'pricing_preview' => [
                'title_id' => 'Harga tetap jelas dari trial sampai tahap standar',
                'title_en' => 'Pricing stays clear from trial to standard',
                'body_id' => 'Lihat alur trial, masa intro, dan harga bulanan tanpa tebakan.',
                'body_en' => 'See the trial, intro window, and monthly price without guessing.',
            ],
            'pricing_cards' => [
                'heading_id' => 'Struktur harga yang jujur dan mudah dijelaskan',
                'heading_en' => 'Pricing that is clear and easy to explain',
                'support_copy_id' => 'Mulai dengan masa trial, lanjut ke harga intro, lalu masuk ke ritme langganan bulanan.',
                'support_copy_en' => 'Start with a trial, move through intro pricing, then settle into the standard monthly subscription rhythm.',
            ],
            'comparison_section', 'pricing_comparison' => [
                'title_id' => 'Bandingkan ritme operasional yang Anda dapatkan',
                'title_en' => 'Compare the operating rhythm you get',
                'left_column_id' => "Tergantung marketplace\nData pelanggan terbatas\nOperasional mudah terpencar",
                'left_column_en' => "Marketplace dependent\nLimited customer data\nOperations split across tools",
                'right_column_id' => "Brand milik sendiri\nCheckout dan pembayaran lokal\nOperasional toko lebih rapi",
                'right_column_en' => "Own your brand presence\nLocal checkout and payments\nCleaner store operations",
            ],
            'faq_preview' => [
                'heading_id' => 'Pertanyaan yang biasanya muncul sebelum go-live',
                'heading_en' => 'Questions we usually hear before go-live',
                'faq_group' => $pageKey === 'pricing' ? 'pricing' : null,
            ],
            'faq_full_list' => [
                'heading_id' => 'Semua pertanyaan penting sebelum pindah ke platform sendiri',
                'heading_en' => 'Everything merchants ask before switching to their own platform',
                'faq_group' => $pageKey === 'pricing' ? 'pricing' : null,
            ],
            'cta_band' => [
                'title_id' => 'Siap meluncur dengan kontrol yang lebih rapi?',
                'title_en' => 'Ready to launch with cleaner control?',
                'cta_label_id' => 'Buat akun merchant',
                'cta_label_en' => 'Create merchant account',
                'cta_url' => $this->centralAppUrl('/merchant/register'),
            ],
            'footer_cta' => [
                'title_id' => 'Mulai dari storefront yang lebih siap dan fondasi operasional yang lebih rapi.',
                'title_en' => 'Start with a sharper storefront and a cleaner operating foundation.',
                'body_id' => 'Bangun pertumbuhan yang lebih Anda miliki sendiri, bukan sekadar bergantung pada kanal orang lain.',
                'body_en' => 'Build growth you control more directly instead of relying only on someone else’s channel.',
                'cta_label_id' => 'Coba sekarang',
                'cta_label_en' => 'Try it now',
                'cta_url' => $this->centralAppUrl('/merchant/register'),
            ],
            default => [],
        };
    }

    private function centralAppUrl(string $path): string
    {
        return rtrim((string) config('app.url', 'http://localhost'), '/').'/'.ltrim($path, '/');
    }
}
