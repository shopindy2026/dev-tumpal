<x-filament-panels::page>
    <div class="space-y-6">
        @foreach ($groups as $group)
            <x-filament::section :heading="$group['label']">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($group['cards'] as $card)
                        <a
                            href="{{ $card['url'] }}"
                            class="group flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-white/5 dark:hover:bg-white/10"
                        >
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-500 transition group-hover:text-primary-600 dark:bg-white/10 dark:text-gray-300 dark:group-hover:text-primary-400">
                                <x-filament::icon :icon="$card['icon']" class="h-5 w-5" />
                            </span>

                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-950 dark:text-white">{{ $card['label'] }}</span>
                                <span class="mt-0.5 block text-xs leading-5 text-gray-500 dark:text-gray-400">{{ $card['description'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
