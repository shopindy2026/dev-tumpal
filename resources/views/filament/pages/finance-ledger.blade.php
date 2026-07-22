<x-filament-panels::page>
    <div class="space-y-6">
        @include('filament.pages.partials.finance-tabs')

        {{ $this->table }}
    </div>
</x-filament-panels::page>
