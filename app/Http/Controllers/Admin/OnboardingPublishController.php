<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\OnboardingProgressService;
use App\Services\StorePublishService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OnboardingPublishController extends Controller
{
    public function __invoke(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        OnboardingProgressService $onboardingProgressService,
        StorePublishService $storePublishService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());

        if (! $store instanceof Store) {
            return redirect()->route('admin.create-store');
        }

        $progress = $onboardingProgressService->evaluate($store);

        if (! $this->isReadyToPublish($progress)) {
            return redirect()
                ->to('/admin/onboarding')
                ->withErrors([
                    'publish' => __('Complete the setup steps before publishing.'),
                ]);
        }

        $publishResult = $storePublishService->publish($store);

        if (! (bool) ($publishResult['published'] ?? false)) {
            return redirect()
                ->to('/admin/onboarding')
                ->withErrors([
                    'publish' => __('Unable to publish store.').' '.implode(' ', (array) ($publishResult['reasons'] ?? [])),
                ]);
        }

        return redirect()
            ->to('/admin')
            ->with('status', __('Store published.'))
            ->with('status_type', 'success');
    }

    /**
     * @param  array<string, mixed>  $progress
     */
    private function isReadyToPublish(array $progress): bool
    {
        $publishState = (array) ($progress['publishState'] ?? []);

        return ! (bool) ($progress['isPublished'] ?? false)
            && (bool) ($progress['hasProduct'] ?? false)
            && (bool) ($progress['hasThemeSelection'] ?? false)
            && (bool) ($progress['shippingReady'] ?? false)
            && (bool) ($progress['paymentsReady'] ?? false)
            && (bool) ($publishState['can_publish'] ?? false);
    }
}
