<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreMenu;
use App\Models\StoreTheme;
use App\Services\MediaStorageService;
use App\Services\StorePublishService;
use App\Services\StoreThemeService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ThemeController extends Controller
{
    public function saveDraft(Request $request, StoreThemeService $storeThemeService): RedirectResponse
    {
        [$store, $theme] = $this->resolveStoreAndTheme($request, $storeThemeService);
        $payload = $this->validateThemePayload($request, $store, $theme, $storeThemeService);
        $now = Carbon::now();

        $theme->preset_key = $payload['preset_key'];
        $theme->draft_settings_json = $storeThemeService->themeSettingsFromSections(
            $payload['sections'],
            $payload['preset_key'],
        );
        $theme->global_settings_json = $payload['global_settings'];
        $theme->selected_at ??= $now;
        $theme->updated_at = $now;
        $theme->save();

        return redirect()
            ->to($this->redirectTarget($request, '/admin/themes/customize'))
            ->with('status', __('Draft saved'));
    }

    public function publish(
        Request $request,
        StoreThemeService $storeThemeService,
        StorePublishService $storePublishService,
    ): RedirectResponse {
        [$store, $theme] = $this->resolveStoreAndTheme($request, $storeThemeService);
        $payload = $this->validateThemePayload($request, $store, $theme, $storeThemeService);
        $now = Carbon::now();

        $draftSettings = $storeThemeService->themeSettingsFromSections(
            $payload['sections'],
            $payload['preset_key'],
        );

        $theme->preset_key = $payload['preset_key'];
        $theme->draft_settings_json = $draftSettings;
        $theme->published_settings_json = $draftSettings;
        // TODO(M5): Add a published snapshot for global settings if live storefront rendering needs draft/live branding separation.
        $theme->global_settings_json = $payload['global_settings'];
        $theme->selected_at ??= $now;
        $theme->updated_at = $now;
        $theme->save();

        $publishResult = $storePublishService->publish($store->fresh());

        if (! $publishResult['published']) {
            return redirect()
                ->to($this->redirectTarget($request, '/admin/themes/customize'))
                ->withErrors([
                    'publish' => __('Theme published, but your store is still coming soon.').' '.implode(' ', $publishResult['reasons']),
                ]);
        }

        return redirect()
            ->to($this->redirectTarget($request, '/admin/themes/customize'))
            ->with('status', $publishResult['changed']
                ? __('Theme published and store is now published.')
                : __('Theme published.'));
    }

    public function applyPreset(Request $request, StoreThemeService $storeThemeService): RedirectResponse
    {
        [$store, $theme] = $this->resolveStoreAndTheme($request, $storeThemeService);

        $validator = Validator::make($request->all(), [
            'preset_key' => ['required', Rule::in($storeThemeService->presetKeys())],
            'redirect_to' => ['nullable', 'string'],
        ]);

        $validator->after(function ($validator) use ($request, $storeThemeService, $theme): void {
            $presetKey = (string) $request->input('preset_key', '');

            if ($presetKey !== '' && ! $storeThemeService->presetIsSelectable($presetKey, $theme->preset_key)) {
                $validator->errors()->add('preset_key', __('This theme preset is not available.'));
            }
        });

        $validated = $validator->validate();

        $settings = $storeThemeService->themeSettingsFromSections(
            $storeThemeService->presetSections($validated['preset_key']),
            $validated['preset_key'],
        );
        $redirectTarget = $this->redirectTarget($request, '/admin/themes');
        $isDraftEditorPresetApply = $redirectTarget === '/admin/themes/customize';
        $previousPresetKey = $theme->preset_key;
        $globalSettings = is_array($theme->global_settings_json) ? $theme->global_settings_json : [];

        $theme->preset_key = $validated['preset_key'];
        $theme->draft_settings_json = $settings;
        $theme->global_settings_json = $storeThemeService->globalSettingsForPresetSwitch(
            $store,
            $globalSettings,
            $previousPresetKey,
            $validated['preset_key'],
        );

        if (! $isDraftEditorPresetApply) {
            $theme->published_settings_json = $settings;
        }

        $now = Carbon::now();

        $theme->selected_at ??= $now;
        $theme->updated_at = $now;
        $theme->save();

        return redirect()
            ->to($redirectTarget)
            ->with('status', $isDraftEditorPresetApply
                ? __('Theme activated in draft. Customize and publish when ready.')
                : __('Theme activated.'));
    }

    public function uploadMedia(Request $request, MediaStorageService $mediaStorageService): JsonResponse
    {
        $store = $this->resolveAdminStore($request);

        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
        ]);

        $path = $mediaStorageService->storeThemeImage(
            store: $store,
            file: $validated['image'],
        );

        return response()->json([
            'path' => $path,
            'url' => $mediaStorageService->resolveUrl($path),
        ]);
    }

    /**
     * @return array{0: Store, 1: StoreTheme}
     */
    private function resolveStoreAndTheme(Request $request, StoreThemeService $storeThemeService): array
    {
        $store = $this->resolveAdminStore($request);
        $theme = $storeThemeService->ensureForStore($store);

        return [$store, $theme];
    }

    /**
     * @return array{preset_key: string, sections: array<int, array{id: string, type: string, settings: array<string, mixed>}>, global_settings: array<string, mixed>}
     */
    private function validateThemePayload(Request $request, Store $store, StoreTheme $theme, StoreThemeService $storeThemeService): array
    {
        $normalizedSections = [];

        $validator = Validator::make($request->all(), [
            'preset_key' => ['required', Rule::in($storeThemeService->presetKeys())],
            'sections_json' => ['required', 'string'],
            'logo_url' => ['nullable', 'string', 'max:2048'],
            'primary_color' => ['required', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'accent_color' => ['nullable', 'string', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'background_color' => ['required', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'font_preset' => ['required', 'string', 'in:modern,elegant,editorial,minimal'],
            'button_style' => ['required', 'string', 'in:pill,rounded,sharp'],
            'page_width' => ['required', 'string', 'in:compact,standard,wide'],
            'main_menu_id' => ['required', 'integer'],
            'footer_menu_id' => ['required', 'integer'],
            'instagram_url' => ['nullable', 'string', 'max:2048'],
            'facebook_url' => ['nullable', 'string', 'max:2048'],
            'tiktok_url' => ['nullable', 'string', 'max:2048'],
            'youtube_url' => ['nullable', 'string', 'max:2048'],
            'whatsapp_number' => ['nullable', 'string', 'max:40'],
        ]);

        $validator->after(function ($validator) use ($request, $store, $theme, $storeThemeService, &$normalizedSections): void {
            $sectionsJson = (string) $request->input('sections_json', '');
            $decodedSections = json_decode($sectionsJson, true);

            if (! is_array($decodedSections)) {
                $validator->errors()->add('sections_json', __('Sections payload is invalid.'));

                return;
            }

            $presetKey = (string) $request->input('preset_key', '');

            if ($presetKey !== '' && ! $storeThemeService->presetIsSelectable($presetKey, $theme->preset_key)) {
                $validator->errors()->add('preset_key', __('This theme preset is not available.'));
            }

            try {
                $normalizedSections = $this->normalizeSectionsForStore($store, $decodedSections, $storeThemeService);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }

            if ($request->filled('logo_url') && ! $this->isThemeImageUrl($store, (string) $request->string('logo_url'))) {
                $validator->errors()->add('logo_url', __('Use a valid image URL.'));
            }

            foreach (['instagram_url', 'facebook_url', 'tiktok_url', 'youtube_url'] as $field) {
                $value = trim((string) $request->input($field, ''));

                if ($value !== '' && ! $this->isAbsoluteHttpUrl($value)) {
                    $validator->errors()->add($field, __('Use a valid full URL.'));
                }
            }

            $menuIds = collect([
                (int) $request->input('main_menu_id'),
                (int) $request->input('footer_menu_id'),
            ])->filter(static fn (int $id): bool => $id > 0)->unique()->values()->all();

            if ($menuIds === []) {
                return;
            }

            $matchedMenuCount = StoreMenu::query()
                ->where('store_id', $store->id)
                ->whereIn('id', $menuIds)
                ->count();

            if ($matchedMenuCount !== count($menuIds)) {
                $validator->errors()->add('main_menu_id', __('Selected menus must belong to the current store.'));
            }
        });

        $validated = $validator->validate();

        return [
            'preset_key' => $validated['preset_key'],
            'sections' => $normalizedSections,
            'global_settings' => [
                'logo_url' => trim((string) ($validated['logo_url'] ?? '')),
                'primary_color' => strtoupper(trim((string) $validated['primary_color'])),
                'accent_color' => strtoupper(trim((string) ($validated['accent_color'] ?? ''))),
                'background_color' => strtoupper(trim((string) $validated['background_color'])),
                'font_preset' => (string) $validated['font_preset'],
                'button_style' => (string) $validated['button_style'],
                'page_width' => (string) $validated['page_width'],
                'main_menu_id' => (int) $validated['main_menu_id'],
                'footer_menu_id' => (int) $validated['footer_menu_id'],
                'social_links' => [
                    'instagram' => trim((string) ($validated['instagram_url'] ?? '')),
                    'facebook' => trim((string) ($validated['facebook_url'] ?? '')),
                    'tiktok' => trim((string) ($validated['tiktok_url'] ?? '')),
                    'youtube' => trim((string) ($validated['youtube_url'] ?? '')),
                ],
                'whatsapp_number' => trim((string) ($validated['whatsapp_number'] ?? '')),
            ],
        ];
    }

    private function redirectTarget(Request $request, string $fallback): string
    {
        $target = trim((string) $request->input('redirect_to', ''));

        return in_array($target, ['/admin/themes', '/admin/themes/customize'], true)
            ? $target
            : $fallback;
    }

    /**
     * @param  array<int, mixed>  $sections
     * @return array<int, array{id: string, type: string, settings: array<string, mixed>}>
     */
    private function normalizeSectionsForStore(Store $store, array $sections, StoreThemeService $storeThemeService): array
    {
        $allowedTypes = array_keys($storeThemeService->sectionTypeOptions());
        $errors = [];
        $normalizedSections = [];
        $collectionIds = [];
        $productIds = [];

        foreach ($sections as $index => $section) {
            if (! is_array($section)) {
                $errors["sections.{$index}"] = __('Section payload is invalid.');

                continue;
            }

            $type = (string) ($section['type'] ?? '');

            if (! in_array($type, $allowedTypes, true)) {
                $errors["sections.{$index}.type"] = __('Unsupported section type.');

                continue;
            }

            $sectionId = trim((string) ($section['id'] ?? ''));

            if ($sectionId === '') {
                $sectionId = 'section_'.Str::lower(Str::random(12));
            }

            $settings = is_array($section['settings'] ?? null) ? $section['settings'] : [];
            $normalizedSettings = $this->normalizeSectionSettings($store, $type, $settings, $index, $errors);

            if (in_array($type, ['collections_grid', 'featured_products'], true)) {
                foreach (($normalizedSettings['collection_ids'] ?? []) as $collectionId) {
                    $collectionIds[] = $collectionId;
                }

                if (($normalizedSettings['source_collection_id'] ?? null) !== null) {
                    $collectionIds[] = (int) $normalizedSettings['source_collection_id'];
                }
            }

            if ($type === 'featured_products') {
                foreach (($normalizedSettings['product_ids'] ?? []) as $productId) {
                    $productIds[] = $productId;
                }
            }

            $normalizedSections[] = [
                'id' => $sectionId,
                'type' => $type,
                'settings' => $normalizedSettings,
            ];
        }

        $collectionIds = array_values(array_unique(array_filter($collectionIds, static fn (int $id): bool => $id > 0)));
        $productIds = array_values(array_unique(array_filter($productIds, static fn (int $id): bool => $id > 0)));

        if ($collectionIds !== []) {
            $matchedCollections = StoreCollection::query()
                ->where('store_id', $store->id)
                ->whereIn('id', $collectionIds)
                ->count();

            if ($matchedCollections !== count($collectionIds)) {
                $errors['sections'] = __('Selected collections must belong to the current store.');
            }
        }

        if ($productIds !== []) {
            $matchedProducts = Product::query()
                ->where('store_id', $store->id)
                ->whereIn('id', $productIds)
                ->count();

            if ($matchedProducts !== count($productIds)) {
                $errors['sections'] = __('Selected products must belong to the current store.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_values($normalizedSections);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, string>  $errors
     * @return array<string, mixed>
     */
    private function normalizeSectionSettings(Store $store, string $type, array $settings, int $index, array &$errors): array
    {
        return match ($type) {
            'announcement_bar' => [
                'text' => $this->requiredText($settings['text'] ?? null, "sections.{$index}.settings.text", $errors),
                'link_label' => $this->nullableText($settings['link_label'] ?? null),
                'link_url' => $this->normalizeThemeLinkUrl($settings['link_url'] ?? null, "sections.{$index}.settings.link_url", $errors),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'hero' => [
                'eyebrow' => $this->nullableText($settings['eyebrow'] ?? null),
                'heading' => $this->requiredText($settings['heading'] ?? null, "sections.{$index}.settings.heading", $errors),
                'subheading' => $this->nullableText($settings['subheading'] ?? null),
                'primary_cta_label' => $this->requiredText($settings['primary_cta_label'] ?? null, "sections.{$index}.settings.primary_cta_label", $errors),
                'primary_cta_url' => $this->requiredThemeLinkUrl($settings['primary_cta_url'] ?? null, "sections.{$index}.settings.primary_cta_url", $errors),
                'secondary_cta_label' => $this->nullableText($settings['secondary_cta_label'] ?? null),
                'secondary_cta_url' => $this->normalizeThemeLinkUrl($settings['secondary_cta_url'] ?? null, "sections.{$index}.settings.secondary_cta_url", $errors),
                'image_url' => $this->normalizeImageUrl($store, $settings['image_url'] ?? null, "sections.{$index}.settings.image_url", $errors),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'collections_grid' => [
                'heading' => $this->requiredText($settings['heading'] ?? null, "sections.{$index}.settings.heading", $errors),
                'collection_ids' => $this->normalizeIdList($settings['collection_ids'] ?? []),
                'items' => $this->normalizeCollectionDemoItems($store, $settings['items'] ?? [], $index, $errors),
                'max_items' => $this->normalizeOptionalCount($settings['max_items'] ?? null),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'featured_products' => [
                'eyebrow' => $this->nullableText($settings['eyebrow'] ?? null),
                'heading' => $this->requiredText($settings['heading'] ?? null, "sections.{$index}.settings.heading", $errors),
                'cta_label' => $this->nullableText($settings['cta_label'] ?? null),
                'cta_url' => $this->normalizeThemeLinkUrl($settings['cta_url'] ?? null, "sections.{$index}.settings.cta_url", $errors),
                'product_ids' => $this->normalizeIdList($settings['product_ids'] ?? []),
                'source_collection_id' => $this->normalizeNullableId($settings['source_collection_id'] ?? null),
                'collection_ids' => [],
                'items' => $this->normalizeProductDemoItems($store, $settings['items'] ?? [], $index, $errors),
                'max_items' => $this->normalizeOptionalCount($settings['max_items'] ?? null),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'benefits_icons' => [
                'heading' => $this->nullableText($settings['heading'] ?? null),
                'items' => $this->normalizeRepeaterItems($settings['items'] ?? [], ['icon', 'text', 'subtext']),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'promo_banner' => [
                'eyebrow' => $this->nullableText($settings['eyebrow'] ?? null),
                'title' => $this->requiredText($settings['title'] ?? null, "sections.{$index}.settings.title", $errors),
                'text' => $this->requiredText($settings['text'] ?? null, "sections.{$index}.settings.text", $errors),
                'cta_label' => $this->requiredText($settings['cta_label'] ?? null, "sections.{$index}.settings.cta_label", $errors),
                'cta_url' => $this->requiredThemeLinkUrl($settings['cta_url'] ?? null, "sections.{$index}.settings.cta_url", $errors),
                'image_url' => $this->normalizeImageUrl($store, $settings['image_url'] ?? null, "sections.{$index}.settings.image_url", $errors),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'testimonials' => [
                'heading' => $this->requiredText($settings['heading'] ?? null, "sections.{$index}.settings.heading", $errors),
                'items' => $this->normalizeRepeaterItems($settings['items'] ?? [], ['quote', 'author']),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'story_block' => [
                'eyebrow' => $this->nullableText($settings['eyebrow'] ?? null),
                'heading' => $this->requiredText($settings['heading'] ?? null, "sections.{$index}.settings.heading", $errors),
                'text' => $this->requiredText($settings['text'] ?? null, "sections.{$index}.settings.text", $errors),
                'cta_label' => $this->nullableText($settings['cta_label'] ?? null),
                'cta_url' => $this->normalizeThemeLinkUrl($settings['cta_url'] ?? null, "sections.{$index}.settings.cta_url", $errors),
                'image_url' => $this->normalizeImageUrl($store, $settings['image_url'] ?? null, "sections.{$index}.settings.image_url", $errors),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'faq' => [
                'heading' => $this->requiredText($settings['heading'] ?? null, "sections.{$index}.settings.heading", $errors),
                'items' => $this->normalizeRepeaterItems($settings['items'] ?? [], ['question', 'answer']),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'gallery_ugc' => [
                'eyebrow' => $this->nullableText($settings['eyebrow'] ?? null),
                'heading' => $this->requiredText($settings['heading'] ?? null, "sections.{$index}.settings.heading", $errors),
                'items' => $this->normalizeGalleryItems($store, $settings['items'] ?? [], $index, $errors),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            'footer_cta' => [
                'heading' => $this->requiredText($settings['heading'] ?? null, "sections.{$index}.settings.heading", $errors),
                'text' => $this->requiredText($settings['text'] ?? null, "sections.{$index}.settings.text", $errors),
                'cta_label' => $this->requiredText($settings['cta_label'] ?? null, "sections.{$index}.settings.cta_label", $errors),
                'cta_url' => $this->requiredThemeLinkUrl($settings['cta_url'] ?? null, "sections.{$index}.settings.cta_url", $errors),
                'enabled' => $this->toBoolean($settings['enabled'] ?? true),
            ],
            default => [],
        };
    }

    /**
     * @param  array<int, mixed>  $items
     * @param  list<string>  $fields
     * @return array<int, array<string, string>>
     */
    private function normalizeRepeaterItems(array $items, array $fields): array
    {
        $normalizedItems = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $normalizedItem = [];
            $hasContent = false;

            foreach ($fields as $field) {
                $value = trim((string) ($item[$field] ?? ''));
                $normalizedItem[$field] = $value;
                $hasContent = $hasContent || $value !== '';
            }

            if ($hasContent) {
                $normalizedItems[] = $normalizedItem;
            }
        }

        return $normalizedItems;
    }

    /**
     * @return array<int, array{name: string, description: string, image_url: string, url: string}>
     */
    private function normalizeCollectionDemoItems(Store $store, mixed $items, int $sectionIndex, array &$errors): array
    {
        if (! is_array($items)) {
            return [];
        }

        $normalizedItems = [];

        foreach ($items as $itemIndex => $item) {
            if (! is_array($item)) {
                continue;
            }

            $name = $this->nullableText($item['name'] ?? null);
            $description = $this->nullableText($item['description'] ?? null);
            $imageUrl = $this->normalizeImageUrl(
                $store,
                $item['image_url'] ?? null,
                "sections.{$sectionIndex}.settings.items.{$itemIndex}.image_url",
                $errors,
            );
            $url = $this->normalizeThemeLinkUrl(
                $item['url'] ?? null,
                "sections.{$sectionIndex}.settings.items.{$itemIndex}.url",
                $errors,
            );

            if ($name !== '' || $description !== '' || $imageUrl !== '' || $url !== '') {
                $normalizedItems[] = [
                    'name' => $name,
                    'description' => $description,
                    'image_url' => $imageUrl,
                    'url' => $url,
                ];
            }
        }

        return $normalizedItems;
    }

    /**
     * @return array<int, array{title: string, price_amount: int|string, image_url: string, url: string}>
     */
    private function normalizeProductDemoItems(Store $store, mixed $items, int $sectionIndex, array &$errors): array
    {
        if (! is_array($items)) {
            return [];
        }

        $normalizedItems = [];

        foreach ($items as $itemIndex => $item) {
            if (! is_array($item)) {
                continue;
            }

            $title = $this->nullableText($item['title'] ?? null);
            $priceAmount = $this->normalizeNullableMoneyAmount($item['price_amount'] ?? null);
            $imageUrl = $this->normalizeImageUrl(
                $store,
                $item['image_url'] ?? null,
                "sections.{$sectionIndex}.settings.items.{$itemIndex}.image_url",
                $errors,
            );
            $url = $this->normalizeThemeLinkUrl(
                $item['url'] ?? null,
                "sections.{$sectionIndex}.settings.items.{$itemIndex}.url",
                $errors,
            );

            if ($title !== '' || $priceAmount !== '' || $imageUrl !== '' || $url !== '') {
                $normalizedItems[] = [
                    'title' => $title,
                    'price_amount' => $priceAmount,
                    'image_url' => $imageUrl,
                    'url' => $url,
                ];
            }
        }

        return $normalizedItems;
    }

    /**
     * @return array<int, array{image_url: string, caption: string}>
     */
    private function normalizeGalleryItems(Store $store, mixed $items, int $sectionIndex, array &$errors): array
    {
        if (! is_array($items)) {
            return [];
        }

        $normalizedItems = [];

        foreach ($items as $itemIndex => $item) {
            if (! is_array($item)) {
                continue;
            }

            $imageUrl = $this->normalizeImageUrl(
                $store,
                $item['image_url'] ?? null,
                "sections.{$sectionIndex}.settings.items.{$itemIndex}.image_url",
                $errors,
            );
            $caption = $this->nullableText($item['caption'] ?? null);

            if ($imageUrl !== '' || $caption !== '') {
                $normalizedItems[] = [
                    'image_url' => $imageUrl,
                    'caption' => $caption,
                ];
            }
        }

        return $normalizedItems;
    }

    /**
     * @return list<int>
     */
    private function normalizeIdList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return collect($value)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    private function normalizeNullableId(mixed $value): ?int
    {
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }

    private function normalizeOptionalCount(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $count = (int) $value;

        return $count > 0 ? $count : null;
    }

    private function normalizeNullableMoneyAmount(mixed $value): int|string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $amount = (int) preg_replace('/[^0-9]/', '', (string) $value);

        return $amount > 0 ? $amount : '';
    }

    private function requiredText(mixed $value, string $field, array &$errors): string
    {
        $text = trim((string) $value);

        if ($text === '') {
            $errors[$field] = __('This field is required.');
        }

        return $text;
    }

    private function nullableText(mixed $value): string
    {
        return trim((string) $value);
    }

    private function requiredThemeLinkUrl(mixed $value, string $field, array &$errors): string
    {
        $url = trim((string) $value);

        if ($url === '') {
            $errors[$field] = __('This field is required.');

            return '';
        }

        if (strlen($url) > 2048 || ! $this->isThemeLinkUrl($url)) {
            $errors[$field] = __('Use a full URL or valid relative path.');
        }

        return $url;
    }

    private function normalizeThemeLinkUrl(mixed $value, string $field, array &$errors): string
    {
        $url = trim((string) $value);

        if ($url === '') {
            return '';
        }

        if (strlen($url) > 2048 || ! $this->isThemeLinkUrl($url)) {
            $errors[$field] = __('Use a full URL or valid relative path.');
        }

        return $url;
    }

    private function normalizeImageUrl(Store $store, mixed $value, string $field, array &$errors): string
    {
        $url = trim((string) $value);

        if ($url === '') {
            return '';
        }

        if (strlen($url) > 2048 || ! $this->isThemeImageUrl($store, $url)) {
            $errors[$field] = __('Use a valid image URL.');
        }

        return $url;
    }

    private function toBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array((string) $value, ['1', 'true', 'on', 'yes'], true);
    }

    private function isThemeLinkUrl(string $value): bool
    {
        if (preg_match('/^#[A-Za-z0-9][A-Za-z0-9._:-]*$/', $value) === 1) {
            return true;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return true;
        }

        return $this->isAbsoluteHttpUrl($value);
    }

    private function isThemeImageUrl(Store $store, string $value): bool
    {
        if (app(StoreThemeService::class)->isThemeAssetReference($value)) {
            return true;
        }

        $managedPath = $this->managedStoreImagePathFromUrl($value);

        if ($managedPath !== null) {
            return $this->isCurrentStoreManagedImagePath($store, $managedPath);
        }

        return $this->isAbsoluteHttpUrl($value);
    }

    private function managedStoreImagePathFromUrl(string $value): ?string
    {
        $path = parse_url($value, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            $path = $value;
        }

        $path = ltrim($path, '/');

        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        return str_starts_with($path, 's/') ? $path : null;
    }

    private function isCurrentStoreManagedImagePath(Store $store, string $path): bool
    {
        $mediaStorageService = app(MediaStorageService::class);

        if ($mediaStorageService->isStoreThemeImagePath($store, $path)) {
            return true;
        }

        return $mediaStorageService->isStoreLogoPath($store, $path)
            && preg_match('/\\.(jpe?g|png|webp)$/i', $path) === 1;
    }

    private function isAbsoluteHttpUrl(string $value): bool
    {
        $parts = parse_url($value);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        return in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
            && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    private function resolveAdminStore(Request $request): Store
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        abort_unless($store instanceof Store, 404);

        return $store;
    }
}
