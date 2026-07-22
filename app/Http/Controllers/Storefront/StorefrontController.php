<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreMenu;
use App\Models\StorePage;
use App\Models\StoreTheme;
use App\Services\StoreThemeService;
use App\Support\CurrentStore;
use App\Support\StorefrontCart;
use App\Support\StorefrontThemeResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

abstract class StorefrontController extends Controller
{
    private static ?HtmlSanitizer $storefrontHtmlSanitizer = null;

    public function __construct(
        protected readonly CurrentStore $currentStore,
        protected readonly StoreThemeService $themeService,
        protected readonly StorefrontCart $cart,
        protected readonly StorefrontThemeResolver $themeResolver,
    ) {}

    protected function storefrontInertia(string $pageName, array $data = []): InertiaResponse
    {
        $store = $this->currentStore();
        $theme = $this->themeService->ensureForStore($store);

        return $this->storefrontInertiaForStore($store, $theme, $pageName, $data);
    }

    protected function storefrontInertiaForStore(Store $store, StoreTheme $theme, string $pageName, array $data = [], bool $isPreview = false): InertiaResponse
    {
        $themeKey = $this->themeResolver->themeKeyForTheme($theme);

        return Inertia::render('StorefrontApp', array_merge(
            $this->sharedInertiaData($store, $theme, $themeKey, $isPreview),
            [
                'page' => [
                    'name' => $pageName,
                ],
            ],
            $data,
        ));
    }

    protected function currentStore(): Store
    {
        $store = $this->currentStore->get();

        abort_if($store === null, 404);

        return $store;
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedInertiaData(Store $store, StoreTheme $theme, string $themeKey, bool $isPreview = false): array
    {
        $globalSettings = is_array($theme->global_settings_json) ? $theme->global_settings_json : [];
        $backgroundColor = $this->normalizeThemeHexColor($globalSettings['background_color'] ?? null, '#F8FAFC');
        $fontPreset = $this->normalizeThemeOption($globalSettings['font_preset'] ?? null, ['modern', 'elegant', 'editorial', 'minimal'], 'modern');
        $buttonStyle = $this->normalizeThemeOption($globalSettings['button_style'] ?? null, ['pill', 'rounded', 'sharp'], 'pill');
        $pageWidth = $this->normalizeThemeOption($globalSettings['page_width'] ?? null, ['compact', 'standard', 'wide'], 'standard');
        $mainMenu = $this->resolveMenu($store, $globalSettings, 'main');
        $footerMenu = $this->resolveMenu($store, $globalSettings, 'footer');
        $customerUser = Auth::guard('customer')->user();
        $customerUser = $customerUser instanceof Customer && (int) $customerUser->store_id === (int) $store->id
            ? $customerUser
            : null;

        return [
            'csrfToken' => csrf_token(),
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'handle' => $store->handle,
                'status' => $store->status,
                'logoUrl' => $store->logo_url,
            ],
            'theme' => [
                'key' => $themeKey,
                'isPreview' => $isPreview,
                'global' => [
                    'logoUrl' => (string) ($globalSettings['logo_url'] ?? $store->logo_url ?? ''),
                    'primaryColor' => (string) ($globalSettings['primary_color'] ?? '#F59E0B'),
                    'accentColor' => (string) ($globalSettings['accent_color'] ?? '#1F2937'),
                    'backgroundColor' => $backgroundColor,
                    'fontPreset' => $fontPreset,
                    'buttonStyle' => $buttonStyle,
                    'pageWidth' => $pageWidth,
                    'whatsappNumber' => (string) ($globalSettings['whatsapp_number'] ?? ''),
                    'socialLinks' => [
                        'instagram' => (string) data_get($globalSettings, 'social_links.instagram', ''),
                        'facebook' => (string) data_get($globalSettings, 'social_links.facebook', ''),
                        'tiktok' => (string) data_get($globalSettings, 'social_links.tiktok', ''),
                        'youtube' => (string) data_get($globalSettings, 'social_links.youtube', ''),
                    ],
                ],
            ],
            'navigation' => [
                'main' => $this->mapMenuItems($store, $mainMenu?->items ?? collect()),
                'footer' => $this->mapMenuItems($store, $footerMenu?->items ?? collect()),
            ],
            'cart' => $this->cart->summary($store),
            'customer' => $customerUser === null ? null : [
                'id' => $customerUser->id,
                'name' => $customerUser->name,
                'email' => $customerUser->email,
                'emailVerifiedAt' => $customerUser->email_verified_at?->toIso8601String(),
            ],
        ];
    }

