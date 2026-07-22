<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\StoreSettingsSaveService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StoreSettingsController extends Controller
{
    public function __construct(
        private readonly StoreSettingsSaveService $storeSettingsSaveService,
    ) {}

    public function edit(Request $request): View|RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        return view('admin.settings.store', [
            'store' => $store,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $this->storeSettingsSaveService->save(
            $store,
            [
                ...$request->all(),
                'timezone' => $request->input('timezone', $store->reportingTimezone()),
                'logo_file' => $request->file('logo_file'),
            ],
        );

        return redirect()
            ->to('/admin/settings/store')
            ->with('status', 'Store settings updated');
    }

    private function resolveAdminStore(Request $request): Store|RedirectResponse
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        return $store instanceof Store
            ? $store
            : redirect()->route('admin.create-store');
    }
}
