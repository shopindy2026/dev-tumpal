<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\HandleSuggestionService;
use App\Services\MerchantAccessService;
use App\Services\OnboardingProgressService;
use App\Support\AdminStoreResolver;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class Onboarding extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rocket-launch';

    protected static ?string $navigationLabel = 'Onboarding';

    protected static string|\UnitEnum|null $navigationGroup = 'Store';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'onboarding';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_ONBOARDING;

    protected string $view = 'filament.pages.onboarding';

    #[Locked]
    public string $storeName = '';

    #[Locked]
    public string $identityDomain = '';

    /**
     * @var list<array{title: string, description: string, status_label: string, status_color: string, action_label: string, action_enabled: bool, action_url: ?string, action_route?: ?string}>
     */
    #[Locked]
    public array $steps = [];

    public function mount(
        HandleSuggestionService $handleSuggestionService,
        OnboardingProgressService $onboardingProgressService,
    ): void {
        $store = $this->resolveAdminStore();

        if (! $store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $progress = $onboardingProgressService->evaluate($store);

        if ((bool) ($progress['isComplete'] ?? false)) {
            $this->redirect('/admin', navigate: true);

            return;
        }

        $this->storeName = $store->name;
        $this->identityDomain = (string) ($store->domains()
            ->where('type', 'identity')
            ->where('is_primary', true)
            ->value('hostname') ?? $handleSuggestionService->identityHostname($store->handle));

        $publishState = (array) ($progress['publishState'] ?? []);
        $shippingState = (array) ($progress['shippingState'] ?? []);
        $paymentState = (array) ($progress['paymentState'] ?? []);
        $hasThemeSelection = (bool) ($progress['hasThemeSelection'] ?? false);
        $hasProduct = (bool) ($progress['hasProduct'] ?? false);
        $isPublished = (bool) ($progress['isPublished'] ?? false);
        $shippingReady = (bool) ($progress['shippingReady'] ?? false);
        $shippingStatus = (array) ($shippingState['status'] ?? []);
        $paymentStatus = (array) ($paymentState['paymentStatus'] ?? []);
        $paymentsReady = (bool) ($progress['paymentsReady'] ?? false);
        $paymentStepState = $this->paymentStepState((string) ($paymentStatus['key'] ?? 'not_connected'));
        $publishRequirement = (string) ($publishState['reasons'][0] ?? 'Publish once your products and core settings are ready.');
        $canPublishFromOnboarding = ! $isPublished
            && $hasProduct
            && $hasThemeSelection
            && $shippingReady
            && $paymentsReady
            && (bool) ($publishState['can_publish'] ?? false);

        $this->steps = [
            [
                'title' => __('Add first product'),
                'description' => __('Create your first item so customers can start browsing your catalog.'),
                'status_label' => $hasProduct ? __('Completed') : __('Not started'),
                'status_color' => $hasProduct ? 'success' : 'gray',
                'action_label' => $hasProduct ? __('Done') : __('Add product'),
                'action_enabled' => ! $hasProduct,
                'action_url' => $hasProduct ? null : '/admin/products/create',
            ],
            [
                'title' => __('Choose theme preset'),
                'description' => __('Pick your initial storefront style before publishing.'),
                'status_label' => $hasThemeSelection ? __('Completed') : __('Ready'),
                'status_color' => $hasThemeSelection ? 'success' : 'warning',
                'action_label' => $hasThemeSelection ? __('Done') : __('Browse themes'),
                'action_enabled' => ! $hasThemeSelection,
                'action_url' => $hasThemeSelection ? null : '/admin/themes',
            ],
            [
                'title' => __('Set up shipping'),
                'description' => __('Prepare shipping settings so orders can be fulfilled correctly.'),
                'status_label' => $shippingReady ? __('Completed') : __((string) ($shippingStatus['label'] ?? 'Not started')),
                'status_color' => $shippingReady ? 'success' : (string) ($shippingStatus['color'] ?? 'gray'),
                'action_label' => $shippingReady ? __('Done') : __('Open shipping'),
                'action_enabled' => ! $shippingReady,
                'action_url' => $shippingReady ? null : '/admin/settings/shipping',
            ],
            [
                'title' => __('Activate payments'),
                'description' => __('Enable payments to accept customer transactions safely.'),
                'status_label' => $paymentsReady ? __('Completed') : $paymentStepState['label'],
                'status_color' => $paymentsReady ? 'success' : $paymentStepState['color'],
                'action_label' => $paymentsReady ? __('Done') : __('Open payments'),
                'action_enabled' => ! $paymentsReady,
                'action_url' => $paymentsReady ? null : '/admin/settings/payments',
            ],
            [
                'title' => __('Publish store'),
                'description' => $isPublished
                    ? __('Your storefront is published and customers can browse it now.')
                    : __($publishRequirement),
                'status_label' => $isPublished ? __('Published') : ($canPublishFromOnboarding ? __('Ready') : __('Not Ready')),
                'status_color' => $isPublished ? 'success' : ($canPublishFromOnboarding ? 'warning' : 'danger'),
                'action_label' => $isPublished ? __('Done') : ($canPublishFromOnboarding ? __('Publish') : __('Coming next')),
                'action_enabled' => $canPublishFromOnboarding,
                'action_url' => null,
                'action_route' => $canPublishFromOnboarding ? route('admin.onboarding.publish') : null,
            ],
        ];
    }

    public function getTitle(): string
    {
        return __('Onboarding');
    }

    public function getHeading(): string
    {
        return __('Welcome to your store');
    }

    public function getSubheading(): ?string
    {
        return __('Your store has been created. Next, set up the essentials before publishing.');
    }

    public static function shouldRegisterNavigation(): bool
    {
        if (! auth()->check()) {
            return false;
        }

        if (! app(MerchantAccessService::class)->currentUserCanAccessModule(MerchantAccessService::MODULE_ONBOARDING)) {
            return false;
        }

        $store = app(AdminStoreResolver::class)->resolve(auth()->user());

        if (! $store instanceof Store) {
            return false;
        }

        return ! app(OnboardingProgressService::class)->isComplete($store);
    }

    /**
     * @return array{label: string, color: string}
     */
    private function paymentStepState(string $key): array
    {
        return match ($key) {
            'active' => ['label' => __('Completed'), 'color' => 'success'],
            'pending_review', 'pending_verification' => ['label' => __('In review'), 'color' => 'warning'],
            'needs_action', 'rejected', 'suspended' => ['label' => __('Needs attention'), 'color' => 'danger'],
            default => ['label' => __('Not started'), 'color' => 'gray'],
        };
    }
}
