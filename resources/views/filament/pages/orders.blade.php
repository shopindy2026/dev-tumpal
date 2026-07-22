<x-filament-panels::page>
    <div class="orders-list-page space-y-6">
        <div class="flex justify-center">
            <x-filament::tabs :label="__('Payment status')" class="orders-payment-tabs w-fit max-w-max">
                @foreach ($this->paymentTabs() as $tab)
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

        <div class="mx-auto w-full max-w-6xl">
            {{ $this->table }}
        </div>
    </div>
</x-filament-panels::page>
