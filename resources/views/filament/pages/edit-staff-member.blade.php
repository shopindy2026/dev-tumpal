<x-filament-panels::page>
    {{ $this->getSchema('memberIdentityContent') }}

    <form wire:submit="save" class="mt-6">
        {{ $this->form }}
    </form>

    <x-filament-actions::modals />
</x-filament-panels::page>
