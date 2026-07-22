<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\Store;
use App\Services\DiscountSaveService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DiscountController extends Controller
{
    public function store(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        DiscountSaveService $discountSaveService,
    ): RedirectResponse {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $discount = $discountSaveService->save($store, [
            'code' => $request->input('code'),
            'type' => $request->input('type'),
            'value' => $request->input('value'),
            'minimum_subtotal' => $request->input('minimum_subtotal'),
            'usage_limit_total' => $request->input('usage_limit_total'),
            'status' => $request->input('intent') === 'save_activate'
                ? Discount::STATUS_ACTIVE
                : Discount::STATUS_DRAFT,
            'starts_at' => $request->input('starts_at'),
            'ends_at' => $request->input('ends_at'),
        ]);

        return redirect('/admin/discounts/'.$discount->id)->with(
            'status',
            $discount->status === Discount::STATUS_ACTIVE ? __('Discount saved and activated.') : __('Discount saved as draft.')
        );
    }

    public function update(
        Request $request,
        Discount $discount,
        AdminStoreResolver $adminStoreResolver,
        DiscountSaveService $discountSaveService,
    ): RedirectResponse {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $discount = $this->resolveStoreDiscount($store, $discount);
        $discountSaveService->save($store, [
            'code' => $request->input('code'),
            'type' => $request->input('type'),
            'value' => $request->input('value'),
            'minimum_subtotal' => $request->input('minimum_subtotal'),
            'usage_limit_total' => $request->input('usage_limit_total'),
            'status' => $discount->status,
            'starts_at' => $request->input('starts_at'),
            'ends_at' => $request->input('ends_at'),
        ], $discount);

        return redirect('/admin/discounts/'.$discount->id)->with('status', __('Discount updated.'));
    }

    public function activate(Request $request, Discount $discount, AdminStoreResolver $adminStoreResolver): RedirectResponse
    {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $discount = $this->resolveStoreDiscount($store, $discount);
        $discount->update(['status' => Discount::STATUS_ACTIVE]);

        return redirect('/admin/discounts/'.$discount->id)->with('status', __('Discount activated.'));
    }

    public function deactivate(Request $request, Discount $discount, AdminStoreResolver $adminStoreResolver): RedirectResponse
    {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $discount = $this->resolveStoreDiscount($store, $discount);
        $discount->update(['status' => Discount::STATUS_INACTIVE]);

        return redirect('/admin/discounts/'.$discount->id)->with('status', __('Discount deactivated.'));
    }

    private function resolveStore(Request $request, AdminStoreResolver $adminStoreResolver): Store
    {
        $store = $adminStoreResolver->resolve($request->user());

        if (! $store instanceof Store) {
            throw ValidationException::withMessages([
                'store' => __('Store access is unavailable for this account.'),
            ]);
        }

        return $store;
    }

    private function resolveStoreDiscount(Store $store, Discount $discount): Discount
    {
        abort_unless((int) $discount->store_id === (int) $store->id, 404);

        return $discount;
    }
}
