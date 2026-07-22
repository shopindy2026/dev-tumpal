@php
    $user = auth()->user();
    $dismissedBanners = (array) session('admin.dismissed_banners', []);
@endphp

@if ($user && method_exists($user, 'hasVerifiedEmail') && ! $user->hasVerifiedEmail() && ! ($dismissedBanners['email_verification'] ?? false))
    <div x-data="{ visible: true }" x-show="visible" class="fi-section mb-6 rounded-2xl border border-primary-200 bg-primary-50 px-5 py-4 shadow-sm dark:border-primary-500/20 dark:bg-primary-500/10">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Verify your email address') }}</p>
                <p class="text-sm leading-6 text-gray-700 dark:text-gray-200">
                    {{ __('Check your inbox and verify your merchant account email. You can keep using the admin while unverified.') }}
                </p>
            </div>

            <div class="flex items-start gap-3">
                <form method="POST" action="{{ route('merchant.verification.send') }}">
                    @csrf
                    <x-filament::button type="submit" size="sm" color="primary">
                        {{ __('Resend verification email') }}
                    </x-filament::button>
                </form>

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
                            body: JSON.stringify({ banner: 'email_verification' }),
                        });
                    "
                />
            </div>
        </div>
    </div>
@endif
