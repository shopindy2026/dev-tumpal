@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\StoreMenu> $menus */
    $mainMenu = $menus->firstWhere('key', 'main');
    $footerMenu = $menus->firstWhere('key', 'footer');

    $menuRows = [
        [
            'key' => 'main',
            'title' => __('Main menu'),
            'description' => __('Used in your storefront header navigation.'),
            'count' => (int) ($mainMenu?->items_count ?? 0),
        ],
        [
            'key' => 'footer',
            'title' => __('Footer menu'),
            'description' => __('Used in your storefront footer links.'),
            'count' => (int) ($footerMenu?->items_count ?? 0),
        ],
    ];
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        @include('filament.pages.partials.navigation-tabs')

        @if ($menus->isEmpty())
            <x-filament::section :heading="__('Menus')" :description="__('Manage the two navigation surfaces currently used by the storefront.')">
                <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-10 text-center dark:border-gray-700 dark:bg-gray-800/40">
                    <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ __('No menus yet') }}</h2>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ __('Create or initialize your storefront menus.') }}</p>
                    <x-filament::button
                        tag="a"
                        href="{{ url('/admin/navigation') }}"
                        color="gray"
                        outlined
                        class="mt-4"
                    >
                        {{ __('Create menu') }}
                    </x-filament::button>
                </div>
            </x-filament::section>
        @else
            <x-filament::section :heading="__('Menus')" :description="__('Edit the primary storefront navigation groups without leaving the admin shell.')">
                <div class="grid gap-4 xl:grid-cols-2">
                    @foreach ($menuRows as $row)
                        <article class="rounded-2xl border border-gray-200 bg-gray-50/80 p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                            <div class="flex h-full flex-col gap-4">
                                <div class="space-y-1.5">
                                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ $row['title'] }}</h2>
                                    <p class="text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $row['description'] }}</p>
                                </div>

                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <x-filament::badge color="gray" size="sm">
                                            {{ trans_choice(':count item|:count items', $row['count']) }}
                                        </x-filament::badge>
                                    </div>

                                    <x-filament::button
                                        tag="a"
                                        href="{{ url('/admin/navigation/'.$row['key']) }}"
                                        color="gray"
                                        outlined
                                        size="sm"
                                    >
                                        {{ __('Edit') }}
                                    </x-filament::button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
