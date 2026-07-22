<div class="flex justify-center">
    <x-filament::tabs :label="$label" class="merchant-admin-page-tabs w-fit max-w-max">
        @foreach ($tabs as $tab)
            <x-filament::tabs.item
                tag="a"
                :href="$tab['url']"
                :active="$tab['active']"
            >
                {{ $tab['label'] }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
</div>
