<x-filament-widgets::widget>
    <x-filament::section
        :heading="__('merchant.analytics.definitions.heading')"
        :description="__('merchant.analytics.definitions.description', ['period' => $period, 'timezone' => $timezone])"
        collapsible
        collapsed
    >
        <dl class="grid gap-4 text-sm md:grid-cols-2 xl:grid-cols-3">
            @foreach ($definitions as $definition)
                <div>
                    <dt class="font-medium text-gray-950 dark:text-white">{{ $definition['term'] }}</dt>
                    <dd class="mt-1 text-gray-600 dark:text-gray-400">{{ $definition['description'] }}</dd>
                </div>
            @endforeach
        </dl>
    </x-filament::section>
</x-filament-widgets::widget>
