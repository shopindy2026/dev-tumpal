<?php

namespace App\Services\Platform\Landing;

use Illuminate\Support\Arr;

class PlatformLandingRegistryService
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function pageRegistry(): array
    {
        return [
            'home' => [
                'page_type' => 'home',
                'name' => 'Homepage',
                'slug' => '/',
                'required_sections' => ['hero'],
            ],
            'pricing' => [
                'page_type' => 'pricing',
                'name' => 'Pricing',
                'slug' => 'pricing',
                'required_sections' => ['pricing_cards'],
            ],
            'faq' => [
                'page_type' => 'faq',
                'name' => 'FAQ',
                'slug' => 'faq',
                'required_sections' => ['faq_full_list'],
            ],
            'enterprise' => [
                'page_type' => 'enterprise',
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'required_sections' => ['enterprise_hero'],
            ],
            'product_landing' => [
                'page_type' => 'product_landing',
                'name' => 'Product landing',
                'slug' => 'product',
                'required_sections' => ['product_feature_grid'],
            ],
            'feature_landing' => [
                'page_type' => 'feature_landing',
                'name' => 'Feature landing',
                'slug' => 'features',
                'required_sections' => ['feature_grid'],
            ],
            'solution_landing' => [
                'page_type' => 'solution_landing',
                'name' => 'Solution landing',
                'slug' => 'solutions',
                'required_sections' => ['use_case_cards'],
            ],
            'static_marketing_page' => [
                'page_type' => 'static_marketing_page',
                'name' => 'About the platform',
                'slug' => 'about',
                'required_sections' => [],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function sectionRegistry(): array
    {
        $baseHeroFields = [
            $this->field('eyebrow_id', 'Eyebrow (ID)'),
            $this->field('eyebrow_en', 'Eyebrow (EN)'),
            $this->field('title_id', 'Title (ID)', 'text', true),
            $this->field('title_en', 'Title (EN)', 'text', true),
            $this->field('body_id', 'Body (ID)', 'textarea', true),
            $this->field('body_en', 'Body (EN)', 'textarea', true),
            $this->field('cta_label_id', 'CTA label (ID)'),
            $this->field('cta_label_en', 'CTA label (EN)'),
            $this->field('cta_url', 'CTA URL', 'url'),
            $this->field('media_url', 'Media URL', 'url'),
        ];

        return [
            'announcement_bar' => [
                'label' => 'Announcement bar',
                'repeatable' => false,
                'allowed_on' => ['home', 'pricing', 'enterprise', 'product_landing', 'feature_landing', 'solution_landing', 'static_marketing_page'],
                'fields' => [
                    $this->field('message_id', 'Message (ID)', 'textarea', true),
                    $this->field('message_en', 'Message (EN)', 'textarea', true),
                    $this->field('cta_label_id', 'CTA label (ID)'),
                    $this->field('cta_label_en', 'CTA label (EN)'),
                    $this->field('cta_url', 'CTA URL', 'url'),
                ],
            ],
            'hero' => [
                'label' => 'Hero',
                'repeatable' => false,
                'allowed_on' => ['home', 'static_marketing_page'],
                'fields' => $baseHeroFields,
            ],
            'logo_strip' => [
                'label' => 'Logo strip',
                'repeatable' => false,
                'allowed_on' => ['home', 'pricing', 'enterprise', 'product_landing', 'feature_landing', 'solution_landing'],
                'fields' => [
                    $this->field('heading_id', 'Heading (ID)'),
                    $this->field('heading_en', 'Heading (EN)'),
                    $this->field('library_collection', 'Library source', 'select', false, ['logos' => 'Logos']),
                ],
            ],
            'trust_strip' => [
                'label' => 'Trust strip',
                'repeatable' => false,
                'allowed_on' => ['home', 'pricing', 'enterprise'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('items_id', 'Proof points (ID)', 'tags'),
                    $this->field('items_en', 'Proof points (EN)', 'tags'),
                ],
            ],
            'feature_grid' => [
                'label' => 'Feature grid',
                'repeatable' => false,
                'allowed_on' => ['home', 'feature_landing', 'static_marketing_page'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('body_id', 'Body (ID)', 'textarea'),
                    $this->field('body_en', 'Body (EN)', 'textarea'),
                    $this->field('library_collection', 'Library source', 'select', false, ['features' => 'Features library']),
                ],
            ],
            'comparison_section' => [
                'label' => 'Comparison section',
                'repeatable' => false,
                'allowed_on' => ['pricing', 'enterprise'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('left_column_id', 'Left column (ID)', 'textarea', true),
                    $this->field('left_column_en', 'Left column (EN)', 'textarea', true),
                    $this->field('right_column_id', 'Right column (ID)', 'textarea', true),
                    $this->field('right_column_en', 'Right column (EN)', 'textarea', true),
                ],
            ],
            'stats_proof' => [
                'label' => 'Stats proof',
                'repeatable' => false,
                'allowed_on' => ['enterprise', 'solution_landing'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('stats_id', 'Stats labels (ID)', 'tags', true),
                    $this->field('stats_en', 'Stats labels (EN)', 'tags', true),
                ],
            ],
            'media_showcase' => [
                'label' => 'Media showcase',
                'repeatable' => false,
                'allowed_on' => ['product_landing', 'feature_landing'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('media_url', 'Media URL', 'url', true),
                    $this->field('caption_id', 'Caption (ID)'),
                    $this->field('caption_en', 'Caption (EN)'),
                ],
            ],
            'pricing_preview' => [
                'label' => 'Pricing preview',
                'repeatable' => false,
                'allowed_on' => ['home'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('body_id', 'Body (ID)', 'textarea'),
                    $this->field('body_en', 'Body (EN)', 'textarea'),
                ],
            ],
            'pricing_cards' => [
                'label' => 'Pricing cards',
                'repeatable' => false,
                'allowed_on' => ['pricing'],
                'fields' => [
                    $this->field('heading_id', 'Heading (ID)', 'text', true),
                    $this->field('heading_en', 'Heading (EN)', 'text', true),
                    $this->field('support_copy_id', 'Support copy (ID)', 'textarea'),
                    $this->field('support_copy_en', 'Support copy (EN)', 'textarea'),
                ],
            ],
            'pricing_comparison' => [
                'label' => 'Pricing comparison',
                'repeatable' => false,
                'allowed_on' => ['pricing'],
                'fields' => [
                    $this->field('heading_id', 'Heading (ID)', 'text', true),
                    $this->field('heading_en', 'Heading (EN)', 'text', true),
                    $this->field('rows_id', 'Rows (ID)', 'tags', true),
                    $this->field('rows_en', 'Rows (EN)', 'tags', true),
                ],
            ],
            'faq_preview' => [
                'label' => 'FAQ preview',
                'repeatable' => false,
                'allowed_on' => ['home', 'pricing', 'product_landing', 'feature_landing', 'solution_landing'],
                'fields' => [
                    $this->field('heading_id', 'Heading (ID)', 'text', true),
                    $this->field('heading_en', 'Heading (EN)', 'text', true),
                    $this->field('faq_group', 'FAQ group'),
                ],
            ],
            'faq_full_list' => [
                'label' => 'FAQ full list',
                'repeatable' => false,
                'allowed_on' => ['faq', 'pricing'],
                'fields' => [
                    $this->field('heading_id', 'Heading (ID)', 'text', true),
                    $this->field('heading_en', 'Heading (EN)', 'text', true),
                    $this->field('faq_group', 'FAQ group'),
                ],
            ],
            'testimonial_block' => [
                'label' => 'Testimonial block',
                'repeatable' => false,
                'allowed_on' => ['home', 'pricing', 'product_landing', 'feature_landing', 'solution_landing'],
                'fields' => [
                    $this->field('heading_id', 'Heading (ID)', 'text', true),
                    $this->field('heading_en', 'Heading (EN)', 'text', true),
                    $this->field('library_collection', 'Library source', 'select', false, ['testimonials' => 'Testimonials']),
                ],
            ],
            'merchant_story' => [
                'label' => 'Merchant story',
                'repeatable' => false,
                'allowed_on' => ['enterprise'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('body_id', 'Body (ID)', 'textarea', true),
                    $this->field('body_en', 'Body (EN)', 'textarea', true),
                    $this->field('highlight_metric', 'Highlight metric'),
                ],
            ],
            'resource_links' => [
                'label' => 'Resource links',
                'repeatable' => false,
                'allowed_on' => ['static_marketing_page'],
                'fields' => [
                    $this->field('heading_id', 'Heading (ID)', 'text', true),
                    $this->field('heading_en', 'Heading (EN)', 'text', true),
                    $this->field('links_id', 'Link labels (ID)', 'tags'),
                    $this->field('links_en', 'Link labels (EN)', 'tags'),
                    $this->field('links_url', 'Link URLs', 'tags'),
                ],
            ],
            'cta_band' => [
                'label' => 'CTA band',
                'repeatable' => false,
                'allowed_on' => ['home', 'pricing', 'faq', 'enterprise', 'product_landing', 'feature_landing', 'solution_landing', 'static_marketing_page'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('cta_label_id', 'CTA label (ID)', 'text', true),
                    $this->field('cta_label_en', 'CTA label (EN)', 'text', true),
                    $this->field('cta_url', 'CTA URL', 'url', true),
                ],
            ],
            'footer_cta' => [
                'label' => 'Footer CTA',
                'repeatable' => false,
                'allowed_on' => ['home'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('body_id', 'Body (ID)', 'textarea'),
                    $this->field('body_en', 'Body (EN)', 'textarea'),
                    $this->field('cta_label_id', 'CTA label (ID)', 'text', true),
                    $this->field('cta_label_en', 'CTA label (EN)', 'text', true),
                    $this->field('cta_url', 'CTA URL', 'url', true),
                ],
            ],
            'enterprise_hero' => [
                'label' => 'Enterprise hero',
                'repeatable' => false,
                'allowed_on' => ['enterprise'],
                'fields' => $baseHeroFields,
            ],
            'product_feature_grid' => [
                'label' => 'Product feature grid',
                'repeatable' => false,
                'allowed_on' => ['product_landing'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('body_id', 'Body (ID)', 'textarea'),
                    $this->field('body_en', 'Body (EN)', 'textarea'),
                    $this->field('library_collection', 'Library source', 'select', false, ['features' => 'Features library']),
                ],
            ],
            'use_case_cards' => [
                'label' => 'Use case cards',
                'repeatable' => false,
                'allowed_on' => ['solution_landing'],
                'fields' => [
                    $this->field('title_id', 'Title (ID)', 'text', true),
                    $this->field('title_en', 'Title (EN)', 'text', true),
                    $this->field('cases_id', 'Use cases (ID)', 'tags', true),
                    $this->field('cases_en', 'Use cases (EN)', 'tags', true),
                ],
            ],
        ];
    }

    /**
     * @return list<array{value:string,label:string}>
     */
    public function pageTypeOptions(): array
    {
        return collect($this->pageRegistry())
            ->map(fn (array $definition): array => [
                'value' => (string) $definition['page_type'],
                'label' => ucwords(str_replace('_', ' ', (string) $definition['page_type'])),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function pageDefinition(string $pageType): array
    {
        foreach ($this->pageRegistry() as $pageKey => $definition) {
            if ($pageKey === $pageType || $definition['page_type'] === $pageType) {
                return $definition;
            }
        }

        abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    public function sectionDefinition(string $sectionType): array
    {
        $definition = $this->sectionRegistry()[$sectionType] ?? null;

        abort_if($definition === null, 422, 'Unsupported section type.');

        return $definition;
    }

    /**
     * @return list<string>
     */
    public function requiredSectionsForPageType(string $pageType): array
    {
        return Arr::wrap($this->pageDefinition($pageType)['required_sections'] ?? []);
    }

    /**
     * @return list<string>
     */
    public function allowedSectionTypesForPageType(string $pageType): array
    {
        return collect($this->sectionRegistry())
            ->filter(fn (array $definition): bool => in_array($pageType, $definition['allowed_on'], true))
            ->keys()
            ->values()
            ->all();
    }

    /**
     * @return list<array{value:string,label:string}>
     */
    public function allowedSectionOptionsForPageType(string $pageType): array
    {
        return collect($this->allowedSectionTypesForPageType($pageType))
            ->map(fn (string $sectionType): array => [
                'value' => $sectionType,
                'label' => (string) $this->sectionDefinition($sectionType)['label'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function field(string $key, string $label, string $type = 'text', bool $required = false, array $options = []): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'required' => $required,
            'options' => $options,
        ];
    }
}
