<div class="space-y-4">
    <h3 class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Variant photos') }}</h3>

    @foreach ($groups as $group)
        @php($actionName = "editVariantGroup_{$group['group']}")

        <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-white/5">
            <div class="flex items-center justify-between gap-3">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $group['label'] }}</h3>
                <x-filament::badge color="gray">{{ count($group['items']) }} opsi</x-filament::badge>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach ($group['items'] as $item)
                    <div class="flex items-center gap-3 rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-white/10 dark:bg-white/5">
                        <img
                            src="{{ $item['image_url'] }}"
                            alt="{{ $item['label'] }}"
                            class="shrink-0 rounded-lg border border-gray-200 object-cover dark:border-white/10"
                            style="height: 3rem; width: 3rem; max-height: 3rem; max-width: 3rem; object-fit: cover;"
                        >

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $item['label'] }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Foto opsi · {{ $item['image_count'] }} foto</p>
                        </div>

                        <x-filament::button
                            type="button"
                            color="gray"
                            outlined
                            size="xs"
                            wire:click="mountAction('{{ $actionName }}', {}, { schemaComponent: 'form' })"
                        >
                            {{ __('Ganti foto') }}
                        </x-filament::button>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
