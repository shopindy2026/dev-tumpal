@php
    /** @var \App\Models\StoreTheme|null $theme */
    /** @var array<string, array{name: string, description: string, use_case: string, preview_accent: string, is_published: bool, thumbnail_path: ?string, thumbnail_url: ?string}> $presetCatalog */
    /** @var array{key: string, name: string, description: string, use_case: string, preview_accent: string, is_published: bool, thumbnail_path: ?string, thumbnail_url: ?string}|null $activeTheme */
    /** @var string|null $previewUrl */
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full max-w-6xl space-y-6" data-theme-library-page>
        <x-filament::section :heading="__('Active theme')" data-theme-active-section>
            @if ($activeTheme !== null)
                <x-slot name="afterHeader">
                    <div class="flex flex-wrap gap-2">
                        <x-filament::badge color="success">{{ __('Active') }}</x-filament::badge>
                        <x-filament::badge color="gray">{{ $activeTheme['use_case'] }}</x-filament::badge>
                    </div>
                </x-slot>

                <div class="grid gap-4 lg:grid-cols-[16rem_minmax(0,1fr)] lg:items-center">
                    <div class="overflow-hidden rounded-xl border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5">
                        @if ($activeTheme['thumbnail_url'])
                            <img
                                data-theme-active-thumbnail
                                src="{{ $activeTheme['thumbnail_url'] }}"
                                alt="{{ $activeTheme['name'] }} thumbnail"
                                class="aspect-[4/3] w-full object-cover"
                            >
                        @else
                            <div class="flex aspect-[4/3] items-center justify-center text-gray-400 dark:text-gray-500">
                                <x-filament::icon icon="heroicon-m-photo" class="h-8 w-8" />
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1">
                            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $activeTheme['name'] }}</h2>
                            <p class="max-w-3xl text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $activeTheme['description'] }}</p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <x-filament::button tag="a" href="{{ url('/admin/themes/customize') }}">
                                {{ __('Customize theme') }}
                            </x-filament::button>

                            @if ($previewUrl)
                                <x-filament::button tag="a" href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer" color="gray" outlined icon="heroicon-m-arrow-top-right-on-square">
                                    {{ __('View storefront') }}
                                </x-filament::button>
                            @endif
                        </div>
                    </div>
                </div>
            @else
                <div class="flex flex-col gap-3 rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 dark:border-white/10 dark:bg-white/5">
                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-white text-gray-500 shadow-sm ring-1 ring-gray-200 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10">
                        <x-filament::icon icon="heroicon-m-swatch" class="h-5 w-5" />
                    </div>
                    <div class="space-y-1">
                        <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('No active theme yet') }}</h2>
                        <p class="max-w-xl text-sm leading-6 text-gray-600 dark:text-gray-300">{{ __('Choose a preset below to make it the starting design for this storefront.') }}</p>
                    </div>
                </div>
            @endif
        </x-filament::section>

        <section class="space-y-3">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('Theme presets') }}</h2>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3" data-theme-preset-grid>
                @foreach ($presetCatalog as $presetKey => $preset)
                    @php
                        $isActive = $theme?->selected_at !== null && $theme?->preset_key === $presetKey;
                    @endphp

                    <x-filament::section compact secondary :heading="$preset['name']" data-theme-preset-card data-active="{{ $isActive ? 'true' : 'false' }}">
                        <x-slot name="afterHeader">
                            <div class="flex flex-wrap gap-2">
                                <x-filament::badge :color="$isActive ? 'success' : 'gray'">
                                    {{ $isActive ? __('Active') : __('Available') }}
                                </x-filament::badge>

                                @if (! $preset['is_published'])
                                    <x-filament::badge color="warning">
                                        {{ __('Unpublished') }}
                                    </x-filament::badge>
                                @endif
                            </div>
                        </x-slot>

                        <div class="space-y-4">
                            <div class="overflow-hidden rounded-xl border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5">
                                @if ($preset['thumbnail_url'])
                                    <img
                                        data-theme-thumbnail
                                        src="{{ $preset['thumbnail_url'] }}"
                                        alt="{{ $preset['name'] }} thumbnail"
                                        class="aspect-[4/3] w-full object-cover"
                                    >
                                @else
                                    <div class="flex aspect-[4/3] items-center justify-center text-gray-400 dark:text-gray-500">
                                        <x-filament::icon icon="heroicon-m-photo" class="h-8 w-8" />
                                    </div>
                                @endif
                            </div>

                            <div class="space-y-3">
                                <p class="text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $preset['description'] }}</p>

                                <div class="flex flex-wrap gap-2">
                                    <x-filament::badge color="gray">{{ $preset['use_case'] }}</x-filament::badge>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                @if ($isActive)
                                    <x-filament::button tag="a" href="{{ url('/admin/themes/customize') }}" size="sm">
                                        {{ __('Customize') }}
                                    </x-filament::button>

                                    @if ($previewUrl)
                                        <x-filament::button tag="a" href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer" size="sm" color="gray" outlined>
                                            {{ __('View storefront') }}
                                        </x-filament::button>
                                    @endif
                                @else
                                    <form method="POST" action="{{ route('admin.theme.apply-preset') }}">
                                        @csrf
                                        <input type="hidden" name="preset_key" value="{{ $presetKey }}">
                                        <input type="hidden" name="redirect_to" value="/admin/themes">
                                        <x-filament::button type="submit" size="sm">
                                            {{ __('Activate') }}
                                        </x-filament::button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </x-filament::section>
                @endforeach
            </div>
        </section>
    </div>
</x-filament-panels::page>
