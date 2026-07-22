<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Services\CreateReturnService;
use App\Services\ReturnCompletionService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class OrderReturnController extends Controller
{
    public function store(Request $request, int $order, AdminStoreResolver $adminStoreResolver, CreateReturnService $createReturnService): RedirectResponse
    {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $orderRecord = Order::query()
            ->with(['items.variant', 'transactions.refunds'])
            ->where('store_id', $store->id)
            ->whereKey($order)
            ->firstOrFail();

        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*.quantity' => ['nullable', 'integer', 'min:0'],
            'items.*.restock_to_sellable' => ['nullable', 'boolean'],
            'items.*.reason' => ['nullable', 'string', 'max:120'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'continue_to_refund' => ['nullable', 'boolean'],
        ]);

        try {
            $returnRecord = $createReturnService->create(
                $orderRecord,
                $request->user(),
                $validated['items'],
                $validated['reason'] ?? null,
                $validated['notes'] ?? null,
            );

            if ($request->boolean('continue_to_refund')) {
                return redirect('/admin/orders/'.$orderRecord->id.'/refunds/create?return_id='.$returnRecord->id)
                    ->with('status', __('Return created. Continue with refund handling.'));
            }

            return redirect('/admin/returns/'.$returnRecord->id)
                ->with('status', __('Return created.'));
        } catch (ValidationException $exception) {
            return back()
                ->withInput()
                ->withErrors($exception->errors());
        } catch (\Throwable $exception) {
            report($exception);

            return back()
                ->withInput()
                ->with('error', (string) (Arr::first(Arr::flatten([$exception->getMessage()])) ?? __('The return could not be created right now.')));
        }
    }

    public function complete(Request $request, int $returnRecord, AdminStoreResolver $adminStoreResolver, ReturnCompletionService $returnCompletionService): RedirectResponse
    {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $return = OrderReturn::query()
            ->where('store_id', $store->id)
            ->whereKey($returnRecord)
            ->firstOrFail();

        try {
            $returnCompletionService->complete($return, $request->user()?->id);

            return redirect('/admin/returns/'.$return->id)
                ->with('status', __('Return marked as completed.'));
        } catch (ValidationException $exception) {
            return redirect('/admin/returns/'.$return->id)
                ->withErrors($exception->errors());
        }
    }

    public function cancel(Request $request, int $returnRecord, AdminStoreResolver $adminStoreResolver, ReturnCompletionService $returnCompletionService): RedirectResponse
    {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $return = OrderReturn::query()
            ->where('store_id', $store->id)
            ->whereKey($returnRecord)
            ->firstOrFail();

        try {
            $returnCompletionService->cancel($return);

            return redirect('/admin/returns/'.$return->id)
                ->with('status', __('Return canceled.'));
        } catch (ValidationException $exception) {
            return redirect('/admin/returns/'.$return->id)
                ->withErrors($exception->errors());
        }
    }
}
