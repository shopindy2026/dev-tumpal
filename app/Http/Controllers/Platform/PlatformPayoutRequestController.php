<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PayoutRequest;
use App\Services\ProcessPayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PlatformPayoutRequestController extends Controller
{
    public function process(
        Request $request,
        PayoutRequest $payoutRequest,
        ProcessPayoutService $processPayoutService,
    ): RedirectResponse {
        $processPayoutService->approveAndProcess($payoutRequest, $request->user());

        return redirect()
            ->to('/platform/payout-requests/'.$payoutRequest->id)
            ->with('status', 'Payout request approved and sent for processing.');
    }

    public function reject(
        Request $request,
        PayoutRequest $payoutRequest,
        ProcessPayoutService $processPayoutService,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $processPayoutService->reject(
            $payoutRequest,
            (string) ($validated['reason'] ?? 'Rejected by platform admin.'),
            $request->user(),
        );

        return redirect()
            ->to('/platform/payout-requests/'.$payoutRequest->id)
            ->with('status', 'Payout request rejected.');
    }

    public function refresh(
        PayoutRequest $payoutRequest,
        ProcessPayoutService $processPayoutService,
    ): RedirectResponse {
        $processPayoutService->refreshStatus($payoutRequest);

        return redirect()
            ->to('/platform/payout-requests/'.$payoutRequest->id)
            ->with('status', 'Payout provider status refreshed.');
    }
}
