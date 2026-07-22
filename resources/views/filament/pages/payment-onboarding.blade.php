@php
    $paymentStatus = data_get($summary, 'paymentStatus', [
        'key' => 'not_connected',
        'label' => 'Not connected',
        'color' => 'gray',
        'description' => 'Complete payment setup to connect your store to Xendit.',
    ]);
    $checkoutReadiness = data_get($summary, 'checkoutReadiness', []);
    $providerAccount = data_get($summary, 'providerAccount');
    $providerConnection = data_get($summary, 'providerConnection', []);
    $verificationColor = match ($providerAccount?->verification_status) {
        \App\Models\PaymentProviderAccount::VERIFICATION_VERIFIED => 'success',
        \App\Models\PaymentProviderAccount::VERIFICATION_NEEDS_ACTION,
        \App\Models\PaymentProviderAccount::VERIFICATION_REJECTED => 'danger',
        \App\Models\PaymentProviderAccount::VERIFICATION_PENDING_REVIEW,
        \App\Models\PaymentProviderAccount::VERIFICATION_AWAITING_DOCS,
        \App\Models\PaymentProviderAccount::VERIFICATION_SUBMITTED => 'warning',
        default => 'gray',
    };
    $displayNameTruth = data_get($summary, 'displayNameTruth', []);
    $primaryAction = match ($paymentStatus['key']) {
        'not_connected' => ['label' => 'Start business profile', 'href' => url('/admin/settings/payments/onboarding/business')],
        'draft' => ['label' => 'Continue business profile', 'href' => url('/admin/settings/payments/onboarding/business')],
        'active', 'pending_review', 'pending_verification', 'needs_action', 'rejected' => ['label' => 'Review submitted information', 'href' => url('/admin/settings/payments/onboarding/status')],
        default => ['label' => 'Continue business profile', 'href' => url('/admin/settings/payments/onboarding/business')],
    };
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Onboarding summary / status card" description="Keep the merchant-facing onboarding state separate from provider lifecycle and checkout readiness.">
            <div class="space-y-6">
                <div class="grid gap-3 md:grid-cols-3">
                    <article class="rounded-2xl border border-gray-200 bg-gray-50/80 p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Onboarding status</p>
                        <div class="mt-2 flex items-center gap-2">
                            <x-filament::badge :color="$paymentStatus['color']">{{ $paymentStatus['label'] }}</x-filament::badge>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $paymentStatus['description'] }}</p>
                    </article>

                    <article class="rounded-2xl border border-gray-200 bg-gray-50/80 p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Provider verification</p>
                        <div class="mt-2 flex items-center gap-2">
                            <x-filament::badge :color="$verificationColor">{{ data_get($summary, 'lifecycle.verification', 'Not started') }}</x-filament::badge>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Merchant-facing state stays separate from provider lifecycle and payment readiness.</p>
                    </article>

                    <article class="rounded-2xl border border-gray-200 bg-gray-50/80 p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Checkout readiness</p>
                        <div class="mt-2 flex items-center gap-2">
                            <x-filament::badge :color="data_get($checkoutReadiness, 'overall.ready') ? 'success' : 'warning'">
                                {{ data_get($checkoutReadiness, 'overall.label', 'Checkout not ready') }}
                            </x-filament::badge>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ data_get($checkoutReadiness, 'overall.description') }}</p>
                    </article>
                </div>

                <div class="grid gap-4 xl:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    <article class="rounded-2xl border border-primary-200 bg-primary-50/60 p-5 shadow-sm dark:border-primary-400/20 dark:bg-primary-500/10">
                        <p class="text-xs uppercase tracking-[0.14em] text-primary-700 dark:text-primary-200">Business identity</p>
                        <p class="mt-2 text-lg font-semibold text-gray-950 dark:text-white">Enter the business name and business email Shopindy should use to create your payment account.</p>
                        <p class="mt-3 text-sm leading-6 text-gray-700 dark:text-gray-300">
                            Shopindy creates and manages your payment account on the platform side, so you can focus on the business identity first.
                        </p>
                        <div class="mt-4 flex flex-wrap gap-3">
                            <x-filament::button tag="a" :href="$primaryAction['href']">{{ $primaryAction['label'] }}</x-filament::button>
                            <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/review') }}" color="gray" outlined>Review submitted information</x-filament::button>
                        </div>
                    </article>

                    <article class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Later verification</p>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Address, representative, documents, review, and status remain available, but they are secondary in this phase.</p>
                        <div class="mt-4 grid gap-2">
                            <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/address') }}" color="gray" outlined size="sm">Address</x-filament::button>
                            <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/representative') }}" color="gray" outlined size="sm">Representative</x-filament::button>
                            <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/documents') }}" color="gray" outlined size="sm">Documents</x-filament::button>
                            <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/review') }}" color="gray" outlined size="sm">Review</x-filament::button>
                            <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/status') }}" color="gray" outlined size="sm">Status</x-filament::button>
                        </div>
                    </article>

                    <article class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">What to expect</p>
                        <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">Shopindy manages your payment account setup on the platform side.</p>
                        <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">Some provider or customer-facing payment surfaces may show the Shopindy Master Name instead of your business name.</p>
                        <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">Checkout stays disabled until the payment account is actually active.</p>
                        <p class="mt-4 text-sm leading-6 text-gray-600 dark:text-gray-300">Provider connection: <span class="font-semibold text-gray-950 dark:text-white">{{ data_get($providerConnection, 'label', 'Unknown') }}</span></p>
                        <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">Master Name: <span class="font-semibold text-gray-950 dark:text-white">{{ data_get($displayNameTruth, 'masterName', config('services.xendit.master_display_name', config('app.name', 'Shopindy'))) }}</span></p>
                    </article>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Progress steps section" description="Phase 1 requires business identity first. Detailed verification pages remain available for later payment-account expansion work.">
            @include('filament.pages.payment-onboarding.partials.stepper', ['steps' => $steps, 'currentStepKey' => $currentStepKey])
        </x-filament::section>

        <x-filament::section heading="Missing requirements section" description="Show what is still incomplete, blocked, or awaiting provider-side progress.">
            @include('filament.pages.payment-onboarding.partials.missing-requirements', ['missingRequirements' => $missingRequirements])
        </x-filament::section>

        <x-filament::section heading="Checkout readiness section" description="Submitting business identity does not make checkout ready on its own.">
            <div class="grid gap-3 xl:grid-cols-4">
                @foreach (['storefront' => 'Storefront', 'payments' => 'Payments', 'billing' => 'Billing', 'overall' => 'Overall readiness'] as $key => $label)
                    <article class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $label }}</p>
                            <x-filament::badge :color="data_get($checkoutReadiness, $key.'.ready') ? 'success' : 'warning'">
                                {{ data_get($checkoutReadiness, $key.'.label') }}
                            </x-filament::badge>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ data_get($checkoutReadiness, $key.'.description') }}</p>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Actions / next steps section" description="Guide the merchant to the next safe onboarding action without overstating readiness.">
            <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-center">
                <div class="grid gap-2">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ data_get($summary, 'nextRecommendedAction') }}</p>
                    <p class="text-sm text-gray-600 dark:text-gray-300">Shopindy creates and manages your Owned payment account. Checkout stays disabled until the account is actually active.</p>
                </div>

                <div class="flex flex-wrap gap-3">
                    <x-filament::button tag="a" :href="$primaryAction['href']">{{ $primaryAction['label'] }}</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/status') }}" color="gray" outlined>Review submitted information</x-filament::button>
                    @if ($providerAccount?->hasRealProviderIdentity())
                        <form method="POST" action="{{ route('admin.settings.payments.status.refresh') }}" class="inline">
                            @csrf
                            <x-filament::button type="submit" color="gray" outlined>Refresh status</x-filament::button>
                        </form>
                    @endif
                    <x-filament::button tag="a" href="mailto:merchant-support@shopindy.test" color="gray" outlined>Contact support</x-filament::button>
                </div>
            </div>
            <div class="mt-4 rounded-2xl border border-info-500/20 bg-info-50 p-4 text-sm text-info-900 dark:border-info-400/20 dark:bg-info-500/10 dark:text-info-100">
                <p class="font-semibold">Later-phase verification surfaces</p>
                <p class="mt-1">Address, representative, and document pages stay available for future verification expansion, but they do not block this Phase 1 Owned-account foundation flow.</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
