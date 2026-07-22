<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MerchantInventoryService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class InventoryAdjustmentController extends Controller
{
    public function store(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        MerchantInventoryService $merchantInventoryService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $validated = $request->validate([
            'variant_id' => ['required', 'integer'],
            'direction' => ['required', 'in:add,remove'],
            'quantity' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'product' => ['nullable', 'integer'],
        ]);

        try {
            $merchantInventoryService->adjustStock(
                $store,
                (int) $validated['variant_id'],
                (string) $validated['direction'],
                (int) $validated['quantity'],
                $request->user()?->id,
                $validated['notes'] ?? null,
            );

            return redirect($this->inventoryUrl($validated))
                ->with('status', $validated['direction'] === 'add' ? __('Stock added.') : __('Stock removed.'));
        } catch (ValidationException $exception) {
            return redirect($this->inventoryUrl($validated))
                ->withInput()
                ->withErrors($exception->errors())
                ->with('error', (string) (Arr::first(Arr::flatten($exception->errors())) ?? __('Inventory could not be adjusted right now.')));
        }
    }

    /**
     * @param  array{product?: int|string|null}  $validated
     */
    private function inventoryUrl(array $validated): string
    {
        $productId = (int) ($validated['product'] ?? 0);

        if ($productId <= 0) {
            return url('/admin/inventory');
        }

        return url('/admin/inventory?product='.$productId);
    }
}
