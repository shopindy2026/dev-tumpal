<x-filament-panels::page>
    <div class="space-y-6">
        @php
            $statusTab = request()->query('status');
            $tabs = [
                [
                    'label' => __('All products'),
                    'url' => url('/admin/products'),
                    'active' => ! in_array($statusTab, ['draft', 'archived'], true),
                ],
                [
                    'label' => __('Drafts'),
                    'url' => url('/admin/products?status=draft'),
                    'active' => $statusTab === 'draft',
                ],
                [
                    'label' => __('Archived'),
                    'url' => url('/admin/products?status=archived'),
                    'active' => $statusTab === 'archived',
                ],
            ];
        @endphp

        @include('filament.pages.partials.page-tabs', [
            'label' => __('Product views'),
            'tabs' => $tabs,
        ])

        {{ $this->table }}
    </div>
</x-filament-panels::page>
