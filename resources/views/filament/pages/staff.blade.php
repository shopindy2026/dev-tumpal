<x-filament-panels::page>
    {{ $this->table }}

    <div id="staff-invite-form" class="mt-6">
        <form wire:submit="inviteMember">
            {{ $this->form }}
        </form>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
