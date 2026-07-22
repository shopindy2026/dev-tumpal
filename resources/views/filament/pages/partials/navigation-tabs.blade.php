@php
    $tabs = [
        [
            'label' => __('Main menu'),
            'url' => url('/admin/navigation/main'),
            'active' => request()->is('admin/navigation/main') || request()->is('admin/navigation'),
        ],
        [
            'label' => __('Footer'),
            'url' => url('/admin/navigation/footer'),
            'active' => request()->is('admin/navigation/footer'),
        ],
    ];
@endphp

@include('filament.pages.partials.page-tabs', [
    'label' => __('Navigation views'),
    'tabs' => $tabs,
])
