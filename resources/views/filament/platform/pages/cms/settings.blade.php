<x-filament-panels::page>
    <form wire:submit="saveSettings" class="space-y-6">
        {{ $this->form }}

        <x-filament::section heading="Save actions">
            <x-filament::button type="submit">Save settings</x-filament::button>
        </x-filament::section>
    </form>
</x-filament-panels::page>
