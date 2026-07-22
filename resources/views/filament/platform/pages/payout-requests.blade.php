@php($money = fn ($value) => 'IDR '.number_format((int) $value))

<x-filament-panels::page>
    <x-filament::section>
        @if ($payouts->count() > 0)
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            @foreach (['Store', 'Payout number', 'Amount', 'Status', 'Payout ID', 'Requested at', 'Action'] as $heading)
                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($payouts as $payout)
                            <tr>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $payout->store?->name ?? 'Unknown store' }}</td>
                                <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $payout->payout_number }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $money($payout->amount) }}</td>
                                <td class="px-4 py-3"><x-filament::badge :color="$payout->statusColor()">{{ $payout->statusLabel() }}</x-filament::badge></td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $payout->payoutId() ?: 'Pending provider id' }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $payout->requested_at?->format('Y-m-d H:i') }}</td>
                                <td class="px-4 py-3"><x-filament::button tag="a" href="{{ url('/platform/payout-requests/'.$payout->id) }}" color="gray" outlined size="sm">Review</x-filament::button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div>{{ $payouts->links() }}</div>
        @else
            <div class="rounded-xl border border-dashed border-gray-300 bg-white/60 p-8 text-center dark:border-white/10 dark:bg-white/5">
                <p class="text-base font-semibold text-gray-950 dark:text-white">No payout requests yet</p>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Merchant payout requests will appear here for review, provider execution, and final status supportability.</p>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
