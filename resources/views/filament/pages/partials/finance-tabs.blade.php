@php
    $tabs = [
        [
            'label' => __('merchant.finance.tabs.wallet'),
            'url' => url('/admin/finance/wallet'),
            'active' => request()->is('admin/finance/wallet'),
        ],
        [
            'label' => __('merchant.finance.tabs.reports'),
            'url' => url('/admin/finance/ledger'),
            'active' => request()->is('admin/finance/ledger'),
        ],
        [
            'label' => __('merchant.finance.tabs.payouts'),
            'url' => url('/admin/finance/payouts'),
            'active' => request()->is('admin/finance/payouts*'),
        ],
    ];
@endphp

@include('filament.pages.partials.page-tabs', [
    'label' => __('merchant.finance.tabs.label'),
    'tabs' => $tabs,
])
