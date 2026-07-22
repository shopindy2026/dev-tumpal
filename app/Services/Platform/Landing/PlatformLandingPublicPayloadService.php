<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformFaqItem;
use App\Models\PlatformFeatureCard;
use App\Models\PlatformLogoItem;
use App\Models\PlatformSitePage;
use App\Models\PlatformTestimonial;
use App\Services\MediaStorageService;
use Illuminate\Support\Arr;

class PlatformLandingPublicPayloadService
{
    public function __construct(
        private readonly PlatformLandingNavigationService $navigationService,
        private readonly PlatformLandingSettingsService $settingsService,
        private readonly PlatformLandingPricingService $pricingService,
        private readonly PlatformLandingFaqService $faqService,
        private readonly PlatformLandingLibraryService $libraryService,
        private readonly PlatformLandingPageService $pageService,
        private readonly PlatformLandingPayloadService $payloadService,
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function shell(?string $requestedLocale = null): array
    {
        $settings = $this->settingsService->editableSettings();
        $navigation = $this->navigationService->editorData();
        $locale = $this->resolveLocale($requestedLocale, $settings);

        return [
            'locale' => $locale['locale'],
            'default_locale' => $locale['default_locale'],
            'available_locales' => $locale['available_locales'],
            'site' => [
                'brand' => [
                    'name' => $this->pickLocaleValue($settings['brand'], 'brand_name', $locale['locale']),
                    'tagline' => $this->pickLocaleValue($settings['brand'], 'brand_tagline', $locale['locale']),
                    'logo' => $this->assetUrl($settings['brand']['brand_logo'] ?? null),
                    'icon' => $this->assetUrl($settings['brand']['brand_icon'] ?? null),
                ],
                'contact' => [
                    'email' => $settings['contact']['contact_email'],
                    'phone' => $settings['contact']['contact_phone'],
                    'support_url' => $settings['contact']['support_url'],
                    'sales_url' => $settings['contact']['sales_url'],
                    'social_instagram' => $settings['contact']['social_instagram'],
                    'social_linkedin' => $settings['contact']['social_linkedin'],
                ],
                'footer' => [
                    'blurb' => $this->pickLocaleValue($settings['footer'], 'footer_blurb', $locale['locale']),
                    'company_address' => $this->pickLocaleValue($settings['footer'], 'company_address', $locale['locale']),
                    'copyright' => $this->pickLocaleValue($settings['footer'], 'copyright', $locale['locale']),
                ],
                'seo' => [
                    'default_title' => $this->pickLocaleValue($settings['seo'], 'default_title', $locale['locale']),
                    'default_description' => $this->pickLocaleValue($settings['seo'], 'default_description', $locale['locale']),
                    'default_og_image' => $this->assetUrl($settings['seo']['default_og_image'] ?? null),
                ],
                'theme' => [
                    'primary_color' => $settings['theme']['primary_color'],
                    'primary_foreground_color' => $settings['theme']['primary_foreground_color'],
                    'primary_glow_color' => $settings['theme']['primary_glow_color'],
                    'accent_color' => $settings['theme']['accent_color'],
                    'accent_foreground_color' => $settings['theme']['accent_foreground_color'],
                ],
            ],
            'navigation' => [
                'header_groups' => $this->localizeNavigationGroups($navigation['header_groups'], $locale['locale']),
                'mega_groups' => $this->localizeNavigationGroups($navigation['mega_groups'], $locale['locale']),
                'footer_groups' => $this->localizeNavigationGroups($navigation['footer_groups'], $locale['locale']),
                'cta_groups' => $this->localizeNavigationGroups($navigation['cta_groups'], $locale['locale']),
                'locale_selector' => $navigation['locale_selector'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function page(string $slug, ?string $requestedLocale = null): array
    {
        $this->pageService->ensureDefaults();
        $settings = $this->settingsService->editableSettings();
        $locale = $this->resolveLocale($requestedLocale, $settings);

        $page = PlatformSitePage::query()
            ->with('sections')
            ->where('slug', $slug)
            ->where('is_enabled', true)
            ->whereNotNull('published_at')
            ->firstOrFail();

        abort_if(! (bool) data_get($page->locale_visibility_json, $locale['locale'], true), 404);

        $payload = is_array($page->published_payload_json) && $page->published_payload_json !== []
            ? $page->published_payload_json
            : $this->payloadService->publishedPagePayload($page);

        return [
            'locale' => $locale['locale'],
            'default_locale' => $locale['default_locale'],
            'available_locales' => $locale['available_locales'],
            'page' => [
                'page_key' => $payload['page_key'],
                'page_type' => $payload['page_type'],
                'name' => $payload['name'],
                'slug' => $payload['slug'],
                'seo' => $this->localizeSeoPayload(Arr::get($payload, 'seo', []), $settings['seo'], $locale['locale']),
                'sections' => collect(Arr::wrap($payload['sections'] ?? []))
                    ->filter(fn (array $section): bool => (bool) ($section['is_enabled'] ?? true))
                    ->values()
                    ->map(fn (array $section): array => $this->localizeSection(
                        pageKey: (string) $payload['page_key'],
                        section: $section,
                        locale: $locale['locale'],
                    ))
                    ->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pricing(?string $requestedLocale = null): array
    {
        $settings = $this->settingsService->editableSettings();
        $locale = $this->resolveLocale($requestedLocale, $settings);
        $truth = $this->pricingService->truthSummary();
        $content = $this->pricingService->content();

        return [
            'locale' => $locale['locale'],
            'default_locale' => $locale['default_locale'],
            'available_locales' => $locale['available_locales'],
            'content' => [
                'hero_title' => $this->pickLocaleValue($content, 'hero_title', $locale['locale']),
                'hero_body' => $this->pickLocaleValue($content, 'hero_body', $locale['locale']),
                'support_title' => $this->pickLocaleValue($content, 'support_title', $locale['locale']),
                'support_body' => $this->pickLocaleValue($content, 'support_body', $locale['locale']),
                'sales_cta_label' => $this->pickLocaleValue($content, 'sales_cta_label', $locale['locale']),
                'sales_cta_url' => $content['sales_cta_url'],
            ],
            'truth' => [
                'currency' => 'IDR',
                'trial_days' => (int) $truth['trial_days'],
                'intro_duration_months' => (int) $truth['intro_duration_months'],
                'intro_price_amount' => (int) $truth['intro_price_amount'],
                'standard_monthly_price_amount' => (int) $truth['standard_monthly_price_amount'],
                'plans' => [
                    [
                        'key' => 'trial',
                        'label' => $locale['locale'] === 'en' ? 'Free trial' : 'Coba gratis',
                        'duration_days' => (int) $truth['trial_days'],
                        'amount' => 0,
                    ],
                    [
                        'key' => 'intro',
                        'label' => $locale['locale'] === 'en' ? 'Intro pricing' : 'Harga perkenalan',
                        'duration_months' => (int) $truth['intro_duration_months'],
                        'amount' => (int) $truth['intro_price_amount'],
                    ],
                    [
                        'key' => 'standard',
                        'label' => $locale['locale'] === 'en' ? 'Standard' : 'Standar',
                        'duration_months' => 1,
                        'amount' => (int) $truth['standard_monthly_price_amount'],
                    ],
                ],
                'prepay_options' => collect([3, 6, 12])
                    ->map(fn (int $months): array => $this->prepayOption($truth, $months))
                    ->filter(fn (array $option): bool => (bool) $option['is_enabled'])
                    ->values()
                    ->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function faq(?string $requestedLocale = null, ?string $group = null): array
    {
        $this->faqService->ensureDefaults();
        $settings = $this->settingsService->editableSettings();
        $locale = $this->resolveLocale($requestedLocale, $settings);

        $items = PlatformFaqItem::query()
            ->where('is_visible', true)
            ->when(filled($group), fn ($query) => $query->where('faq_group', $group))
            ->orderBy('sort_order')
            ->get();

        return [
            'locale' => $locale['locale'],
            'default_locale' => $locale['default_locale'],
            'available_locales' => $locale['available_locales'],
            'categories' => $items
                ->groupBy(fn (PlatformFaqItem $item): string => $item->category ?: 'general')
                ->map(fn ($categoryItems, string $category): array => [
                    'key' => $category,
                    'label' => str_replace('_', ' ', ucfirst($category)),
                    'items' => $categoryItems->map(fn (PlatformFaqItem $item): array => $this->faqItemPayload($item, $locale['locale']))->values()->all(),
                ])
                ->values()
                ->all(),
            'items' => $items->map(fn (PlatformFaqItem $item): array => $this->faqItemPayload($item, $locale['locale']))->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{locale:string,default_locale:string,available_locales:array<int, string>}
     */
    private function resolveLocale(?string $requestedLocale, array $settings): array
    {
        $available = array_values(array_unique(Arr::wrap($settings['locale']['enabled_locales'] ?? ['id', 'en'])));
        $default = (string) ($settings['locale']['default_locale'] ?? 'id');
        $locale = in_array($requestedLocale, $available, true) ? (string) $requestedLocale : $default;

        return [
            'locale' => $locale,
            'default_locale' => $default,
            'available_locales' => $available,
        ];
    }

    /**
     * @param  array<string, mixed>  $groups
     * @return array<int, array<string, mixed>>
     */
    private function localizeNavigationGroups(array $groups, string $locale): array
    {
        return collect($groups)
            ->filter(fn (array $group): bool => (bool) ($group['is_enabled'] ?? true))
            ->values()
            ->map(function (array $group) use ($locale): array {
                return [
                    'group_key' => $group['group_key'],
                    'label' => $locale === 'en' ? $group['label_en'] : $group['label_id'],
                    'description' => $locale === 'en' ? $group['description_en'] : $group['description_id'],
                    'items' => collect(Arr::wrap($group['items'] ?? []))
                        ->filter(fn (array $item): bool => (bool) ($item['is_enabled'] ?? true))
                        ->values()
                        ->map(fn (array $item): array => [
                            'label' => $locale === 'en' ? $item['label_en'] : $item['label_id'],
                            'url' => $item['url'],
                            'page_reference' => $item['page_reference'],
                            'item_type' => $item['item_type'],
                        ])
                        ->all(),
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $seo
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function localizeSeoPayload(array $seo, array $defaults, string $locale): array
    {
        $title = $this->pickLocaleValue($seo, 'title', $locale) ?: $this->pickLocaleValue($defaults, 'default_title', $locale);
        $description = $this->pickLocaleValue($seo, 'description', $locale) ?: $this->pickLocaleValue($defaults, 'default_description', $locale);
        $ogTitle = $this->pickLocaleValue($seo, 'og_title', $locale) ?: $title;
        $ogDescription = $this->pickLocaleValue($seo, 'og_description', $locale) ?: $description;

        return [
            'title' => $title,
            'description' => $description,
            'og_title' => $ogTitle,
            'og_description' => $ogDescription,
            'og_image' => $seo['og_image'] ?? $defaults['default_og_image'],
            'is_noindex' => (bool) ($seo['is_noindex'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    private function localizeSection(string $pageKey, array $section, string $locale): array
    {
        $settings = $this->localizeAssociativeValues(Arr::wrap($section['settings'] ?? []), $locale);
        $settings = $this->enrichSectionData($pageKey, (string) $section['section_type'], $settings, $locale);

        return [
            'id' => $section['id'] ?? null,
            'section_type' => $section['section_type'],
            'section_key' => $section['section_key'],
            'sort_order' => $section['sort_order'] ?? 0,
            'settings' => $settings,
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function localizeAssociativeValues(array $settings, string $locale): array
    {
        $localized = [];
        $seenLocalizedBases = [];

        foreach ($settings as $key => $value) {
            if (str_ends_with($key, '_id') || str_ends_with($key, '_en')) {
                $baseKey = substr($key, 0, -3);

                if (isset($seenLocalizedBases[$baseKey])) {
                    continue;
                }

                $localized[$baseKey] = $this->pickLocaleValue($settings, $baseKey, $locale);
                $seenLocalizedBases[$baseKey] = true;

                continue;
            }

            $localized[$key] = $value;
        }

        return $localized;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function enrichSectionData(string $pageKey, string $sectionType, array $settings, string $locale): array
    {
        return match ($sectionType) {
            'logo_strip' => $settings + ['logos' => $this->activeLogos($locale)],
            'feature_grid', 'product_feature_grid' => $settings + ['features' => $this->activeFeatures($locale)],
            'testimonial_block' => $settings + ['testimonials' => $this->activeTestimonials($locale)],
            'faq_preview' => $settings + [
                'items' => $this->faqItemsForPreview($locale, $pageKey, data_get($settings, 'faq_group')),
            ],
            'faq_full_list' => $settings + [
                'items' => $this->faqItemsForPage($locale, data_get($settings, 'faq_group')),
            ],
            default => $settings,
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activeLogos(string $locale): array
    {
        $this->libraryService->ensureDefaults();

        return PlatformLogoItem::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PlatformLogoItem $item): array => [
                'name' => $item->name,
                'logo_image' => $this->assetUrl($item->logo_image),
                'alt_text' => $locale === 'en' ? $item->alt_text_en : $item->alt_text_id,
                'url' => $item->url,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activeTestimonials(string $locale): array
    {
        $this->libraryService->ensureDefaults();

        return PlatformTestimonial::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PlatformTestimonial $item): array => [
                'name' => $item->name,
                'role_or_company' => $item->role_or_company,
                'quote' => $locale === 'en' ? $item->quote_en : $item->quote_id,
                'image' => $this->assetUrl($item->image),
                'brand_logo' => $this->assetUrl($item->brand_logo),
                'link' => $item->link,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activeFeatures(string $locale): array
    {
        $this->libraryService->ensureDefaults();

        return PlatformFeatureCard::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PlatformFeatureCard $item): array => [
                'feature_key' => $item->feature_key,
                'icon_or_image' => $this->assetUrl($item->icon_or_image),
                'title' => $locale === 'en' ? $item->title_en : $item->title_id,
                'body' => $locale === 'en' ? $item->body_en : $item->body_id,
                'cta_label' => $locale === 'en' ? $item->cta_label_en : $item->cta_label_id,
                'cta_url' => $item->cta_url,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function faqItemsForPreview(string $locale, string $pageKey, ?string $faqGroup = null): array
    {
        $this->faqService->ensureDefaults();

        $query = PlatformFaqItem::query()
            ->where('is_visible', true)
            ->orderBy('sort_order');

        if (filled($faqGroup)) {
            $query->where('faq_group', $faqGroup);
        } elseif ($pageKey === 'home') {
            $query->where('is_featured_home', true);
        } elseif ($pageKey === 'pricing') {
            $query->where('is_featured_pricing', true);
        }

        return $query
            ->limit(6)
            ->get()
            ->map(fn (PlatformFaqItem $item): array => $this->faqItemPayload($item, $locale))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function faqItemsForPage(string $locale, ?string $faqGroup = null): array
    {
        $this->faqService->ensureDefaults();

        return PlatformFaqItem::query()
            ->where('is_visible', true)
            ->when(filled($faqGroup), fn ($query) => $query->where('faq_group', $faqGroup))
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PlatformFaqItem $item): array => $this->faqItemPayload($item, $locale))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function faqItemPayload(PlatformFaqItem $item, string $locale): array
    {
        return [
            'id' => $item->id,
            'category' => $item->category,
            'faq_group' => $item->faq_group,
            'question' => $locale === 'en' ? $item->question_en : $item->question_id,
            'answer' => $locale === 'en' ? $item->answer_en : $item->answer_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function pickLocaleValue(array $values, string $baseKey, string $locale): mixed
    {
        $preferred = $values[$baseKey.'_'.$locale] ?? null;

        if ($preferred !== null && $preferred !== '') {
            return $preferred;
        }

        $fallback = $values[$baseKey.'_id'] ?? $values[$baseKey.'_en'] ?? $values[$baseKey] ?? null;

        return $fallback;
    }

    private function assetUrl(mixed $value): string
    {
        return $this->mediaStorageService->resolveUrl(is_string($value) ? $value : null) ?? '';
    }

    /**
     * @param  array<string, mixed>  $truth
     * @return array<string, mixed>
     */
    private function prepayOption(array $truth, int $months): array
    {
        $isEnabled = match ($months) {
            3 => (bool) ($truth['prepay_3m_enabled'] ?? false),
            6 => (bool) ($truth['prepay_6m_enabled'] ?? false),
            12 => (bool) ($truth['prepay_12m_enabled'] ?? false),
            default => false,
        };

        $discountPercent = match ($months) {
            6 => (float) ($truth['prepay_6m_discount_percent'] ?? 0),
            12 => (float) ($truth['prepay_12m_discount_percent'] ?? 0),
            default => 0.0,
        };

        $standardMonthly = (int) ($truth['standard_monthly_price_amount'] ?? 0);
        $baseAmount = $standardMonthly * $months;
        $discountAmount = (int) round($baseAmount * ($discountPercent / 100), 0);

        return [
            'months' => $months,
            'is_enabled' => $isEnabled,
            'discount_percent' => $discountPercent,
            'base_amount' => $baseAmount,
            'discount_amount' => $discountAmount,
            'total_amount' => max($baseAmount - $discountAmount, 0),
        ];
    }
}
