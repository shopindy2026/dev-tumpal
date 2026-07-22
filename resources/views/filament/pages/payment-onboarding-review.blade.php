<x-filament-panels::page>
    <div class="grid gap-6">
        <x-filament::section heading="Readiness note">
            <div class="rounded-xl border border-warning-500/20 bg-warning-50 p-4 text-sm text-warning-900 dark:border-warning-400/20 dark:bg-warning-500/10 dark:text-warning-100">
                <p class="font-semibold">Phase 1 submits Owned account foundation only</p>
                <p class="mt-1">Submitting this step gives Shopindy the business identity needed to create and manage your Owned payment account. Your store is not Active until the account is actually activated.</p>
            </div>
            @error('onboarding')
                <p class="mt-3 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </x-filament::section>

        <x-filament::section heading="{{ data_get($reviewSections, 'business.heading', 'Business profile summary') }}">
            <dl class="grid gap-3 md:grid-cols-2">
                @foreach (data_get($reviewSections, 'business.rows', []) as $row)
                    @if (in_array($row['label'], ['Business name', 'Business email'], true))
                        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <dt class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $row['label'] }}</dt>
                            <dd class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">{{ $row['value'] ?: 'Not provided yet' }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </x-filament::section>

        <x-filament::section heading="Submit section">
            <div class="mt-4 flex flex-wrap gap-3">
                <form method="POST" action="{{ route('admin.settings.payments.onboarding.review.submit') }}" class="inline">
                    @csrf
                    <x-filament::button type="submit">Submit payment account foundation</x-filament::button>
                </form>
                <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/business') }}" color="gray" outlined>Back</x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
