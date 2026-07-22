<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Services\StoreDomainManagementService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DomainController extends Controller
{
    public function store(Request $request, StoreDomainManagementService $storeDomainManagementService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255'],
        ]);

        $domain = $storeDomainManagementService->addCustomDomain($store, (string) $validated['domain']);

        return redirect()
            ->to('/admin/settings/domains/'.$domain->id)
            ->with('status', 'Domain added. Complete the DNS setup to activate it.')
            ->with('status_type', 'success');
    }

    public function retry(Request $request, int $domain, StoreDomainManagementService $storeDomainManagementService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $domainRecord = $this->resolveStoreDomain($store, $domain);
        $storeDomainManagementService->retryVerification($domainRecord);

        return redirect()
            ->back()
            ->with('status', 'Domain verification has been checked again.')
            ->with('status_type', 'success');
    }

    public function setPrimary(Request $request, int $domain, StoreDomainManagementService $storeDomainManagementService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $domainRecord = $this->resolveStoreDomain($store, $domain);
        $storeDomainManagementService->setPrimary($store, $domainRecord);

        return redirect()
            ->to('/admin/settings/domains')
            ->with('status', 'Primary domain updated.')
            ->with('status_type', 'success');
    }

    public function destroy(Request $request, int $domain, StoreDomainManagementService $storeDomainManagementService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $domainRecord = $this->resolveStoreDomain($store, $domain);
        $storeDomainManagementService->remove($store, $domainRecord);

        return redirect()
            ->to('/admin/settings/domains')
            ->with('status', 'Domain removed.')
            ->with('status_type', 'success');
    }

    private function resolveStoreDomain(Store $store, int $domainId): StoreDomain
    {
        return StoreDomain::query()
            ->where('store_id', $store->id)
            ->whereKey($domainId)
            ->firstOrFail();
    }

    private function resolveAdminStore(Request $request): Store|RedirectResponse
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        return $store instanceof Store
            ? $store
            : redirect()->route('admin.create-store');
    }
}
