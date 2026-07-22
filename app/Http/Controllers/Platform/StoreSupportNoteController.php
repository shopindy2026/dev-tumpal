<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\PlatformCoreOpsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoreSupportNoteController extends Controller
{
    public function store(Request $request, Store $store, PlatformCoreOpsService $platformCoreOpsService): RedirectResponse
    {
        $validated = $request->validate([
            'note_body' => ['required', 'string'],
            'tags' => ['nullable', 'string', 'max:255'],
        ]);

        $tags = collect(explode(',', (string) ($validated['tags'] ?? '')))
            ->map(fn (string $tag): string => trim($tag))
            ->filter()
            ->values()
            ->all();

        $platformCoreOpsService->addSupportNote(
            $store,
            $request->user(),
            (string) $validated['note_body'],
            $tags,
        );

        return redirect('/platform/stores/'.$store->id)
            ->with('status', 'Support note added.');
    }
}
