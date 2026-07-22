<x-filament-panels::page>
    <x-filament::section heading="Payment KYC review queue">
        @if ($reviews->isEmpty())
            <p class="text-sm text-gray-600 dark:text-gray-300">No payment KYC submissions are waiting for review.</p>
        @else
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            @foreach (['Store', 'Business name', 'Business email', 'Provider account ID', 'Xendit status', 'Platform review', 'Submitted', 'Action'] as $heading)
                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($reviews as $review)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $review->store?->name ?? 'Store removed' }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $review->onboardingProfile?->business_name ?: 'Not provided' }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $review->onboardingProfile?->business_email ?: 'Not provided' }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $review->paymentProviderAccount?->provider_account_id ?: 'Pending provider id' }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ str($review->paymentProviderAccount?->provider_status ?? 'unknown')->replace('_', ' ')->title() }}</td>
                                <td class="px-4 py-3">
                                    <x-filament::badge :color="match ($review->status) {
                                        'approved' => 'success',
                                        'rejected' => 'danger',
                                        default => 'warning',
                                    }">
                                        {{ str($review->status)->replace('_', ' ')->title() }}
                                    </x-filament::badge>
                                </td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ optional($review->submitted_at)->format('Y-m-d H:i') ?: 'Not submitted' }}</td>
                                <td class="px-4 py-3">
                                    <x-filament::button tag="a" size="sm" href="{{ url('/platform/payment-kyc-reviews/'.$review->id) }}">
                                        Review
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
