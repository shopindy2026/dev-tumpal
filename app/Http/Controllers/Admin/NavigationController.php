<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreMenu;
use App\Models\StorePage;
use App\Services\EnsureStoreNavigationDefaultsService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class NavigationController extends Controller
{
    public function update(
        Request $request,
        string $menu,
        EnsureStoreNavigationDefaultsService $navigationDefaultsService,
    ): RedirectResponse {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        if (! in_array($menu, ['main', 'footer'], true)) {
            abort(404);
        }

        $navigationDefaultsService->ensureForStore($store);

        $menuRecord = StoreMenu::query()
            ->where('store_id', $store->id)
            ->where('key', $menu)
            ->firstOrFail();

        $normalizedItems = $this->normalizeItems((array) $request->input('items', []));

        $validator = Validator::make($request->all(), [
            'items' => ['nullable', 'array'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.label' => ['required', 'string', 'max:80'],
            'items.*.link_type' => ['required', 'in:home,collection,product,page,custom_url'],
            'items.*.link_ref_id' => ['nullable', 'integer'],
            'items.*.url' => ['nullable', 'string', 'max:500'],
            'items.*.position' => ['required', 'integer', 'min:0'],
        ]);

        $validator->after(function ($validator) use ($store, $normalizedItems): void {
            try {
                $this->validateItemTargetsForStore($store, $normalizedItems);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }
        });

        $validator->validate();

        DB::transaction(function () use ($menuRecord, $normalizedItems): void {
            $menuRecord->items()->delete();

            if ($normalizedItems === []) {
                return;
            }

            $rows = [];

            foreach ($normalizedItems as $position => $item) {
                $rows[] = [
                    'parent_id' => null,
                    'position' => $position,
                    'label' => $item['label'],
                    'link_type' => $item['link_type'],
                    'link_ref_id' => $item['link_ref_id'],
                    'url' => $item['url'],
                    'open_new_tab' => false,
                ];
            }

            $menuRecord->items()->createMany($rows);
        });

        return redirect()
            ->to("/admin/navigation/{$menu}")
            ->with('status', __('Menu updated'));
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, array{label: string, link_type: string, link_ref_id: ?int, url: ?string}>
     */
    private function normalizeItems(array $items): array
    {
        return collect($items)
            ->map(static function (mixed $item): array {
                if (! is_array($item)) {
                    return [
                        'position' => PHP_INT_MAX,
                        'label' => '',
                        'link_type' => 'home',
                        'link_ref_id' => null,
                        'url' => null,
                    ];
                }

                $label = trim((string) ($item['label'] ?? ''));
                $linkType = (string) ($item['link_type'] ?? 'home');
                $linkRefId = isset($item['link_ref_id']) && $item['link_ref_id'] !== '' ? (int) $item['link_ref_id'] : null;
                $url = isset($item['url']) ? trim((string) $item['url']) : '';
                $position = isset($item['position']) ? (int) $item['position'] : PHP_INT_MAX;

                return [
                    'position' => max(0, $position),
                    'label' => $label,
                    'link_type' => $linkType,
                    'link_ref_id' => $linkRefId,
                    'url' => $url === '' ? null : $url,
                ];
            })
            ->sortBy('position')
            ->values()
            ->map(static fn (array $item): array => [
                'label' => $item['label'],
                'link_type' => $item['link_type'],
                'link_ref_id' => $item['link_ref_id'],
                'url' => $item['url'],
            ])
            ->all();
    }

    /**
     * @param  array<int, array{label: string, link_type: string, link_ref_id: ?int, url: ?string}>  $items
     */
    private function validateItemTargetsForStore(Store $store, array $items): void
    {
        $errors = [];

        $collectionIds = [];
        $productIds = [];
        $pageIds = [];

        foreach ($items as $index => $item) {
            $prefix = "items.{$index}";
            $linkType = $item['link_type'];
            $linkRefId = $item['link_ref_id'];
            $url = $item['url'];

            if ($linkType === 'home') {
                if ($linkRefId !== null) {
                    $errors["{$prefix}.link_ref_id"] = __('Home links cannot set a target reference.');
                }

                if ($url !== null) {
                    $errors["{$prefix}.url"] = __('Home links cannot set a URL.');
                }

                continue;
            }

            if (in_array($linkType, ['collection', 'product', 'page'], true)) {
                if ($linkRefId === null || $linkRefId <= 0) {
                    $errors["{$prefix}.link_ref_id"] = __('A target selection is required for this link type.');
                }

                if ($url !== null) {
                    $errors["{$prefix}.url"] = __('URL is only allowed for custom URL link type.');
                }

                if ($linkType === 'collection' && $linkRefId !== null && $linkRefId > 0) {
                    $collectionIds[] = $linkRefId;
                }

                if ($linkType === 'product' && $linkRefId !== null && $linkRefId > 0) {
                    $productIds[] = $linkRefId;
                }

                if ($linkType === 'page' && $linkRefId !== null && $linkRefId > 0) {
                    $pageIds[] = $linkRefId;
                }

                continue;
            }

            if ($linkType === 'custom_url') {
                if ($linkRefId !== null) {
                    $errors["{$prefix}.link_ref_id"] = __('Custom URL links cannot set a target reference.');
                }

                if ($url === null || ! $this->isValidCustomUrl($url)) {
                    $errors["{$prefix}.url"] = __('Use a full URL or valid relative path.');
                }
            }
        }

        $collectionIds = array_values(array_unique($collectionIds));
        $productIds = array_values(array_unique($productIds));
        $pageIds = array_values(array_unique($pageIds));

        if ($collectionIds !== []) {
            $matchedCollections = StoreCollection::query()
                ->where('store_id', $store->id)
                ->whereIn('status', ['draft', 'active'])
                ->whereIn('id', $collectionIds)
                ->count();

            if ($matchedCollections !== count($collectionIds)) {
                $errors['items'] = __('One or more selected collections are invalid for this store.');
            }
        }

        if ($productIds !== []) {
            $matchedProducts = Product::query()
                ->where('store_id', $store->id)
                ->whereIn('status', ['draft', 'active'])
                ->whereIn('id', $productIds)
                ->count();

            if ($matchedProducts !== count($productIds)) {
                $errors['items'] = __('One or more selected products are invalid for this store.');
            }
        }

        if ($pageIds !== []) {
            $matchedPages = StorePage::query()
                ->where('store_id', $store->id)
                ->where('is_enabled', true)
                ->whereIn('id', $pageIds)
                ->count();

            if ($matchedPages !== count($pageIds)) {
                $errors['items'] = __('One or more selected pages are invalid for this store.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function isValidCustomUrl(string $value): bool
    {
        if (preg_match('/^#[A-Za-z0-9][A-Za-z0-9._:-]*$/', $value) === 1) {
            return true;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return true;
        }

        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = parse_url($value, PHP_URL_SCHEME);

        return is_string($scheme)
            && in_array(strtolower($scheme), ['http', 'https'], true);
    }

    private function resolveAdminStore(Request $request): Store|RedirectResponse
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        return $store instanceof Store
            ? $store
            : redirect()->route('admin.create-store');
    }
}
