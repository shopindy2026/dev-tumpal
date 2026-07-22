<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderReturn;
use App\Models\Refund;
use App\Models\Transaction;
use App\Services\CreateRefundService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RefundRequestController extends Controller
{
    public function store(
        Request $request,
        Transaction $transaction,
        CreateRefundService $createRefundService,
        AdminStoreResolver $adminStoreResolver,
    ): JsonResponse|RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());
        abort_unless($store !== null && (int) $transaction->store_id === (int) $store->id, 404);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'mode' => ['nullable', Rule::in([Refund::MODE_AUTOMATIC, Refund::MODE_MANUAL])],
            'return_id' => ['nullable', 'integer'],
            'redirect_context' => ['nullable', Rule::in(['order', 'return'])],
        ]);

        $returnRecord = null;

        if (filled($validated['return_id'] ?? null)) {
            $returnRecord = OrderReturn::query()
                ->where('store_id', $store->id)
                ->where('order_id', $transaction->order_id)
                ->whereKey((int) $validated['return_id'])
                ->firstOrFail();
        }

        $refund = $createRefundService->create(
            $transaction,
            (int) $validated['amount'],
            $validated['reason'] ?? null,
            $validated['notes'] ?? null,
            $validated['mode'] ?? Refund::MODE_AUTOMATIC,
            $returnRecord,
        );

        if ($request->expectsJson()) {
            return response()->json([
                'refund_id' => $refund->id,
                'status' => $refund->status,
            ], 201);
        }

        $statusMessage = (string) $refund->refund_mode === Refund::MODE_MANUAL
            ? __('Manual refund recorded.')
            : __('Refund request submitted.');

        if (($validated['redirect_context'] ?? 'order') === 'return' && $returnRecord instanceof OrderReturn) {
            return redirect('/admin/returns/'.$returnRecord->id)->with('status', $statusMessage);
        }

        return redirect('/admin/orders/'.$transaction->order_id)->with('status', $statusMessage);
    }
}
