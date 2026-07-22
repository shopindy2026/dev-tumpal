<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformNavigationGroup;
use App\Models\PlatformNavigationItem;
use App\Models\PlatformSiteSetting;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlatformLandingNavigationService
{
    public function __construct(
        private readonly PlatformAuditService $auditService,
    ) {
    }

    public function ensureDefaults(): void
    {
        if (PlatformNavigationGroup::query()->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $defaults = [
                ['location' => 'header', 'group_key' => 'main', 'label_id' => 'Produk', 'label_en' => 'Products', 'items' => [['label_id' => 'Pricing', 'label_en' => 'Pricing', 'url' => '/pricing', 'item_type' => 'page'], ['label_id' => 'FAQ', 'label_en' => 'FAQ', 'url' => '/faq', 'item_type' => 'page']]],
                ['location' => 'mega', 'group_key' => 'solutions', 'label_id' => 'Solusi', 'label_en' => 'Solutions', 'items' => [['label_id' => 'Enterprise', 'label_en' => 'Enterprise', 'url' => '/enterprise', 'item_type' => 'page']]],
                ['location' => 'footer', 'group_key' => 'company', 'label_id' => 'Perusahaan', 'label_en' => 'Company', 'items' => [['label_id' => 'Tentang', 'label_en' => 'About', 'url' => '/about', 'item_type' => 'page']]],
                ['location' => 'footer', 'group_key' => 'support', 'label_id' => 'Bantuan', 'label_en' => 'Support', 'items' => [['label_id' => 'FAQ', 'label_en' => 'FAQ', 'url' => '/faq', 'item_type' => 'page']]],
                ['location' => 'cta', 'group_key' => 'primary', 'label_id' => 'Mulai sekarang', 'label_en' => 'Start now', 'items' => [['label_id' => 'Daftar', 'label_en' => 'Sign up', 'url' => '/merchant/register', 'item_type' => 'url']]],
            ];

            foreach ($defaults as $groupIndex => $groupData) {
                $group = PlatformNavigationGroup::query()->create([
                    'location' => $groupData['location'],
                    'group_key' => $groupData['group_key'],
                    'label_id' => $groupData['label_id'],
                    'label_en' => $groupData['label_en'],
                    'description_id' => null,
                    'description_en' => null,
                    'sort_order' => $groupIndex + 1,
                    'is_enabled' => true,
                ]);

                foreach ($groupData['items'] as $itemIndex => $itemData) {
                    $group->items()->create([
                        'label_id' => $itemData['label_id'],
                        'label_en' => $itemData['label_en'],
                        'url' => $itemData['url'],
                        'page_reference' => $itemData['item_type'] === 'page' ? ltrim($itemData['url'], '/') : null,
                        'item_type' => $itemData['item_type'],
                        'sort_order' => $itemIndex + 1,
                        'is_enabled' => true,
                    ]);
                }
            }

            PlatformSiteSetting::query()->updateOrCreate(
                ['key' => 'navigation.locale_selector'],
                ['group' => 'navigation', 'value_type' => 'json', 'value' => json_encode(['is_enabled' => true, 'default_locale' => 'id', 'available_locales' => ['id', 'en']])],
            );
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function editorData(): array
    {
        $this->ensureDefaults();

        return [
            'header_groups' => $this->groupsFor('header'),
            'mega_groups' => $this->groupsFor('mega'),
            'footer_groups' => $this->groupsFor('footer'),
            'cta_groups' => $this->groupsFor('cta'),
            'locale_selector' => json_decode((string) optional(PlatformSiteSetting::query()->where('key', 'navigation.locale_selector')->first())->value, true) ?: [
                'is_enabled' => true,
                'default_locale' => 'id',
                'available_locales' => ['id', 'en'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{changed:bool,data:array<string, mixed>}
     */
    public function save(array $payload, User $actor): array
    {
        $current = $this->editorData();
        $normalized = $this->normalizePayload($payload);

        Validator::make($normalized, [
            'header_groups' => ['required', 'array'],
            'mega_groups' => ['required', 'array'],
            'footer_groups' => ['required', 'array'],
            'cta_groups' => ['required', 'array'],
            'locale_selector.is_enabled' => ['required', 'boolean'],
            'locale_selector.default_locale' => ['required', 'in:id,en'],
            'locale_selector.available_locales' => ['required', 'array', 'min:1'],
        ])->validate();

        if ($current === $normalized) {
            return ['changed' => false, 'data' => $current];
        }

        DB::transaction(function () use ($normalized, $actor): void {
            PlatformNavigationItem::query()->delete();
            PlatformNavigationGroup::query()->delete();

            foreach (['header_groups' => 'header', 'mega_groups' => 'mega', 'footer_groups' => 'footer', 'cta_groups' => 'cta'] as $key => $location) {
                foreach (array_values($normalized[$key]) as $groupIndex => $groupData) {
                    $group = PlatformNavigationGroup::query()->create([
                        'location' => $location,
                        'group_key' => $groupData['group_key'],
                        'label_id' => $groupData['label_id'],
                        'label_en' => $groupData['label_en'],
                        'description_id' => $groupData['description_id'],
                        'description_en' => $groupData['description_en'],
                        'sort_order' => $groupIndex + 1,
                        'is_enabled' => $groupData['is_enabled'],
                    ]);

                    foreach (array_values($groupData['items']) as $itemIndex => $itemData) {
                        $group->items()->create([
                            'label_id' => $itemData['label_id'],
                            'label_en' => $itemData['label_en'],
                            'url' => $itemData['url'],
                            'page_reference' => $itemData['page_reference'],
                            'item_type' => $itemData['item_type'],
                            'sort_order' => $itemIndex + 1,
                            'is_enabled' => $itemData['is_enabled'],
                        ]);
                    }
                }
            }

            PlatformSiteSetting::query()->updateOrCreate(
                ['key' => 'navigation.locale_selector'],
                [
                    'group' => 'navigation',
                    'value_type' => 'json',
                    'value' => json_encode($normalized['locale_selector']),
                    'updated_by' => $actor->id,
                ],
            );
        });

        $this->auditService->logCmsMutation($actor, 'cms.navigation.updated', 'PlatformNavigationGroup', 'navigation', [
            'group_counts' => [
                'header' => count($normalized['header_groups']),
                'mega' => count($normalized['mega_groups']),
                'footer' => count($normalized['footer_groups']),
                'cta' => count($normalized['cta_groups']),
            ],
        ]);

        return ['changed' => true, 'data' => $this->editorData()];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function groupsFor(string $location): array
    {
        return PlatformNavigationGroup::query()
            ->with('items')
            ->where('location', $location)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PlatformNavigationGroup $group): array => [
                'id' => $group->id,
                'group_key' => $group->group_key,
                'label_id' => $group->label_id,
                'label_en' => $group->label_en,
                'description_id' => $group->description_id,
                'description_en' => $group->description_en,
                'is_enabled' => $group->is_enabled,
                'items' => $group->items
                    ->sortBy('sort_order')
                    ->values()
                    ->map(fn (PlatformNavigationItem $item): array => [
                        'id' => $item->id,
                        'label_id' => $item->label_id,
                        'label_en' => $item->label_en,
                        'url' => $item->url,
                        'page_reference' => $item->page_reference,
                        'item_type' => $item->item_type,
                        'is_enabled' => $item->is_enabled,
                    ])
                    ->all(),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizePayload(array $payload): array
    {
        $normalized = [];

        foreach (['header_groups', 'mega_groups', 'footer_groups', 'cta_groups'] as $key) {
            $normalized[$key] = collect(Arr::wrap($payload[$key] ?? []))
                ->values()
                ->map(function (array $group): array {
                    return [
                        'group_key' => trim((string) ($group['group_key'] ?? 'group')),
                        'label_id' => trim((string) ($group['label_id'] ?? '')),
                        'label_en' => trim((string) ($group['label_en'] ?? '')),
                        'description_id' => filled($group['description_id'] ?? null) ? trim((string) $group['description_id']) : null,
                        'description_en' => filled($group['description_en'] ?? null) ? trim((string) $group['description_en']) : null,
                        'is_enabled' => (bool) ($group['is_enabled'] ?? true),
                        'items' => collect(Arr::wrap($group['items'] ?? []))
                            ->values()
                            ->map(fn (array $item): array => [
                                'label_id' => trim((string) ($item['label_id'] ?? '')),
                                'label_en' => trim((string) ($item['label_en'] ?? '')),
                                'url' => filled($item['url'] ?? null) ? trim((string) $item['url']) : null,
                                'page_reference' => filled($item['page_reference'] ?? null) ? trim((string) $item['page_reference']) : null,
                                'item_type' => in_array(($item['item_type'] ?? 'url'), ['url', 'page'], true) ? (string) $item['item_type'] : 'url',
                                'is_enabled' => (bool) ($item['is_enabled'] ?? true),
                            ])
                            ->all(),
                    ];
                })
                ->all();
        }

        $normalized['locale_selector'] = [
            'is_enabled' => (bool) data_get($payload, 'locale_selector.is_enabled', true),
            'default_locale' => (string) data_get($payload, 'locale_selector.default_locale', 'id'),
            'available_locales' => array_values(array_unique(Arr::wrap(data_get($payload, 'locale_selector.available_locales', ['id', 'en'])))),
        ];

        return $normalized;
    }
}
