@php
    $laterVerificationKeys = ['address', 'representative', 'documents', 'review', 'status', 'verification'];
@endphp

<div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
    @foreach ($steps as $step)
        @php
            $isCurrent = ($currentStepKey ?? null) === $step['key'];
            $isLaterVerification = in_array($step['key'], $laterVerificationKeys, true);
        @endphp
        <a
            href="{{ $step['url'] }}"
            @class([
                'rounded-xl border p-4 transition',
                'border-primary-500/40 bg-primary-50 ring-1 ring-primary-500/10 dark:border-primary-400/30 dark:bg-primary-500/10' => $isCurrent,
                'border-gray-200 bg-white hover:border-primary-300 dark:border-white/10 dark:bg-white/5' => ! $isCurrent && ! $isLaterVerification,
                'border-gray-200 bg-gray-50/70 text-gray-600 hover:border-primary-300 dark:border-white/10 dark:bg-white/5 dark:text-gray-300' => ! $isCurrent && $isLaterVerification,
            ])
        >
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $step['label'] }}</p>
                    @if ($isLaterVerification && ! $isCurrent)
                        <p class="mt-1 text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Later verification</p>
                    @endif
                </div>
                <x-filament::badge :color="data_get($step, 'state.color', 'gray')">
                    {{ data_get($step, 'state.label', 'Not started') }}
                </x-filament::badge>
            </div>
        </a>
    @endforeach
</div>
