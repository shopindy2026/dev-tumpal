@php
    $user = auth()->user();
    $dismissedBanners = (array) session('admin.dismissed_banners', []);
    try {
        $store = $user ? app(\App\Support\AdminStoreResolver::class)->resolve($user) : null;
        $canAccessBilling = $user ? app(\App\Services\MerchantAccessService::class)->currentUserCanAccessModule(\App\Services\MerchantAccessService::MODULE_BILLING) : false;
    } catch (\Throwable $exception) {
        $store = null;
        $canAccessBilling = false;
    }
    $banner = $store && $canAccessBilling ? app(\App\Services\MerchantBillingService::class)->banner($store) : null;
@endphp

@if ($banner && ! ($dismissedBanners['billing'] ?? false))
    <div x-data="{ visible: true }" x-show="visible" class="fi-section mb-6 rounded-2xl border px-5 py-4 shadow-sm {{ match ($banner['tone']) {
        'danger' => 'border-danger-200 bg-danger-50 dark:border-danger-500/20 dark:bg-danger-500/10',
        'warning' => 'border-warning-200 bg-warning-50 dark:border-warning-500/20 dark:bg-warning-500/10',
        default => 'border-primary-200 bg-primary-50 dark:border-primary-500/20 dark:bg-primary-500/10',
    } }}">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $banner['title'] }}</p>
                <p class="text-sm leading-6 text-gray-700 dark:text-gray-200">{{ $banner['body'] }}</p>
            </div>

            <div class="flex flex-wrap items-start gap-3">
                @if (filled($banner['primary_action_href'] ?? null))
                    <x-filament::button tag="a" href="{{ $banner['primary_action_href'] }}" size="sm">
                        {{ $banner['primary_action_label'] ?? __('View billing') }}
                    </x-filament::button>
                @endif
                <x-filament::button tag="a" href="{{ url('/admin/billing') }}" color="gray" outlined size="sm">{{ __('View billing') }}</x-filament::button>
                <x-filament::icon-button
                    type="button"
                    color="gray"
                    icon="heroicon-m-x-mark"
                    :label="__('Dismiss banner')"
                    x-on:click.prevent="
                        visible = false;
                        fetch('{{ route('admin.banners.dismiss') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.getAttribute('content') ?? '',
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ banner: 'billing' }),
                        });
                    "
                />
            </div>
        </div>
    </div>
@endif
