@php
    use App\Services\Merchant\Analytics\MerchantAnalyticsPeriod;
    use Filament\Widgets\View\Components\ChartWidgetComponent;
    use Illuminate\View\ComponentAttributeBag;

    $color = $this->getColor();
    $heading = $this->getHeading();
    $description = $this->getDescription();
    $type = $this->getType();
@endphp

<x-filament-widgets::widget class="fi-wi-chart merchant-dashboard-sales-chart">
    <x-filament::section :description="$description" :heading="$heading">
        <x-slot name="afterHeader">
            <div class="merchant-dashboard-sales-filter">
                <x-filament::input.wrapper inline-prefix wire:target="filter">
                    <x-filament::input.select
                        inline-prefix
                        wire:model.live="filter"
                        :aria-label="__('merchant.dashboard.sales.period')"
                    >
                        @foreach ($this->periodOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>

                @if ($this->filter === MerchantAnalyticsPeriod::PRESET_CUSTOM)
                    <x-filament::input.wrapper wire:target="customStartDate">
                        <x-filament::input
                            type="date"
                            wire:model.live.debounce.400ms="customStartDate"
                            max="{{ $this->maximumCustomDate() }}"
                            :aria-label="__('merchant.analytics.filters.start_date')"
                        />
                    </x-filament::input.wrapper>

                    <span class="text-sm text-gray-400" aria-hidden="true">–</span>

                    <x-filament::input.wrapper wire:target="customEndDate">
                        <x-filament::input
                            type="date"
                            wire:model.live.debounce.400ms="customEndDate"
                            min="{{ $this->customStartDate }}"
                            max="{{ $this->maximumCustomDate() }}"
                            :aria-label="__('merchant.analytics.filters.end_date')"
                        />
                    </x-filament::input.wrapper>
                @endif
            </div>
        </x-slot>

        <div>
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
                        ->color(ChartWidgetComponent::class, $color)
                        ->class([
                            'fi-wi-chart-canvas-ctn',
                            'fi-wi-chart-canvas-ctn-no-aspect-ratio' => filled($maxHeight),
                        ])
                }}
            >
                <canvas x-ref="canvas" @style(['max-height: '.$maxHeight => filled($maxHeight)])></canvas>

                <span x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                <span x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                <span x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                <span x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
