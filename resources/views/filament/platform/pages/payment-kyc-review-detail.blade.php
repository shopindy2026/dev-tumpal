@php
    $canApprove = app(\App\Services\MerchantPaymentPlatformReviewService::class)->canApprove($providerAccount);
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Merchant submission">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Store</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $store?->name ?? 'Store removed' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Platform review status</p>
                    <div class="mt-2">
                        <x-filament::badge :color="match ($review->status) {
                            'approved' => 'success',
                            'rejected' => 'danger',
                            default => 'warning',
                        }">{{ str($review->status)->replace('_', ' ')->title() }}</x-filament::badge>
                    </div>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Business name</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $profile?->business_name ?: 'Not provided' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Business email</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $profile?->business_email ?: 'Not provided' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">No KTP</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $profile?->ktp_number ?: 'Not provided' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Submitted</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ optional($review->submitted_at)->format('Y-m-d H:i') ?: 'Not submitted' }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Xendit status">
            <div class="grid gap-4 md:grid-cols-3">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Provider account ID</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $providerAccount?->provider_account_id ?: 'Pending provider id' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Provider lifecycle</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $providerStatusLabel }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Verification</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $providerVerificationLabel }}</p>
                </article>
            </div>
            <div class="mt-4 rounded-xl border {{ $canApprove ? 'border-success-500/20 bg-success-50 text-success-900 dark:border-success-400/20 dark:bg-success-500/10 dark:text-success-100' : 'border-warning-500/20 bg-warning-50 text-warning-900 dark:border-warning-400/20 dark:bg-warning-500/10 dark:text-warning-100' }} p-4 text-sm">
                <p class="font-semibold">{{ $canApprove ? 'Xendit account is registered.' : 'Approval stays locked until Xendit account registration is confirmed.' }}</p>
                <p class="mt-1">Checkout readiness is still checked separately before customers can pay.</p>
            </div>
        </x-filament::section>

        <x-filament::section heading="Local KYC documents">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach ([
                    'Foto KTP' => $ktpPhoto,
                    'Foto KTP dengan selfie' => $ktpSelfiePhoto,
                ] as $label => $document)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $document?->storage_path ? basename($document->storage_path) : 'Not uploaded' }}</p>
                        @if ($document?->storage_path)
                            <div class="mt-3">
                                <x-filament::button tag="a" size="sm" color="gray" outlined href="{{ route('platform.payment-kyc-reviews.documents.show', $document) }}" target="_blank">
                                    Open document
                                </x-filament::button>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        @if (filled($review->rejection_note))
            <x-filament::section heading="Latest rejection note">
                <div class="rounded-xl border border-danger-500/20 bg-danger-50 p-4 text-sm text-danger-900 dark:border-danger-400/20 dark:bg-danger-500/10 dark:text-danger-100">
                    <p class="font-semibold">{{ $review->rejection_note }}</p>
                </div>
            </x-filament::section>
        @endif

        <x-filament::section heading="Review actions">
            <div class="flex flex-wrap gap-3">
                <form method="POST" action="{{ route('platform.payment-kyc-reviews.approve', $review) }}" class="inline">
                    @csrf
                    @if ($canApprove)
                        <x-filament::button type="submit">Approve</x-filament::button>
                    @else
                        <x-filament::button type="submit" color="gray" outlined disabled>Approve</x-filament::button>
                    @endif
                </form>

                <form method="POST" action="{{ route('platform.payment-kyc-reviews.reject', $review) }}" class="grid gap-3 min-w-[20rem]">
                    @csrf
                    <label class="grid gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <span class="font-medium">Rejection note</span>
                        <textarea name="rejection_note" rows="3" class="rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5">{{ old('rejection_note') }}</textarea>
                    </label>
                    @error('rejection_note') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    <div>
                        <x-filament::button type="submit" color="danger" outlined>Reject</x-filament::button>
                    </div>
                </form>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
