<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Services\CollectionSaveService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CollectionController extends Controller
{
    public function store(Request $request, CollectionSaveService $collectionSaveService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $collection = $collectionSaveService->save($store, [
            ...$request->all(),
            'image_file' => $request->file('image_file'),
        ]);

        return redirect()
            ->to("/admin/collections/{$collection->id}/edit")
            ->with('status', 'Collection saved');
    }

    public function update(Request $request, StoreCollection $collection, CollectionSaveService $collectionSaveService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $this->ensureCollectionBelongsToStore($collection, $store);

        $savedCollection = $collectionSaveService->save($store, [
            ...$request->all(),
            'image_file' => $request->file('image_file'),
        ], $collection);

        return redirect()
            ->to("/admin/collections/{$savedCollection->id}/edit")
            ->with('status', 'Collection updated');
    }

    private function ensureCollectionBelongsToStore(StoreCollection $collection, Store $store): void
    {
        if ($collection->store_id !== $store->id) {
            abort(404);
        }
    }

    private function resolveAdminStore(Request $request): Store|RedirectResponse
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        return $store instanceof Store
            ? $store
            : redirect()->route('admin.create-store');
    }
}
