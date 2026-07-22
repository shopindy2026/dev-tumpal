<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\MediaStorageService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    public function store(Request $request, MediaStorageService $mediaStorageService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
        ]);

        $mediaStorageService->storeThemeImage(
            store: $store,
            file: $validated['image'],
        );

        return redirect()
            ->to('/admin/media')
            ->with('status', __('Image uploaded.'));
    }

    public function destroy(Request $request, MediaStorageService $mediaStorageService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:2048'],
        ]);

        $path = trim((string) $validated['path']);

        abort_unless($mediaStorageService->isStoreThemeImagePath($store, $path), 404);

        if ($mediaStorageService->themeImageIsReferenced($store, $path)) {
            return redirect()
                ->to('/admin/media')
                ->withErrors([
                    'path' => __('This image is still used by the current theme. Remove it from the theme editor before deleting.'),
                ]);
        }

        abort_unless($mediaStorageService->deleteThemeImage($store, $path), 404);

        return redirect()
            ->to('/admin/media')
            ->with('status', __('Image deleted.'));
    }

    private function resolveAdminStore(Request $request): Store
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        abort_unless($store instanceof Store, 403);

        return $store;
    }
}
