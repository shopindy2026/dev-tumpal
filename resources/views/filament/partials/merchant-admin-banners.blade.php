@if (session('status'))
    <div class="fi-section mb-6 rounded-2xl border border-success-200 bg-success-50 px-5 py-4 shadow-sm dark:border-success-500/20 dark:bg-success-500/10">
        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ session('status') }}</p>
    </div>
@endif

@if (session('error'))
    <div class="fi-section mb-6 rounded-2xl border border-danger-200 bg-danger-50 px-5 py-4 shadow-sm dark:border-danger-500/20 dark:bg-danger-500/10">
        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ session('error') }}</p>
    </div>
@endif

@include('filament.partials.email-verification-banner')
@include('filament.partials.billing-banner')
