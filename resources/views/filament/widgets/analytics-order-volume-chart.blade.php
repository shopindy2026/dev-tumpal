@php
    use Filament\Widgets\View\Components\ChartWidgetComponent;
    use Illuminate\View\ComponentAttributeBag;

    $type = $this->getType();
    $stats = $this->getOrderStats();
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <x-filament::section :heading="$this->getHeading()" :description="$this->getDescription()">
        <div class="mb-5 grid gap-px overflow-hidden rounded-xl border border-gray-200 bg-gray-200 sm:grid-cols-2 dark:border-white/10 dark:bg-white/10">
            @foreach ($stats as $stat)
                <div class="bg-white px-4 py-3 dark:bg-gray-900">
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $stat['label'] }}</p>
                    <p class="mt-1 text-xl font-semibold text-gray-950 dark:text-white">{{ $stat['value'] }}</p>

                    @if ($stat['comparison'] !== null)
                        <p @class([
                            'mt-1 text-xs font-medium',
                            'text-success-600 dark:text-success-400' => $stat['color'] === 'success',
                            'text-danger-600 dark:text-danger-400' => $stat['color'] === 'danger',
                            'text-gray-500 dark:text-gray-400' => $stat['color'] === 'gray',
                        ])>{{ $stat['comparison'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>

        <div
            x-load
            x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
            wire:ignore
            data-chart-type="{{ $type }}"
            x-data="chart({
                cachedData: @js($this->getCachedData()),
                maxHeight: @js($maxHeight = $this->getMaxHeight()),
                options: @js($this->getOptions()),
                type: @js($type),
            })"
            {{
                (new ComponentAttributeBag)
                    ->color(ChartWidgetComponent::class, $this->getColor())
                    ->class([
                        'fi-wi-chart-canvas-ctn',
                        'fi-wi-chart-canvas-ctn-no-aspect-ratio' => filled($maxHeight),
                    ])
            }}
        >
            <canvas x-ref="canvas" style="max-height: {{ $maxHeight }}"></canvas>
            <span x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
            <span x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
            <span x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
            <span x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
