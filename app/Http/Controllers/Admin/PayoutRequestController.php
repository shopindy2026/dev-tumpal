<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PayoutBankAccount;
use App\Services\CreatePayoutRequestService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PayoutRequestController extends Controller
{
    public function store(
        Request $request,
        CreatePayoutRequestService $createPayoutRequestService,
        AdminStoreResolver $adminStoreResolver,
    ): JsonResponse|RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());
        abort_if($store === null, 404);

        $validated = $request->validate([
            'store_id' => ['nullable', 'integer'],
            'payout_bank_account_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        if (isset($validated['store_id'])) {
            abort_unless((int) $validated['store_id'] === (int) $store->id, 404);
        }

        $payoutBankAccount = PayoutBankAccount::query()
            ->where('store_id', $store->id)
            ->where('status', PayoutBankAccount::STATUS_ACTIVE)
            ->findOrFail((int) $validated['payout_bank_account_id']);

        $payoutRequest = $createPayoutRequestService->create(
            $store,
            (int) $validated['amount'],
            $payoutBankAccount,
            $request->user(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'payout_request_id' => $payoutRequest->id,
                'status' => $payoutRequest->status,
            ], 201);
        }

        return redirect()
            ->to('/admin/finance/payouts/'.$payoutRequest->id)
            ->with('status', __('merchant.finance.payout_request.submitted'));
    }
}
