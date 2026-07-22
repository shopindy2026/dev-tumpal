@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \App\Models\ProductVariant> $currentStockRows */
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \App\Models\StockMovement> $movementRows */
    /** @var array<int, string> $actors */
    /** @var \App\Models\Product|null $selectedProduct */

    $eventLabel = static fn (string $event): string => match ($event) {
        'manual_add' => __('Manual add'),
        'manual_remove' => __('Manual remove'),
        'reservation_created' => __('Reservation created'),
        'reservation_released' => __('Reservation released'),
        'reservation_reactivated' => __('Reservation reactivated'),
        'stock_consumed_paid' => __('Stock consumed on paid'),
        'restocked_return' => __('Restocked return'),
        default => ucfirst(str_replace('_', ' ', $event)),
    };

    $variantLabel = static function (\App\Models\ProductVariant $variant): string {
        return $variant->label();
    };

    $movementVariantLabel = static function (\App\Models\StockMovement $movement): string {
        if ($movement->variant === null) {
            return __('No variant');
        }

        return $movement->variant->label();
    };

    $stockActiveFilterLabels = [];
    $historyActiveFilterLabels = [];

    if ($selectedProduct) {
        $stockActiveFilterLabels['product'] = __('Product: :product', ['product' => $selectedProduct->title]);
        $historyActiveFilterLabels['product'] = __('Product: :product', ['product' => $selectedProduct->title]);
    }

    if ($filters['event'] !== '') {
        $historyActiveFilterLabels['event'] = __('Event: :event', ['event' => $eventLabel($filters['event'])]);
    }

    if ($filters['actor'] !== '' && isset($actors[(int) $filters['actor']])) {
        $historyActiveFilterLabels['actor'] = __('Actor: :actor', ['actor' => $actors[(int) $filters['actor']]]);
    }
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        @if ($errors->any())
            <div class="rounded-2xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm font-medium text-danger-800 dark:border-danger-500/20 dark:bg-danger-500/10 dark:text-danger-100">
                {{ $errors->first() }}
            </div>
        @endif

        <x-filament::section :heading="__('Inventory workspace')" :description="__('Switch between current stock and movement history without leaving this page.')">
            <div x-data="{ inventoryTab: 'stock' }" class="space-y-6">
                <x-filament::tabs :label="__('Inventory views')">
                    <x-filament::tabs.item
                        alpine-active="inventoryTab === 'stock'"
                        x-on:click="inventoryTab = 'stock'"
                    >
                        {{ __('Current stock') }}
                    </x-filament::tabs.item>

                    <x-filament::tabs.item
                        alpine-active="inventoryTab === 'history'"
                        x-on:click="inventoryTab = 'history'"
                    >
                        {{ __('Inventory history') }}
                    </x-filament::tabs.item>
                </x-filament::tabs>

                <div x-show="inventoryTab === 'stock'" x-cloak class="space-y-4">
                    <div class="text-sm text-gray-600 dark:text-gray-300">
                        {{ __('Tracked product and variant quantities for the current store.') }}
                    </div>

                    <form method="GET" action="{{ url('/admin/inventory') }}" class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-end">
                        @if ($filters['product'] !== '')
                            <input type="hidden" name="product" value="{{ $filters['product'] }}">
                        @endif

                        <div class="space-y-2">
                            <label for="inventory_stock_search" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Search') }}</label>
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    id="inventory_stock_search"
                                    type="search"
                                    name="search"
                                    value="{{ $filters['search'] }}"
                                    :placeholder="__('Product, code, or SKU')"
                                />
                            </x-filament::input.wrapper>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <x-filament::button type="submit" size="sm">{{ __('Apply filters') }}</x-filament::button>
                            <x-filament::button tag="a" href="{{ $filters['product'] !== '' ? url('/admin/inventory?product='.$filters['product']) : url('/admin/inventory') }}" color="gray" outlined size="sm">{{ __('Reset') }}</x-filament::button>
                        </div>
                    </form>

                    @if ($stockActiveFilterLabels !== [])
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('Active filters') }}</span>

                            @foreach ($stockActiveFilterLabels as $filterKey => $filterLabel)
                                <x-filament::link
                                    tag="a"
                                    href="{{ request()->fullUrlWithoutQuery([$filterKey]) }}"
                                    size="sm"
                                    color="gray"
                                    icon="heroicon-m-x-mark"
                                    icon-position="after"
                                >
                                    {{ $filterLabel }}
                                </x-filament::link>
                            @endforeach

                            <x-filament::link tag="a" href="{{ request()->fullUrlWithoutQuery(array_keys($stockActiveFilterLabels)) }}" size="sm" color="primary">
                                {{ __('Clear') }}
                            </x-filament::link>
                        </div>
                    @endif

                    @if ($currentStockRows->total() === 0)
                        <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-10 text-center text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800/40 dark:text-gray-300">
                            {{ __('No inventory rows match the current filters yet.') }}
                        </div>
                    @else
                        <div class="overflow-x-auto rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/5">
                            <table class="min-w-[980px] w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                                <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-[0.16em] text-gray-500 dark:bg-white/5 dark:text-gray-400">
                                    <tr>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Product') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Variant') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">SKU</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Tracking') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Stock') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Reserved') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Available') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Adjust stock') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                                    @foreach ($currentStockRows as $variant)
                                        @php
                                            $product = $variant->product;
                                            $availableQuantity = max(0, (int) $variant->stock_on_hand - (int) $variant->reserved_quantity);
                                        @endphp
                                        <tr>
                                            <td class="px-4 py-3 align-top">
                                                <div class="space-y-1">
                                                    <div class="font-semibold text-gray-950 dark:text-white">{{ $product?->title ?? __('Unknown product') }}</div>
                                                    @if (filled($product?->kode_barang))
                                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $product->kode_barang }}</div>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">{{ $variantLabel($variant) }}</td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">{{ $variant->sku ?: __('No SKU') }}</td>
                                            <td class="px-4 py-3 align-top">
                                                <x-filament::badge :color="$product?->track_inventory ? 'success' : 'gray'" size="sm">
                                                    {{ $product?->track_inventory ? __('Tracked') : __('Not tracked') }}
                                                </x-filament::badge>
                                            </td>
                                            <td class="px-4 py-3 align-top font-medium text-gray-950 dark:text-white">{{ (int) $variant->stock_on_hand }}</td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">{{ (int) $variant->reserved_quantity }}</td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">{{ $availableQuantity }}</td>
                                            <td class="px-4 py-3 align-top">
                                                <form method="POST" action="{{ route('admin.inventory.adjust') }}" class="space-y-2">
                                                    @csrf
                                                    <input type="hidden" name="variant_id" value="{{ $variant->id }}">
                                                    @if ($filters['product'] !== '')
                                                        <input type="hidden" name="product" value="{{ $filters['product'] }}">
                                                    @endif
                                                    <div class="flex items-center gap-2">
                                                        <div class="w-20">
                                                            <x-filament::input.wrapper>
                                                                <x-filament::input type="number" min="1" name="quantity" value="1" />
                                                            </x-filament::input.wrapper>
                                                        </div>
                                                        <div class="w-44">
                                                            <x-filament::input.wrapper>
                                                                <x-filament::input type="text" name="notes" :placeholder="__('Reason or note')" />
                                                            </x-filament::input.wrapper>
                                                        </div>
                                                    </div>
                                                    <div class="flex items-center gap-2">
                                                        <x-filament::button type="submit" size="xs" name="direction" value="add">{{ __('Add stock') }}</x-filament::button>
                                                        <x-filament::button type="submit" size="xs" color="gray" outlined name="direction" value="remove">{{ __('Remove stock') }}</x-filament::button>
                                                    </div>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div>
                            {{ $currentStockRows->links() }}
                        </div>
                    @endif
                </div>

                <div x-show="inventoryTab === 'history'" x-cloak class="space-y-4">
                    <div class="text-sm text-gray-600 dark:text-gray-300">
                        {{ __('Recent stock and reservation changes recorded for this store.') }}
                    </div>

                    <form method="GET" action="{{ url('/admin/inventory') }}" class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_14rem_14rem_auto] xl:items-end">
                        @if ($filters['product'] !== '')
                            <input type="hidden" name="product" value="{{ $filters['product'] }}">
                        @endif

                        <div class="space-y-2">
                            <label for="inventory_history_search" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Search') }}</label>
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    id="inventory_history_search"
                                    type="search"
                                    name="search"
                                    value="{{ $filters['search'] }}"
                                    :placeholder="__('Product, code, SKU, note, or actor')"
                                />
                            </x-filament::input.wrapper>
                        </div>

                        <div class="space-y-2">
                            <label for="inventory_event" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('History event') }}</label>
                            <x-filament::input.wrapper>
                                <x-filament::input.select id="inventory_event" name="event">
                                    <option value="">{{ __('All events') }}</option>
                                    <option value="manual_add" @selected($filters['event'] === 'manual_add')>{{ __('Manual add') }}</option>
                                    <option value="manual_remove" @selected($filters['event'] === 'manual_remove')>{{ __('Manual remove') }}</option>
                                    <option value="reservation_created" @selected($filters['event'] === 'reservation_created')>{{ __('Reservation created') }}</option>
                                    <option value="reservation_released" @selected($filters['event'] === 'reservation_released')>{{ __('Reservation released') }}</option>
                                    <option value="reservation_reactivated" @selected($filters['event'] === 'reservation_reactivated')>{{ __('Reservation reactivated') }}</option>
                                    <option value="stock_consumed_paid" @selected($filters['event'] === 'stock_consumed_paid')>{{ __('Stock consumed on paid') }}</option>
                                    <option value="restocked_return" @selected($filters['event'] === 'restocked_return')>{{ __('Restocked return') }}</option>
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </div>

                        <div class="space-y-2">
                            <label for="inventory_actor" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Actor') }}</label>
                            <x-filament::input.wrapper>
                                <x-filament::input.select id="inventory_actor" name="actor">
                                    <option value="">{{ __('All actors') }}</option>
                                    @foreach ($actors as $actorId => $actorName)
                                        <option value="{{ $actorId }}" @selected($filters['actor'] === (string) $actorId)>{{ $actorName }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <x-filament::button type="submit" size="sm">{{ __('Apply filters') }}</x-filament::button>
                            <x-filament::button tag="a" href="{{ $filters['product'] !== '' ? url('/admin/inventory?product='.$filters['product']) : url('/admin/inventory') }}" color="gray" outlined size="sm">{{ __('Reset') }}</x-filament::button>
                        </div>
                    </form>

                    @if ($historyActiveFilterLabels !== [])
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('Active filters') }}</span>

                            @foreach ($historyActiveFilterLabels as $filterKey => $filterLabel)
                                <x-filament::link
                                    tag="a"
                                    href="{{ request()->fullUrlWithoutQuery([$filterKey]) }}"
                                    size="sm"
                                    color="gray"
                                    icon="heroicon-m-x-mark"
                                    icon-position="after"
                                >
                                    {{ $filterLabel }}
                                </x-filament::link>
                            @endforeach

                            <x-filament::link tag="a" href="{{ request()->fullUrlWithoutQuery(array_keys($historyActiveFilterLabels)) }}" size="sm" color="primary">
                                {{ __('Clear') }}
                            </x-filament::link>
                        </div>
                    @endif

                    @if ($movementRows->total() === 0)
                        <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-10 text-center text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800/40 dark:text-gray-300">
                            {{ __('No inventory history matches the current filters yet.') }}
                        </div>
                    @else
                        <div class="overflow-x-auto rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/5">
                            <table class="min-w-[1120px] w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                                <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-[0.16em] text-gray-500 dark:bg-white/5 dark:text-gray-400">
                                    <tr>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('When') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Product') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Variant') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Event') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Actor') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Delta') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Stock after') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Reserved after') }}</th>
                                        <th class="px-4 py-3 whitespace-nowrap">{{ __('Notes') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                                    @foreach ($movementRows as $movement)
                                        <tr>
                                            <td class="px-4 py-3 align-top whitespace-nowrap text-gray-700 dark:text-gray-200">{{ $movement->created_at?->format('Y-m-d H:i') }}</td>
                                            <td class="px-4 py-3 align-top">
                                                <div class="space-y-1">
                                                    <div class="font-semibold text-gray-950 dark:text-white">{{ $movement->product?->title ?? __('Unknown product') }}</div>
                                                    @if (filled($movement->product?->kode_barang))
                                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $movement->product->kode_barang }}</div>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">
                                                <div>{{ $movementVariantLabel($movement) }}</div>
                                                @if (filled($movement->variant?->sku))
                                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $movement->variant->sku }}</div>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 align-top">
                                                <x-filament::badge color="gray" size="sm">
                                                    {{ $eventLabel($movement->event_type) }}
                                                </x-filament::badge>
                                            </td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">{{ $movement->actor?->name ?? __('System') }}</td>
                                            <td class="px-4 py-3 align-top font-medium {{ $movement->quantity_delta > 0 ? 'text-success-700 dark:text-success-400' : ($movement->quantity_delta < 0 ? 'text-danger-700 dark:text-danger-400' : 'text-gray-700 dark:text-gray-200') }}">
                                                {{ $movement->quantity_delta > 0 ? '+' : '' }}{{ $movement->quantity_delta }}
                                            </td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">{{ $movement->stock_after }}</td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">{{ $movement->reserved_after }}</td>
                                            <td class="px-4 py-3 align-top text-gray-700 dark:text-gray-200">{{ $movement->notes ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div>
                            {{ $movementRows->links() }}
                        </div>
                    @endif
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
