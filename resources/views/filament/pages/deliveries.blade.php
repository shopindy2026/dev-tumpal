<x-filament-panels::page>
    @php($latestPickup = $this->latestPickupBatch())
    <div class="deliveries-list-page space-y-6">
        <div class="overflow-x-auto pb-1">
            <x-filament::tabs :label="__('Delivery view')" class="deliveries-quick-view-tabs mx-auto w-max">
                @foreach ($this->quickViewTabs() as $tab)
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

        @if ($latestPickup)
            <div class="mx-auto w-full max-w-6xl">
                <x-filament::section heading="Latest pickup batch #{{ $latestPickup->id }}" description="Refresh this page to see background booking, pickup, AWB, and label progress.">
                    <x-slot name="afterHeader">
                        <x-filament::badge :color="in_array($latestPickup->status, ['completed'], true) ? 'success' : (in_array($latestPickup->status, ['failed', 'partially_failed'], true) ? 'danger' : 'warning')">
                            {{ str($latestPickup->status)->replace('_', ' ')->title() }}
                        </x-filament::badge>
                    </x-slot>
                    <div class="grid gap-3">
                        @foreach ($latestPickup->items as $item)
                            <a href="{{ url('/admin/deliveries/'.$item->shipment->order_id) }}" class="grid gap-2 rounded-lg border border-gray-200 p-4 hover:bg-gray-50 dark:border-white/10 dark:hover:bg-white/5 md:grid-cols-[minmax(0,1fr)_10rem_12rem] md:items-center">
                                <div>
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $item->shipment->order?->order_number }}</p>
                                    @if ($item->failure_reason)<p class="mt-1 text-sm text-danger-600 dark:text-danger-300">This order needs attention. Open it for safe recovery guidance.</p>@endif
                                </div>
                                <x-filament::badge :color="in_array($item->status, ['scheduled'], true) ? 'success' : (in_array($item->status, ['booking_failed', 'pickup_failed', 'pickup_unknown'], true) ? 'danger' : 'warning')">
                                    {{ str($item->status)->replace('_', ' ')->title() }}
                                </x-filament::badge>
                                <p class="text-sm text-gray-600 dark:text-gray-300">AWB: {{ $item->awb_number ?: 'Pending' }}</p>
                            </a>
                        @endforeach
                    </div>
                </x-filament::section>
            </div>
        @endif

        <div class="mx-auto w-full max-w-6xl">
            {{ $this->table }}
        </div>
    </div>
</x-filament-panels::page>
