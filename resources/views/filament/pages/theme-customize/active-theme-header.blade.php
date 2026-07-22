@php
    /** @var array{name: string, description: string, use_case: string, preview_accent: string} $activeThemeMeta */
    /** @var string|null $lastUpdatedLabel */
    /** @var string|null $previewUrl */
@endphp

<div class="grid gap-5 xl:grid-cols-[minmax(0,1.7fr)_minmax(18rem,1fr)] xl:items-start">
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $activeThemeMeta['name'] }}</h2>
            <x-filament::badge color="success">{{ __('Active') }}</x-filament::badge>
            <x-filament::badge color="gray">{{ $activeThemeMeta['use_case'] }}</x-filament::badge>
        </div>

        <p class="max-w-2xl text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ $activeThemeMeta['description'] }}
        </p>

        @if ($lastUpdatedLabel)
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Last updated :date', ['date' => $lastUpdatedLabel]) }}</p>
        @endif
    </div>

    <div class="grid gap-4">
        <div class="flex flex-wrap justify-end gap-3">
            @if ($previewUrl)
                <x-filament::button tag="a" href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer" color="gray" outlined icon="heroicon-m-arrow-top-right-on-square">
                    {{ __('Preview storefront') }}
                </x-filament::button>
            @endif

            <x-filament::button type="button" color="gray" outlined x-bind:disabled="isSubmitting" x-on:click="submitDraft()">
                <span x-show="! (isSubmitting && submitAction === 'draft')">{{ __('Save draft') }}</span>
                <span x-show="isSubmitting && submitAction === 'draft'">{{ __('Saving draft...') }}</span>
            </x-filament::button>

            <x-filament::button type="button" x-bind:disabled="isSubmitting" x-on:click="requestPublish()">
                <span x-show="! (isSubmitting && submitAction === 'publish')">{{ __('Publish changes') }}</span>
                <span x-show="isSubmitting && submitAction === 'publish'">{{ __('Publishing...') }}</span>
            </x-filament::button>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="rounded-xl bg-gradient-to-br {{ $activeThemeMeta['preview_accent'] }} p-4 shadow-sm">
                <div class="rounded-xl border border-white/70 bg-white/85 p-4 backdrop-blur dark:border-white/15 dark:bg-gray-950/70">
                    <p class="text-xs font-medium uppercase tracking-[0.22em] text-gray-500 dark:text-gray-400">{{ __('Draft preset') }}</p>
                    <p class="mt-2 text-base font-semibold text-gray-950 dark:text-white">{{ $activeThemeMeta['name'] }}</p>
                    <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
                        {{ $activeThemeMeta['use_case'] }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