    protected function normalizeThemeHexColor(mixed $value, string $fallback): string
    {
        $color = strtoupper(trim((string) $value));

        return preg_match('/^#(?:[0-9A-F]{3}|[0-9A-F]{6})$/', $color) === 1
            ? $color
            : $fallback;
    }

    /**
     * @param  array<int, string>  $allowed
     */
    protected function normalizeThemeOption(mixed $value, array $allowed, string $fallback): string
    {
        $option = (string) $value;

        return in_array($option, $allowed, true) ? $option : $fallback;
    }

    protected function sanitizeStorefrontHtml(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        return $this->storefrontHtmlSanitizer()->sanitize($html);
    }

    private function storefrontHtmlSanitizer(): HtmlSanitizer
    {
        return self::$storefrontHtmlSanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
                ->allowMediaSchemes(['http', 'https'])
                ->forceAttribute('a', 'rel', 'noopener noreferrer')
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function accountCustomerPayload(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'emailVerifiedAt' => $customer->email_verified_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function orderSummaryPayload(Order $order): array
    {
        return [
            'orderNumber' => $order->order_number,
            'createdAt' => $order->created_at?->toIso8601String(),
            'createdAtLabel' => $order->created_at?->format('d M Y'),
            'currency' => $order->currency,
            'totalAmount' => (int) $order->total_amount,
            'statusKey' => $order->storefrontStatusKey(),
            'statusLabel' => $order->storefrontStatusLabel(),
            'paymentStatusLabel' => $order->paymentStatusLabel(),
            'href' => route('storefront.account.orders.show', $order->order_number),
        ];
    }

    /**
     * @param  array<string, mixed>  $paymentPresentation
     * @return array<string, mixed>
     */
    protected function orderDetailPayload(Order $order, ?PaymentAttempt $latestVisiblePaymentAttempt = null, array $paymentPresentation = []): array
    {
        return [
            ...$this->orderSummaryPayload($order),
            'publicStatusHref' => route('storefront.orders.status', ['orderNumber' => $order->order_number]),
            'retryPaymentHref' => route('storefront.orders.retry-payment', ['orderNumber' => $order->order_number]),
            'itemsSubtotalAmount' => (int) $order->items_subtotal_amount,
            'discountAmount' => (int) $order->discount_amount,
            'shippingAmount' => (int) $order->shipping_amount,
            'items' => $order->items->map(static fn ($item): array => [
                'title' => $item->title_snapshot,
                'variant' => $item->variant_snapshot,
                'quantity' => (int) $item->quantity,
                'lineSubtotalAmount' => (int) $item->line_subtotal_amount,
            ])->values()->all(),
            'shippingAddress' => $order->shippingAddress === null ? null : [
                'recipientName' => $order->shippingAddress->recipient_name,
                'phone' => $order->shippingAddress->phone,
                'addressLine1' => $order->shippingAddress->address_line1,
                'addressLine2' => $order->shippingAddress->address_line2,
                'subdistrictName' => $order->shippingAddress->subdistrict_name,
                'districtName' => $order->shippingAddress->district_name,
                'cityName' => $order->shippingAddress->city_name,
                'provinceName' => $order->shippingAddress->province_name,
                'postalCode' => $order->shippingAddress->postal_code,
            ],
            'shippingLine' => $order->shippingLine === null ? null : [
                'serviceSummary' => $order->shippingLine->displayServiceSummary(),
                'etdText' => $order->shippingLine->etd_text,
            ],
            'shipment' => $order->shipment === null ? null : [
                'courierName' => $order->shipment->courier_name,
                'trackingNumber' => $order->shipment->tracking_number,
                'shippedAtLabel' => $order->shipment->shipped_at?->format('d M Y H:i'),
                'awbNumber' => $order->shipment->awb_number,
                'deliveryStatus' => $order->shipment->delivery_status,
                'liveTrackingUrl' => $order->shipment->provider_live_tracking_url,
                'lastUpdatedLabel' => $order->shipment->last_provider_sync_at?->format('d M Y H:i'),
                'trackingEvents' => $order->shipment->trackingEvents->map(static fn ($event): array => [
                    'status' => $event->normalized_status,
                    'description' => $event->description,
                    'occurredAtLabel' => $event->occurred_at?->format('d M Y H:i'),
                ])->values()->all(),
            ],
            'latestVisiblePaymentAttempt' => $latestVisiblePaymentAttempt === null ? null : [
                'paymentMethodCode' => $latestVisiblePaymentAttempt->payment_method_code,
                'paymentMethodLabel' => $latestVisiblePaymentAttempt->paymentMethodLabel(),
                'providerReferenceId' => $latestVisiblePaymentAttempt->provider_reference_id,
                'providerCheckoutUrl' => $latestVisiblePaymentAttempt->provider_checkout_url,
                'expiresAtLabel' => $latestVisiblePaymentAttempt->expires_at?->format('d M Y H:i'),
            ],
            'paymentPresentation' => $paymentPresentation,
        ];
    }

    protected function resolveMenu(Store $store, array $globalSettings, string $key): ?StoreMenu
    {
        $selectedMenuId = $globalSettings[$key.'_menu_id'] ?? null;

        if (is_numeric($selectedMenuId)) {
            $menu = StoreMenu::query()
                ->with('items')
                ->where('store_id', $store->id)
                ->whereKey((int) $selectedMenuId)
                ->first();

            if ($menu !== null) {
                return $menu;
            }
        }

        return StoreMenu::query()
            ->with('items')
            ->where('store_id', $store->id)
            ->where('key', $key)
            ->first();
    }

    /**
     * @param  Collection<int, MenuItem>  $items
     * @return array<int, array{label: string, href: string, is_external: bool, open_in_new_tab: bool}>
     */
    protected function mapMenuItems(Store $store, Collection $items): array
    {
        $collectionIds = $items->where('link_type', 'collection')->pluck('link_ref_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->all();
        $productIds = $items->where('link_type', 'product')->pluck('link_ref_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->all();
        $pageIds = $items->where('link_type', 'page')->pluck('link_ref_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->all();

        $collections = StoreCollection::query()
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->whereIn('id', $collectionIds)
            ->get()
            ->keyBy('id');

        $products = Product::query()
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $pages = StorePage::query()
            ->where('store_id', $store->id)
            ->where('is_enabled', true)
            ->whereIn('id', $pageIds)
            ->get()
            ->keyBy('id');

        return $items
            ->map(function (MenuItem $item) use ($collections, $pages, $products): ?array {
                $href = match ($item->link_type) {
                    'home' => '/',
                    'collection' => $collections->get($item->link_ref_id)?->slug ? '/collections/'.$collections->get($item->link_ref_id)?->slug : null,
                    'product' => $products->get($item->link_ref_id)?->slug ? '/products/'.$products->get($item->link_ref_id)?->slug : null,
                    'page' => $pages->get($item->link_ref_id)?->type ? '/pages/'.$pages->get($item->link_ref_id)?->type : null,
                    'custom_url' => $item->url,
                    default => null,
                };

                if ($href === null || trim((string) $href) === '') {
                    return null;
                }

                return [
                    'label' => $item->label,
                    'href' => $href,
                    'is_external' => filter_var($href, FILTER_VALIDATE_URL) !== false,
                    'open_in_new_tab' => (bool) $item->open_new_tab,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
