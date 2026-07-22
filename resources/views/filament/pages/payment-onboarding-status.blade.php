@php
    $paymentStatus = data_get($summary, 'paymentStatus', [
        'key' => 'draft',
        'label' => 'Draft',
        'color' => 'gray',
        'description' => 'Complete payment setup to connect your store to Xendit.',
    ]);
    $providerAccount = data_get($summary, 'providerAccount');
    $providerConnection = data_get($summary, 'providerConnection', []);
    $displayNameTruth = data_get($summary, 'displayNameTruth', []);
    $rejectionNote = data_get($summary, 'platformReviewNote') ?: data_get($summary, 'needsActionReason') ?: data_get($summary, 'rejectionReason');
    $nextAction = match ($paymentStatus['key']) {
        'active' => ['label' => 'Back to payments', 'href' => url('/admin/settings/payments'), 'color' => 'success'],
        'needs_action', 'draft' => ['label' => 'Update business profile', 'href' => url('/admin/settings/payments/onboarding/business'), 'color' => 'primary'],
        default => ['label' => 'Review payments', 'href' => url('/admin/settings/payments'), 'color' => 'primary'],
    };
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Onboarding status">
            <div class="rounded-2xl border border-gray-200 bg-gray-50/80 p-6 shadow-sm dark:border-white/10 dark:bg-white/5">
                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Current status</p>
                <div class="mt-3 flex items-center gap-3">
                    <x-filament::badge :color="$paymentStatus['color']">{{ $paymentStatus['label'] }}</x-filament::badge>
                </div>
                @if ($paymentStatus['key'] !== 'pending_review')
                    <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">{{ $paymentStatus['description'] }}</p>
                @endif
            </div>
        </x-filament::section>

        <x-filament::section heading="Submitted business profile">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Business name</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ data_get($profile, 'business_name', 'Not submitted yet') }}</p>
                </article>
                <article class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Business email</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ data_get($profile, 'business_email', 'Not submitted yet') }}</p>
                </article>
            </div>
        </x-filament::section>

        @if (filled($rejectionNote))
            <x-filament::section heading="Needs action">
                <div class="rounded-2xl border border-danger-500/20 bg-danger-50 p-4 text-sm text-danger-900 dark:border-danger-400/20 dark:bg-danger-500/10 dark:text-danger-100">
                    <p class="font-semibold">{{ $rejectionNote }}</p>
                </div>
            </x-filament::section>
        @endif

        @if (data_get($providerConnection, 'label') === 'Simulated')
            <x-filament::section heading="Non-production fallback">
                <div class="rounded-2xl border border-info-500/20 bg-info-50 p-4 text-sm text-info-900 dark:border-info-400/20 dark:bg-info-500/10 dark:text-info-100">
                    <p class="font-semibold">Non-production fallback mode is active</p>
                    <p class="mt-1">{{ data_get($providerConnection, 'description') }}</p>
                </div>
            </x-filament::section>
        @endif

        <x-filament::section heading="Provider display note">
            <div class="rounded-2xl border border-primary-500/20 bg-primary-50 p-5 text-sm text-primary-900 dark:border-primary-400/20 dark:bg-primary-500/10 dark:text-primary-100">
                <p class="font-semibold">{{ data_get($displayNameTruth, 'headline', 'Provider payment pages may show the platform Master Name.') }}</p>
                <p class="mt-2">{{ data_get($displayNameTruth, 'body', 'Some provider or customer-facing payment surfaces may show the Shopindy platform/master legal name instead of your business name. This is normal for the Owned model.') }}</p>
                <p class="mt-2">Master Name: <span class="font-semibold">{{ data_get($displayNameTruth, 'masterName', config('services.xendit.master_display_name', config('app.name', 'Shopindy'))) }}</span></p>
            </div>
        </x-filament::section>

        <x-filament::section heading="Actions">
            <div class="flex flex-wrap gap-3">
                <x-filament::button tag="a" href="{{ $nextAction['href'] }}" :color="$nextAction['color']">{{ $nextAction['label'] }}</x-filament::button>
                @if ($providerAccount?->hasRealProviderIdentity() && $paymentStatus['key'] !== 'active')
                    <form method="POST" action="{{ route('admin.settings.payments.status.refresh') }}" class="inline">
                        @csrf
                        <x-filament::button type="submit" color="gray" outlined>Refresh status</x-filament::button>
                    </form>
                @endif
                <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/business') }}" color="gray" outlined>Back to business profile</x-filament::button>
                <x-filament::button tag="a" href="mailto:merchant-support@shopindy.test" color="gray" outlined>Contact support</x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
