@php
    $movementToneClasses = [
        'success' => 'text-success-700 dark:text-success-300',
        'danger' => 'text-danger-700 dark:text-danger-300',
        'gray' => 'text-gray-600 dark:text-gray-300',
    ];
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        @include('filament.pages.partials.finance-tabs')

        <div class="mx-auto grid w-full max-w-6xl gap-6 {{ $attentionRows === [] ? '' : 'xl:grid-cols-[minmax(0,0.72fr)_minmax(0,1.28fr)]' }}">
            @if ($attentionRows !== [])
                <x-filament::section :heading="__('merchant.finance.wallet.attention_heading')" :description="__('merchant.finance.wallet.attention_description')">
                    <div class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($attentionRows as $row)
                            <div class="grid gap-2 py-4 first:pt-0 last:pb-0 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
                                <div>
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $row['label'] }}</p>
                                    <p class="mt-1 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $row['description'] }}</p>
                                </div>
                                <p class="text-sm font-semibold text-gray-950 dark:text-white sm:text-right">{{ $row['value'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>
            @endif

            <x-filament::section :heading="__('merchant.finance.wallet.recent_activity_heading')" :description="__('merchant.finance.wallet.recent_activity_description')">
                @if ($recentActivityRows === [])
                    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50/80 p-8 text-center dark:border-white/10 dark:bg-white/5">
                        <p class="text-base font-semibold text-gray-950 dark:text-white">{{ __('merchant.finance.wallet.empty_activity_heading') }}</p>
                        <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ __('merchant.finance.wallet.empty_activity_description') }}</p>
                    </div>
                @else
                    <div class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($recentActivityRows as $row)
                            <article class="grid gap-3 py-4 first:pt-0 last:pb-0 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-semibold text-gray-950 dark:text-white">{{ $row['activity'] }}</p>
                                        <x-filament::badge :color="$row['statusColor']">
                                            {{ $row['status'] }}
                                        </x-filament::badge>
                                    </div>
                                    <p class="mt-1 break-all text-sm text-gray-600 dark:text-gray-300">{{ $row['reference'] }}</p>
                                    <p class="mt-2 text-sm leading-6 text-gray-500 dark:text-gray-400">{{ $row['note'] }}</p>
                                </div>
                                <div class="text-left sm:text-right">
                                    <p class="text-sm font-semibold {{ $movementToneClasses[$row['movementColor']] ?? $movementToneClasses['gray'] }}">{{ $row['movement'] }}</p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $row['when'] }}</p>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif

                <div class="mt-6 flex flex-wrap gap-3">
                    <x-filament::button tag="a" href="{{ url('/admin/finance/ledger') }}" color="gray" outlined size="sm">
                        {{ __('merchant.finance.wallet.view_ledger') }}
                    </x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/admin/finance/payouts') }}" color="gray" outlined size="sm">
                        {{ __('merchant.finance.wallet.review_payouts') }}
                    </x-filament::button>
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
