<x-filament-widgets::widget>
    <x-filament::section heading="{{ $note['title'] }}" description="Reporting window: {{ $rangeLabel }}">
        <div class="space-y-3 text-sm text-gray-700 dark:text-gray-300">
            @foreach ($note['lines'] as $line)
                <p>{{ $line }}</p>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
