<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Services\Platform\StoreRiskNoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoreRiskNoteController extends Controller
{
    public function store(Request $request, Store $store, StoreRiskNoteService $storeRiskNoteService): RedirectResponse
    {
        $validated = $request->validate([
            'note_body' => ['required', 'string'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $storeRiskNoteService->add($store, $actor, (string) $validated['note_body']);

        return redirect('/platform/risk/'.$store->id)
            ->with('status', 'Risk note added.');
    }
}
