@php
    use Filament\Widgets\View\Components\ChartWidgetComponent;
    use Illuminate\View\ComponentAttributeBag;

    $type = $this->getType();
    $rows = $this->getGeographyRows();
    $stats = $this->getSummaryStats();
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <x-filament::section :heading="$this->getHeading()" :description="$this->getDescription()">
        <x-slot name="afterHeader">
            <div class="w-36">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="geographyLevel" aria-label="{{ __('merchant.analytics.geography.level_label') }}">
                        <option value="province">{{ __('merchant.analytics.geography.levels.province') }}</option>
                        <option value="city">{{ __('merchant.analytics.geography.levels.city') }}</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
        </x-slot>

        <div class="grid gap-px overflow-hidden rounded-xl border border-gray-200 bg-gray-200 sm:grid-cols-2 xl:grid-cols-4 dark:border-white/10 dark:bg-white/10">
            @foreach ($stats as $stat)
                <div class="bg-white px-4 py-3 dark:bg-gray-900">
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $stat['label'] }}</p>
                    <p class="mt-1 truncate text-xl font-semibold text-gray-950 dark:text-white" title="{{ $stat['value'] }}">{{ $stat['value'] }}</p>
                </div>
            @endforeach
        </div>

        @if ($rows->isEmpty())
            <div class="mt-5 rounded-xl border border-dashed border-gray-300 px-6 py-10 text-center dark:border-white/15">
                <p class="text-sm font-medium text-gray-950 dark:text-white">{{ __('merchant.analytics.geography.empty_heading') }}</p>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('merchant.analytics.geography.empty_description') }}</p>
            </div>
        @else
            <div
                class="mt-5"
                x-load
                x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                wire:ignore
                data-chart-type="{{ $type }}"
                x-data="chart({ cachedData: @js($this->getCachedData()), maxHeight: @js($maxHeight = $this->getMaxHeight()), options: @js($this->getOptions()), type: @js($type) })"
                {{ (new ComponentAttributeBag)->color(ChartWidgetComponent::class, $this->getColor())->class(['fi-wi-chart-canvas-ctn', 'fi-wi-chart-canvas-ctn-no-aspect-ratio' => filled($maxHeight)]) }}
            >
                <canvas x-ref="canvas" style="max-height: {{ $maxHeight }}"></canvas>
                <span x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                <span x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                <span x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                <span x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
            </div>

            <div class="mt-6 overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
                <table class="w-full min-w-[880px] divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            @foreach (['rank', 'location', 'total_customers', 'successful_payments', 'net_sales', 'customer_percentage'] as $column)
                                <th scope="col" @class([
                                    'px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400',
                                    'text-left' => in_array($column, ['rank', 'location'], true),
                                    'text-right' => ! in_array($column, ['rank', 'location'], true),
                                ])>{{ __('merchant.analytics.geography.columns.'.$column) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white dark:divide-white/10 dark:bg-gray-900">
                        @foreach ($rows->take(25) as $row)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 font-medium text-gray-700 dark:text-gray-300">{{ $row['rank'] }}</td>
                                <td class="px-4 py-3 font-semibold text-gray-950 dark:text-white">{{ $row['location'] }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700 dark:text-gray-300">{{ number_format($row['total_customers'], 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700 dark:text-gray-300">{{ number_format($row['successful_payments'], 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-gray-950 dark:text-white">Rp{{ number_format($row['net_sales'], 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700 dark:text-gray-300">{{ number_format($row['customer_percentage'], 1, ',', '.') }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
