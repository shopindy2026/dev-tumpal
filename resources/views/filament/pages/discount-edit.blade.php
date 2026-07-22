<x-filament-panels::page>
    <form wire:submit="saveDefault">
        {{ $this->form }}
    </form>

    <x-filament-actions::modals />
</x-filament-panels::page>
