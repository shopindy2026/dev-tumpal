<x-filament-widgets::widget>
    <x-filament::section heading="Retention summary" description="Reporting window: {{ $rangeLabel }}">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Metric</p>
                <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $summary['label'] }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Eligible</p>
                <p class="mt-2 text-2xl font-semibold text-gray-950 dark:text-white">{{ number_format($summary['eligible']) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Retained</p>
                <p class="mt-2 text-2xl font-semibold text-gray-950 dark:text-white">{{ number_format($summary['retained']) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Retention rate</p>
                <p class="mt-2 text-2xl font-semibold text-gray-950 dark:text-white">{{ number_format($summary['rate'], 1) }}%</p>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ number_format($summary['churned']) }} not retained</p>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
