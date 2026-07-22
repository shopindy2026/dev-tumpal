<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CreateStoreService;
use App\Services\HandleSuggestionService;
use App\Services\MerchantAuthAppearanceService;
use App\Support\MerchantRegistrationHandoff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CreateStoreController extends Controller
{
    public function create(
        Request $request,
        HandleSuggestionService $handleSuggestionService,
        MerchantAuthAppearanceService $appearanceService,
    ): View|RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        if ($user->storeUsers()->exists()) {
            return redirect('/admin/onboarding');
        }

        $storeName = (string) old(
            'store_name',
            $request->session()->get(MerchantRegistrationHandoff::STORE_NAME_SESSION_KEY, ''),
        );
        $storeHandle = (string) old('store_handle', '');

        if ($storeHandle === '' && $storeName !== '') {
            $storeHandle = $handleSuggestionService->normalize($storeName);
        }

        return view('admin.create-store', [
            'storeName' => $storeName,
            'storeHandle' => $handleSuggestionService->normalize($storeHandle),
            'previewUrl' => $handleSuggestionService->previewUrl($storeHandle),
            'previewUrlTemplate' => $handleSuggestionService->previewUrl(''),
            'handleManuallyEdited' => $request->session()->hasOldInput('store_handle'),
            'suggestions' => session('handle_suggestions', []),
            'appearance' => $appearanceService->resolve(),
        ]);
    }

    public function store(
        Request $request,
        CreateStoreService $createStoreService,
        HandleSuggestionService $handleSuggestionService,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        if ($user->storeUsers()->exists()) {
            return redirect('/admin/onboarding');
        }

        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:120'],
            'store_handle' => ['required', 'string', 'max:80'],
        ]);

        $normalizedHandle = $handleSuggestionService->normalize((string) $validated['store_handle']);
        $trimmedName = trim((string) $validated['store_name']);

        try {
            $store = $createStoreService->createForUser(
                user: $user,
                storeName: $trimmedName,
                handle: $normalizedHandle,
            );
        } catch (ValidationException $exception) {
            $payload = [
                'store_name' => $trimmedName,
                'store_handle' => $normalizedHandle,
            ];

            $redirect = back()
                ->withErrors($exception->errors())
                ->withInput($payload);

            if ($normalizedHandle !== '' && ! $handleSuggestionService->isAvailable($normalizedHandle)) {
                $redirect->with('handle_suggestions', $handleSuggestionService->suggest($normalizedHandle));
            }

            return $redirect;
        }

        $request->session()->forget(MerchantRegistrationHandoff::STORE_NAME_SESSION_KEY);

        return redirect()
            ->to('/admin/onboarding')
            ->with('store_created', 'Your store has been created')
            ->with('identity_domain', $handleSuggestionService->identityHostname($store->handle));
    }

    public function checkHandle(Request $request, HandleSuggestionService $handleSuggestionService): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        abort_if($user->storeUsers()->exists(), 404);

        $validated = $request->validate([
            'handle' => ['nullable', 'string', 'max:80'],
        ]);

        $normalizedHandle = $handleSuggestionService->normalize((string) ($validated['handle'] ?? ''));
        $available = $handleSuggestionService->isAvailable($normalizedHandle);

        return response()->json([
            'handle' => $normalizedHandle,
            'available' => $available,
            'preview_url' => $handleSuggestionService->previewUrl($normalizedHandle),
            'suggestions' => $available ? [] : $handleSuggestionService->suggest($normalizedHandle),
        ]);
    }
}
