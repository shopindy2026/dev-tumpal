<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Services\Platform\StoreRiskActionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoreRiskActionController extends Controller
{
    public function store(Request $request, Store $store, StoreRiskActionService $storeRiskActionService): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:monitoring,checkout_blocked,suspended'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $result = $storeRiskActionService->apply(
            $store,
            $actor,
            (string) $validated['action'],
            isset($validated['reason']) ? (string) $validated['reason'] : null,
        );

        if (! ($result['changed'] ?? false)) {
            $request->attributes->set('platform_audit_logged', true);

            return redirect('/platform/risk/'.$store->id)
                ->with('status', 'No risk state change was needed.');
        }

        return redirect('/platform/risk/'.$store->id)
            ->with('status', 'Risk action applied.');
    }
}
