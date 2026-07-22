<x-filament-widgets::widget>
    <x-filament::section :heading="$heading" :description="$description">
        <div @class([
            'grid gap-px overflow-hidden rounded-xl border border-gray-200 bg-gray-200 dark:border-white/10 dark:bg-white/10',
            'md:grid-cols-3' => $scope === \App\Filament\Widgets\AnalyticsStoreMetrics::SCOPE_SALES_VALUE,
            'sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6' => $scope === \App\Filament\Widgets\AnalyticsStoreMetrics::SCOPE_SUMMARY,
        ])>
            @foreach ($metrics as $metric)
                <div class="bg-white px-4 py-4 dark:bg-gray-900">
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $metric['label'] }}</p>
                    <p class="mt-1 text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $metric['value'] }}</p>

                    @if ($metric['comparison'] !== null)
                        <p @class([
                            'mt-1 text-xs font-medium',
                            'text-success-600 dark:text-success-400' => $metric['color'] === 'success',
                            'text-danger-600 dark:text-danger-400' => $metric['color'] === 'danger',
                            'text-gray-500 dark:text-gray-400' => $metric['color'] === 'gray',
                        ])>
                            {{ $metric['comparison'] }}
                        </p>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
