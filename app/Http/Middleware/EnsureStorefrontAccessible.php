<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Services\StoreThemeService;
use App\Support\CurrentStore;
use App\Support\StorefrontThemeResolver;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureStorefrontAccessible
{
    public function __construct(
        private readonly CurrentStore $currentStore,
        private readonly StoreThemeService $themeService,
        private readonly StorefrontThemeResolver $themeResolver,
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $store = $this->currentStore->get();

        if ($store === null) {
            abort(404);
        }

        return match ($store->status) {
            'coming_soon' => Inertia::render('StorefrontApp', $this->statusPayload('StorefrontStatus', 'coming_soon', $store->name.' is coming soon', 'We are getting everything ready for launch. Check back soon.', $store))->toResponse($request),
            'suspended' => Inertia::render('StorefrontApp', $this->statusPayload('StorefrontStatus', 'suspended', 'Store Unavailable', 'This storefront is currently unavailable.', $store))->toResponse($request),
            'published' => $next($request),
            default => $this->handleUnknownStatus(),
        };
    }

    private function handleUnknownStatus(): never
    {
        // TODO: Replace with centralized status handling if more statuses are introduced.
        abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(string $pageName, string $statusKey, string $title, string $message, Store $store): array
    {
        $theme = $this->themeService->ensureForStore($store);
        $themeKey = $this->themeResolver->themeKeyForTheme($theme);

        return [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'handle' => $store->handle,
                'status' => $store->status,
                'logoUrl' => $store->logo_url,
            ],
            'theme' => [
                'key' => $themeKey,
                'isPreview' => false,
                'global' => [
                    'logoUrl' => $store->logo_url,
                    'primaryColor' => '#F59E0B',
                    'accentColor' => '#1F2937',
                    'whatsappNumber' => '',
                    'socialLinks' => [],
                ],
            ],
            'navigation' => ['main' => [], 'footer' => []],
            'cart' => ['items' => [], 'item_count' => 0, 'subtotal_amount' => 0],
            'customer' => null,
            'page' => ['name' => $pageName],
            'storefrontStatus' => [
                'statusKey' => $statusKey,
                'title' => $title,
                'message' => $message,
            ],
        ];
    }
}
