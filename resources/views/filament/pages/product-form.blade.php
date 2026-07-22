@php
    /** @var \App\Models\Store $store */
    /** @var \App\Models\Product|null $product */
    $isEdit = $product !== null;
    $formAction = $isEdit ? route('admin.products.update', $product) : route('admin.products.store');
    $formMethod = $isEdit ? 'PUT' : 'POST';

    $initialStatus = old('status', $product?->status ?? 'draft');
    $savedStatus = $product?->status;
    $savedStatusLabel = $savedStatus !== null ? ucfirst($savedStatus) : 'Not saved yet';
    $savedStatusColor = match ($savedStatus) {
        'active' => 'success',
        'archived' => 'warning',
        default => 'gray',
    };
    $initialType = old('product_type', $product?->product_type ?? 'general');

    $hasVariantsValue = old('has_variants');
    if ($hasVariantsValue === null) {
        $hasVariantsValue = $product?->has_variants ? '1' : '0';
    }
    $hasVariantsInitially = (string) $hasVariantsValue === '1';

    $initialSimpleStock = old(
        'simple_stock',
        $product?->defaultVariant?->stock_on_hand ?? 0,
    );
    $initialSimpleSku = old(
        'simple_sku',
        $product?->defaultVariant?->sku ?? '',
    );

    $initialOption1Name = old('option1_name', $product?->option1_name ?? '');
    $initialOption2Name = old('option2_name', $product?->option2_name ?? '');
    $initialOption1Values = old('option1_values', '');
    $initialOption2Values = old('option2_values', '');

    $productImageRows = old('product_images');
    if (!is_array($productImageRows)) {
        $productImageRows = $product?->images
            ->sortBy('position')
            ->values()
            ->map(static fn ($image) => [
                'existing_url' => $image->stored_url,
                'preview_url' => $image->url,
                'alt_text' => $image->alt_text,
                'position' => $image->position,
            ])
            ->all() ?? [];
    }
    if ($productImageRows === []) {
        $productImageRows = [
            ['existing_url' => '', 'preview_url' => '', 'alt_text' => '', 'position' => 0],
        ];
    }

    $variantRows = old('variant_rows');
    if (!is_array($variantRows)) {
        $variantRows = $product?->variants
            ->sortBy('id')
            ->values()
            ->map(static fn ($variant) => [
                'id' => $variant->id,
                'option1_value' => $variant->option1_value,
                'option2_value' => $variant->option2_value,
                'sku' => $variant->sku,
                'price_amount' => $variant->price_amount,
                'stock_on_hand' => $variant->stock_on_hand,
            ])
            ->all() ?? [];
    }
    if ($variantRows === [] && !$hasVariantsInitially) {
        $variantRows = [[
            'id' => null,
            'option1_value' => null,
            'option2_value' => null,
            'sku' => $initialSimpleSku,
            'price_amount' => null,
            'stock_on_hand' => (int) $initialSimpleStock,
        ]];
    }

    $specInput = old('specs', $specValues ?? []);

    $customSpecRows = old('custom_specs');
    if (!is_array($customSpecRows)) {
        $customSpecRows = [];

        if ($product !== null) {
            $supportedSpecKeys = [
                'material',
                'fit_model',
                'length',
                'care_instructions',
                'ingredients',
                'how_to_use',
                'notes_warnings',
            ];

            foreach ($product->specs as $spec) {
                if (in_array($spec->key, $supportedSpecKeys, true)) {
                    continue;
                }

                $customSpecRows[] = [
                    'key' => $spec->key,
                    'value' => $spec->value,
                ];
            }
        }
    }
    if ($customSpecRows === []) {
        $customSpecRows = [
            ['key' => '', 'value' => ''],
            ['key' => '', 'value' => ''],
        ];
    }

    $variantMap = $product?->variants?->keyBy('id') ?? collect();
    $setAsMainProductChecked = (string) old(
        'set_as_homepage_main_product',
        $product !== null && $store->hero_product_id === $product->id ? '1' : '0'
    ) === '1';
@endphp
@once
    @push('styles')
        <style>
        /* TODO(admin-shell-alignment): migrate this page to Filament Form schema components when variant/image JS is moved to Livewire state. */
        .m3-product-page {
            display: grid;
            gap: 1.5rem;
        }

        .m3-product-back-row {
            display: flex;
            align-items: center;
            margin-top: 0.25rem;
        }

        .m3-product-shell {
            --panel: rgba(255, 255, 255, 0.98);
            --panel-muted: #f8fafc;
            --ink: #111827;
            --muted: #6b7280;
            --line: #e5e7eb;
            --line-soft: #edf2f7;
            --table-head-bg: #f9fafb;
            --table-head-ink: #6b7280;
            --btn-bg: #ffffff;
            --btn-ink: #111827;
            --btn-line: #d1d5db;
            --btn-disabled-bg: #f8fafc;
            --btn-disabled-ink: #94a3b8;
            --modal-overlay: rgba(15, 23, 42, 0.55);
            --danger: #b91c1c;
            --ok-bg: #ecfdf5;
            --ok-ink: #166534;
            --focus-ring: rgba(59, 130, 246, 0.45);
            --save-draft-bg: #6b7280;
            --save-active-bg: #2563eb;
        }

        .dark .m3-product-shell {
            --panel: rgba(24, 24, 27, 0.96);
            --panel-muted: rgba(255, 255, 255, 0.04);
            --ink: #f4f4f5;
            --muted: #a1a1aa;
            --line: rgba(255, 255, 255, 0.12);
            --line-soft: rgba(255, 255, 255, 0.08);
            --table-head-bg: rgba(255, 255, 255, 0.04);
            --table-head-ink: #d4d4d8;
            --btn-bg: rgba(255, 255, 255, 0.04);
            --btn-ink: #f4f4f5;
            --btn-line: rgba(255, 255, 255, 0.12);
            --btn-disabled-bg: rgba(255, 255, 255, 0.02);
            --btn-disabled-ink: #71717a;
            --modal-overlay: rgba(9, 9, 11, 0.8);
            --ok-bg: rgba(34, 197, 94, 0.18);
            --ok-ink: #86efac;
            --focus-ring: rgba(96, 165, 250, 0.45);
            --save-draft-bg: #52525b;
            --save-active-bg: #3b82f6;
        }

        .m3-product-shell *,
        .m3-product-shell *::before,
        .m3-product-shell *::after {
            box-sizing: border-box;
        }

        .m3-product-shell {
            color: var(--ink);
            font-size: 0.875rem;
        }

        .m3-product-shell .layout {
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(320px, 0.92fr);
            gap: 1.25rem;
            align-items: start;
        }

        .m3-product-shell .layout > * {
            min-width: 0;
        }

        .m3-product-shell .column {
            display: grid;
            gap: 1.1rem;
            min-width: 0;
        }

        .m3-product-shell .card {
            border: 1px solid var(--line);
            border-radius: 1.1rem;
            background: var(--panel);
            box-shadow: 0 10px 30px -24px rgba(15, 23, 42, 0.22);
            padding: 1.2rem;
            min-width: 0;
        }

        .m3-product-shell .card-header {
            margin-bottom: 0.95rem;
        }

        .m3-product-shell .card-heading {
            margin: 0;
            font-size: 1.02rem;
            font-weight: 650;
            letter-spacing: -0.015em;
        }

        .m3-product-shell .section + .section {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--line-soft);
        }

        .m3-product-shell .section h2 {
            margin: 0;
            font-size: 1rem;
            font-weight: 600;
            letter-spacing: -0.01em;
        }

        .m3-product-shell .section-note {
            margin: 7px 0 0;
            color: var(--muted);
            font-size: 0.875rem;
        }

        .m3-product-shell .field {
            margin-top: 0.875rem;
        }

        .m3-product-shell .field label {
            display: block;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--ink);
            font-size: 0.875rem;
        }

        .m3-product-shell .field input[type="text"],
        .m3-product-shell .field input[type="number"],
        .m3-product-shell .field textarea,
        .m3-product-shell .field select {
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 0.875rem;
            min-height: 2.75rem;
            padding: 0.625rem 0.875rem;
            color: var(--ink);
            background: var(--panel);
            font-size: 0.875rem;
            font-family: inherit;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
            transition: border-color 120ms ease, box-shadow 120ms ease, background-color 120ms ease;
        }

        .m3-product-shell .field input::placeholder,
        .m3-product-shell .field textarea::placeholder {
            color: var(--muted);
        }

        .m3-product-shell .field textarea {
            min-height: 96px;
            resize: vertical;
        }

        .m3-product-shell input:focus,
        .m3-product-shell textarea:focus,
        .m3-product-shell select:focus {
            outline: none;
            border-color: rgba(59, 130, 246, 0.45);
            box-shadow: 0 0 0 3px var(--focus-ring);
        }

        .m3-product-shell .helper {
            margin-top: 6px;
            color: var(--muted);
            font-size: 0.82rem;
        }

        .m3-product-shell .error {
            margin-top: 6px;
            color: var(--danger);
            font-size: 0.84rem;
        }

        .m3-product-shell .inline-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .m3-product-shell .switch {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            font-size: 0.875rem;
        }

        .m3-product-shell .switch input {
            width: 18px;
            height: 18px;
        }

        .m3-product-shell .table-wrap {
            overflow-x: auto;
            margin-top: 12px;
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 1rem;
            background: var(--panel);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
        }

        .m3-product-shell table {
            width: 100%;
            border-collapse: collapse;
            min-width: 760px;
        }

        .m3-product-shell th,
        .m3-product-shell td {
            text-align: left;
            border-bottom: 1px solid var(--line-soft);
            padding: 0.875rem 1rem;
            vertical-align: top;
            color: var(--ink);
        }

        .m3-product-shell th {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.14em;
            color: var(--table-head-ink);
            background: var(--table-head-bg);
        }

        .m3-product-shell .tiny-input {
            min-width: 96px;
        }

        .m3-product-shell .mini-btn,
        .m3-product-shell .outline-btn {
            border: 1px solid var(--btn-line);
            border-radius: 0.875rem;
            background: var(--btn-bg);
            color: var(--btn-ink);
            padding: 0.45rem 0.75rem;
            font-size: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
            transition: background-color 120ms ease, border-color 120ms ease, color 120ms ease;
        }

        .m3-product-shell .mini-btn[disabled] {
            cursor: not-allowed;
            color: var(--btn-disabled-ink);
            background: var(--btn-disabled-bg);
        }

        .m3-product-shell .outline-btn {
            margin-top: 8px;
        }

        .m3-product-shell .sidebar-card + .sidebar-card {
            margin-top: 1rem;
        }

        .m3-product-shell .status-actions {
            display: grid;
            gap: 10px;
            margin-top: 12px;
        }

        .m3-product-shell .status-actions > .fi-btn {
            width: 100%;
            display: grid;
            place-items: center;
            text-align: center;
        }

        .m3-product-shell .status-actions > .fi-btn .fi-btn-label {
            width: 100%;
            text-align: center;
        }

        .m3-product-shell .submit {
            width: 100%;
            border: 0;
            border-radius: 10px;
            padding: 11px 12px;
            color: #fff;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            background: var(--save-active-bg);
        }

        .m3-product-shell .submit.secondary {
            background: var(--save-draft-bg);
        }

        .m3-product-shell .status-ok {
            margin-bottom: 1rem;
            border: 1px solid rgba(34, 197, 94, 0.2);
            border-radius: 1rem;
            background: var(--ok-bg);
            color: var(--ok-ink);
            padding: 0.875rem 1rem;
            font-weight: 600;
        }

        .m3-product-shell .saved-status {
            margin-top: 12px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            color: var(--muted);
            font-size: 0.8rem;
        }

        .m3-product-shell .save-hint {
            margin-top: 10px;
            color: var(--muted);
            font-size: 0.8rem;
        }

        .m3-product-shell .pending-save-status {
            margin-top: 6px;
            color: var(--muted);
            font-size: 0.8rem;
        }

        .m3-product-shell .variant-tools {
            margin-top: 10px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .m3-product-shell .variant-row-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
        }

        .m3-product-shell .spec-group {
            margin-top: 10px;
            padding: 0.875rem;
            border: 1px solid var(--line);
            border-radius: 1rem;
            background: var(--panel-muted);
        }

        .m3-product-shell .spec-group h3 {
            margin: 0;
            font-size: 0.98rem;
        }

        .m3-product-shell .spec-group p {
            margin: 6px 0 10px;
            color: var(--muted);
            font-size: 0.86rem;
        }

        .m3-product-shell .modal {
            position: fixed;
            inset: 0;
            background: var(--modal-overlay);
            display: none;
            padding: 20px;
            z-index: 1000;
            overflow: auto;
        }

        .m3-product-shell .modal[aria-hidden="false"] {
            display: block;
        }

        .m3-product-shell .modal-card {
            max-width: 760px;
            margin: 16px auto;
            border-radius: 1rem;
            border: 1px solid var(--line);
            background: var(--panel);
            box-shadow: 0 24px 56px rgba(15, 23, 42, 0.22);
            padding: 1.25rem;
        }

        .m3-product-shell .modal-head {
            display: flex;
            justify-content: space-between;
            align-items: start;
            gap: 8px;
        }

        .m3-product-shell .modal-title {
            margin: 0;
            font-size: 1.2rem;
        }

        .m3-product-shell .close-btn {
            border: 0;
            background: var(--panel-muted);
            color: var(--ink);
            border-radius: 8px;
            padding: 8px 10px;
            cursor: pointer;
        }

        .m3-product-shell .image-row {
            margin-top: 8px;
            border: 1px solid var(--line);
            border-radius: 1rem;
            padding: 0.875rem;
            background: var(--panel-muted);
        }

        .m3-product-shell .image-grid {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) 90px 90px;
            gap: 8px;
            align-items: end;
        }

        .m3-product-shell .muted {
            color: var(--muted);
            font-size: 0.86rem;
        }

        .m3-product-shell .hidden {
            display: none;
        }

        @media (max-width: 1020px) {
            .m3-product-shell .layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 740px) {
            .m3-product-shell .inline-grid { grid-template-columns: 1fr; }
            .m3-product-shell .image-grid { grid-template-columns: 1fr; }
        }
        </style>
    @endpush
@endonce

<x-filament-panels::page>
<div class="space-y-6">
    <div class="m3-product-back-row">
        <x-filament::button
            tag="a"
            href="{{ url('/admin/products') }}"
            icon="heroicon-m-arrow-left"
            color="gray"
            outlined
        >
            Back to products
        </x-filament::button>
    </div>

    <div class="m3-product-shell">
        @if (session('status'))
            <div class="status-ok">{{ session('status') }}</div>
        @endif

        <form id="product-form" method="POST" action="{{ $formAction }}" enctype="multipart/form-data" novalidate>
            @csrf
            @if ($formMethod === 'PUT')
                @method('PUT')
            @endif

            <input type="hidden" name="status" id="status-input" value="{{ $initialStatus }}">

            <div class="layout">
                <div class="column">
                    <section class="card">
                        <div class="card-header">
                            <h2 class="card-heading">Media</h2>
                        </div>
                        <p class="section-note">These images are used as default product images. Variant images can override them.</p>

                        <div id="product-image-rows">
                            @foreach ($productImageRows as $index => $row)
                                <div class="image-row">
                                    @if (! empty($row['preview_url']))
                                        <div style="margin-bottom:12px;">
                                            <img src="{{ $row['preview_url'] }}" alt="{{ $row['alt_text'] ?? 'Product image preview' }}" style="height:88px;width:88px;border-radius:12px;border:1px solid var(--line);object-fit:cover;">
                                        </div>
                                    @endif
                                    <div class="image-grid">
                                        <input type="hidden" name="product_images[{{ $index }}][existing_url]" value="{{ $row['existing_url'] ?? '' }}">
                                        <div class="field" style="margin-top:0;">
                                            <label>{{ ! empty($row['preview_url']) ? 'Replace image' : 'Upload image' }}</label>
                                            <input type="file" name="product_images[{{ $index }}][upload]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                                            @error("product_images.$index.upload")
                                                <div class="error">{{ $message }}</div>
                                            @enderror
                                        </div>
                                        <div class="field" style="margin-top:0;">
                                            <label>Alt text</label>
                                            <input type="text" name="product_images[{{ $index }}][alt_text]" value="{{ $row['alt_text'] ?? '' }}">
                                        </div>
                                        <div class="field" style="margin-top:0;">
                                            <label>Position</label>
                                            <input type="number" name="product_images[{{ $index }}][position]" value="{{ $row['position'] ?? $index }}" min="0">
                                        </div>
                                        <div class="field" style="margin-top:0;">
                                            <label>&nbsp;</label>
                                            <button type="button" class="mini-btn remove-product-image">Remove</button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <x-filament::button type="button" id="add-product-image" color="gray" outlined size="sm">
                            Add image
                        </x-filament::button>
                    </section>

                    <section class="card">
                        <div class="card-header">
                            <h2 class="card-heading">Basic info</h2>
                        </div>
                        <div class="inline-grid">
                            <div class="field">
                                <label for="title">Product title</label>
                                <input id="title" name="title" type="text" value="{{ old('title', $product?->title) }}" required>
                                @error('title')
                                    <div class="error">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="field">
                                <label for="kode_barang">Kode Barang</label>
                                <input id="kode_barang" name="kode_barang" type="text" value="{{ old('kode_barang', $product?->kode_barang) }}" maxlength="80" required>
                                @error('kode_barang')
                                    <div class="error">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="field">
                            <label for="description_html">Description</label>
                            <textarea id="description_html" name="description_html">{{ old('description_html', $product?->description_html) }}</textarea>
                            @error('description_html')
                                <div class="error">{{ $message }}</div>
                            @enderror
                        </div>
                    </section>

                    <section class="card" id="variants-section">
                        <div class="card-header">
                            <h2 class="card-heading">Variants</h2>
                        </div>
                        <div class="field">
                            <label class="switch" for="has_variants">
                                <input id="has_variants" name="has_variants" type="checkbox" value="1" {{ $hasVariantsInitially ? 'checked' : '' }}>
                                {{ __('This product has variants') }}
                            </label>
                        </div>

                        @error('variants')
                            <div class="error">{{ $message }}</div>
                        @enderror

                        <div id="variants-builder" class="{{ $hasVariantsInitially ? '' : 'hidden' }}">
                            <div class="inline-grid">
                                <div class="field">
                                    <label for="option1_name">Option 1 label</label>
                                    <input id="option1_name" name="option1_name" type="text" value="{{ $initialOption1Name }}" maxlength="40">
                                </div>
                                <div class="field">
                                    <label for="option2_name">Option 2 label</label>
                                    <input id="option2_name" name="option2_name" type="text" value="{{ $initialOption2Name }}" maxlength="40">
                                </div>
                            </div>
                            <div class="inline-grid">
                                <div class="field">
                                    <label for="option1_values">Option 1 values</label>
                                    <textarea id="option1_values" name="option1_values" placeholder="Color values, one per line or comma-separated">{{ $initialOption1Values }}</textarea>
                                </div>
                                <div class="field">
                                    <label for="option2_values">Option 2 values</label>
                                    <textarea id="option2_values" name="option2_values" placeholder="Size values, one per line or comma-separated">{{ $initialOption2Values }}</textarea>
                                </div>
                            </div>

                            <div class="variant-tools">
                                <x-filament::button type="button" id="generate-variants" color="gray" outlined size="sm">
                                    Generate variants
                                </x-filament::button>
                                <x-filament::button type="button" id="add-variant-row" color="gray" outlined size="sm">
                                    Add manual row
                                </x-filament::button>
                            </div>

                            <div class="table-wrap">
                                <table>
                                    <thead>
                                    <tr>
                                        <th>Variant label</th>
                                        <th>SKU</th>
                                        <th>Price override</th>
                                        <th>Stock</th>
                                        <th>Manage images</th>
                                    </tr>
                                    </thead>
                                    <tbody id="variant-rows-body">
                                    @foreach ($variantRows as $rowKey => $row)
                                        @php
                                            $variantId = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
                                            $variantLabel = trim(implode(' / ', array_filter([
                                                $row['option1_value'] ?? null,
                                                $row['option2_value'] ?? null,
                                            ])));
                                            if ($variantLabel === '') {
                                                $variantLabel = 'Variant';
                                            }
                                        @endphp
                                        <tr class="variant-row">
                                            <td>
                                                <input type="hidden" name="variant_rows[{{ $rowKey }}][id]" value="{{ $variantId }}">
                                                <input type="hidden" class="variant-option1-input" name="variant_rows[{{ $rowKey }}][option1_value]" value="{{ $row['option1_value'] ?? '' }}">
                                                <input type="hidden" class="variant-option2-input" name="variant_rows[{{ $rowKey }}][option2_value]" value="{{ $row['option2_value'] ?? '' }}">
                                                <input type="text" class="tiny-input variant-label-proxy" value="{{ $variantLabel }}" placeholder="Variant label">
                                            </td>
                                            <td>
                                                <input class="tiny-input" type="text" name="variant_rows[{{ $rowKey }}][sku]" value="{{ $row['sku'] ?? '' }}" maxlength="80">
                                            </td>
                                            <td>
                                                <input class="tiny-input" type="number" name="variant_rows[{{ $rowKey }}][price_amount]" min="0" value="{{ $row['price_amount'] ?? '' }}">
                                            </td>
                                            <td>
                                                <input class="tiny-input" type="number" name="variant_rows[{{ $rowKey }}][stock_on_hand]" min="0" value="{{ $row['stock_on_hand'] ?? 0 }}">
                                            </td>
                                            <td>
                                                <div class="variant-row-actions">
                                                    @if ($isEdit && $variantId !== null && $variantMap->has($variantId))
                                                        <x-filament::button
                                                            type="button"
                                                            size="xs"
                                                            color="gray"
                                                            outlined
                                                            class="open-variant-modal"
                                                            data-modal-id="variant-modal-{{ $variantId }}"
                                                        >
                                                            Manage images
                                                        </x-filament::button>
                                                    @else
                                                        <x-filament::button type="button" size="xs" color="gray" outlined disabled>
                                                            Manage images
                                                        </x-filament::button>
                                                    @endif
                                                    <x-filament::button type="button" size="xs" color="gray" outlined class="remove-variant-row">
                                                        Remove
                                                    </x-filament::button>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card-header">
                            <h2 class="card-heading">Specs / Metafields</h2>
                        </div>

                        <div id="fashion-specs" class="spec-group">
                            <h3>Fashion fields</h3>
                            <p>Material, fit/model, length, and care instructions.</p>
                            <div class="field">
                                <label for="spec_material">Material</label>
                                <textarea id="spec_material" name="specs[material]">{{ $specInput['material'] ?? '' }}</textarea>
                            </div>
                            <div class="field">
                                <label for="spec_fit_model">Fit / Model</label>
                                <textarea id="spec_fit_model" name="specs[fit_model]">{{ $specInput['fit_model'] ?? '' }}</textarea>
                            </div>
                            <div class="field">
                                <label for="spec_length">Length</label>
                                <textarea id="spec_length" name="specs[length]">{{ $specInput['length'] ?? '' }}</textarea>
                            </div>
                            <div class="field">
                                <label for="spec_care">Care instructions</label>
                                <textarea id="spec_care" name="specs[care_instructions]">{{ $specInput['care_instructions'] ?? '' }}</textarea>
                            </div>
                        </div>

                        <div id="skincare-specs" class="spec-group">
                            <h3>Skincare fields</h3>
                            <p>Ingredients, usage guidance, and notes/warnings.</p>
                            <div class="field">
                                <label for="spec_ingredients">Ingredients</label>
                                <textarea id="spec_ingredients" name="specs[ingredients]">{{ $specInput['ingredients'] ?? '' }}</textarea>
                            </div>
                            <div class="field">
                                <label for="spec_how_to_use">How to use</label>
                                <textarea id="spec_how_to_use" name="specs[how_to_use]">{{ $specInput['how_to_use'] ?? '' }}</textarea>
                            </div>
                            <div class="field">
                                <label for="spec_notes_warnings">Notes / Warnings</label>
                                <textarea id="spec_notes_warnings" name="specs[notes_warnings]">{{ $specInput['notes_warnings'] ?? '' }}</textarea>
                            </div>
                        </div>

                        <div class="spec-group" id="general-specs">
                            <h3>Custom specs</h3>
                            <p>Add optional key/value details for other product details.</p>
                            <div id="custom-spec-rows">
                                @foreach ($customSpecRows as $index => $row)
                                    <div class="inline-grid custom-spec-row">
                                        <div class="field">
                                            <label>Key</label>
                                            <input type="text" name="custom_specs[{{ $index }}][key]" value="{{ $row['key'] ?? '' }}" maxlength="80">
                                        </div>
                                        <div class="field">
                                            <label>Value</label>
                                            <textarea name="custom_specs[{{ $index }}][value]">{{ $row['value'] ?? '' }}</textarea>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <x-filament::button type="button" id="add-custom-spec" color="gray" outlined size="sm">
                                Add custom spec
                            </x-filament::button>
                        </div>
                    </section>
                </div>

                <aside class="column">
                    <section class="card">
                        <div class="card-header">
                            <h2 class="card-heading">Detail produk</h2>
                        </div>

                        <div class="section">
                            <div class="inline-grid">
                                <div class="field">
                                    <label for="price_amount">Price</label>
                                    <input id="price_amount" name="price_amount" type="number" min="0" value="{{ old('price_amount', $product?->price_amount) }}" required>
                                    @error('price_amount')
                                        <div class="error">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="field">
                                    <label for="compare_at_price_amount">Compare-at price</label>
                                    <input id="compare_at_price_amount" name="compare_at_price_amount" type="number" min="0" value="{{ old('compare_at_price_amount', $product?->compare_at_price_amount) }}">
                                    @error('compare_at_price_amount')
                                        <div class="error">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="section">
                            <div class="field">
                                <label class="switch" for="track_inventory">
                                    <input id="track_inventory" name="track_inventory" type="checkbox" value="1" {{ old('track_inventory', '1') ? 'checked' : '' }}>
                                    Track inventory
                                </label>
                            </div>
                            <div class="inline-grid">
                                <div class="field" id="simple-stock-field">
                                    <label for="simple_stock">Stock quantity</label>
                                    <input id="simple_stock" name="simple_stock" type="number" min="0" value="{{ $initialSimpleStock }}">
                                    @error('simple_stock')
                                        <div class="error">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="field">
                                    <label for="simple_sku">SKU (non-variant)</label>
                                    <input id="simple_sku" name="simple_sku" type="text" value="{{ $initialSimpleSku }}">
                                    @error('simple_sku')
                                        <div class="error">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="inline-grid">
                                <div class="field">
                                    <label for="weight_grams">Weight (grams)</label>
                                    <input id="weight_grams" name="weight_grams" type="number" min="1" value="{{ old('weight_grams', $product?->weight_grams) }}" required>
                                    @error('weight_grams')
                                        <div class="error">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="field">
                                    <label for="length_mm">Length (mm)</label>
                                    <input id="length_mm" name="length_mm" type="number" min="0" value="{{ old('length_mm', $product?->length_mm) }}">
                                    @error('length_mm')
                                        <div class="error">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="section">
                            <div class="field">
                                <label for="product_type">Product type</label>
                                <select id="product_type" name="product_type">
                                    <option value="fashion" {{ $initialType === 'fashion' ? 'selected' : '' }}>Fashion</option>
                                    <option value="skincare" {{ $initialType === 'skincare' ? 'selected' : '' }}>Skincare</option>
                                    <option value="general" {{ $initialType === 'general' ? 'selected' : '' }}>Other</option>
                                </select>
                                @error('product_type')
                                    <div class="error">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </section>

                    <section class="card sidebar-card">
                        <div class="card-header">
                            <h2 class="card-heading">Status</h2>
                        </div>
                        <div class="field">
                            <label for="status-picker">Status</label>
                            <select id="status-picker">
                                <option value="draft" {{ $initialStatus === 'draft' ? 'selected' : '' }}>Draft</option>
                                <option value="active" {{ $initialStatus === 'active' ? 'selected' : '' }}>Active</option>
                                <option value="archived" {{ $initialStatus === 'archived' ? 'selected' : '' }}>Archived</option>
                            </select>
                        </div>
                        <div class="saved-status">
                            <span>Saved status:</span>
                            <x-filament::badge
                                id="saved-status-badge"
                                :color="$savedStatusColor"
                                size="sm"
                            >
                                {{ $savedStatusLabel }}
                            </x-filament::badge>
                        </div>
                        <div id="pending-save-status" class="pending-save-status hidden">
                            Saving as <span id="pending-save-status-value"></span>...
                        </div>
                    </section>

                    @if ($store->storefront_mode === 'single_product')
                        <section class="card sidebar-card">
                            <div class="card-header">
                                <h2 class="card-heading">Homepage</h2>
                            </div>
                            <div class="field">
                                <label class="switch" for="set_as_homepage_main_product">
                                    <input
                                        id="set_as_homepage_main_product"
                                        name="set_as_homepage_main_product"
                                        type="checkbox"
                                        value="1"
                                        {{ $setAsMainProductChecked ? 'checked' : '' }}
                                    >
                                    Set as homepage main product
                                </label>
                            </div>
                        </section>
                    @endif

                    <section class="card sidebar-card">
                        <div class="card-header">
                            <h2 class="card-heading">Save</h2>
                        </div>
                        <div class="status-actions">
                            <x-filament::button
                                type="submit"
                                color="gray"
                                class="w-full justify-center"
                                data-save-status="draft"
                                data-default-label="Save draft"
                                data-loading-label="Saving draft..."
                            >
                                Save draft
                            </x-filament::button>
                            <x-filament::button
                                type="submit"
                                class="w-full justify-center"
                                data-save-status="active"
                                data-default-label="Save active"
                                data-loading-label="Saving active..."
                            >
                                Save active
                            </x-filament::button>
                        </div>
                        <p class="save-hint">Status and product changes are saved together.</p>
                    </section>
                </aside>
            </div>
        </form>
    </div>

    @if ($isEdit && $product !== null)
        @foreach ($product->variants as $variant)
            @php
                $modalRows = $variant->images->sortBy('position')->values()->all();
                if ($modalRows === []) {
                    $modalRows = [
                        (object) [
                            'existing_url' => '',
                            'url' => '',
                            'alt_text' => '',
                            'position' => 0,
                        ],
                    ];
                }
                $variantName = trim(implode(' / ', array_filter([$variant->option1_value, $variant->option2_value])));
                if ($variantName === '') {
                    $variantName = 'Default';
                }
            @endphp
            <section class="m3-product-shell modal" id="variant-modal-{{ $variant->id }}" aria-hidden="true">
                <div class="modal-card">
                    <div class="modal-head">
                        <div>
                            <h2 class="modal-title">Manage images: {{ $variantName }}</h2>
                            <p class="muted">If no variant images are saved, storefront falls back to product images.</p>
                        </div>
                        <x-filament::button type="button" color="gray" outlined size="xs" class="close-variant-modal">
                            Close
                        </x-filament::button>
                    </div>

                    <form method="POST" action="{{ route('admin.products.variants.images.update', [$product, $variant]) }}" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        <div class="field">
                            <label>Current images</label>
                            <div class="muted">
                                @if ($variant->images->isEmpty())
                                    No variant images yet.
                                @else
                                    {{ $variant->images->count() }} image(s) saved.
                                @endif
                            </div>
                        </div>

                        <div class="field">
                            <label>Upload images</label>
                            <div id="variant-image-rows-{{ $variant->id }}">
                                @foreach ($modalRows as $rowIndex => $row)
                                    <div class="image-row">
                                        @if (! empty($row->url))
                                            <div style="margin-bottom:12px;">
                                                <img src="{{ $row->url }}" alt="{{ $row->alt_text ?? 'Variant image preview' }}" style="height:88px;width:88px;border-radius:12px;border:1px solid var(--line);object-fit:cover;">
                                            </div>
                                        @endif
                                        <div class="image-grid">
                                            <input type="hidden" name="images[{{ $rowIndex }}][existing_url]" value="{{ $row->existing_url ?? $row->stored_url ?? '' }}">
                                            <div class="field" style="margin-top:0;">
                                                <label>{{ ! empty($row->url) ? 'Replace image' : 'Upload image' }}</label>
                                                <input type="file" name="images[{{ $rowIndex }}][upload]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                                                @error("images.$rowIndex.upload")
                                                    <div class="error">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <div class="field" style="margin-top:0;">
                                                <label>Alt text</label>
                                                <input type="text" name="images[{{ $rowIndex }}][alt_text]" value="{{ $row->alt_text }}">
                                            </div>
                                            <div class="field" style="margin-top:0;">
                                                <label>Position</label>
                                                <input type="number" min="0" name="images[{{ $rowIndex }}][position]" value="{{ $row->position ?? $rowIndex }}">
                                            </div>
                                            <div class="field" style="margin-top:0;">
                                                <label>Primary</label>
                                                <input type="radio" name="primary_row" value="{{ $rowIndex }}" {{ $rowIndex === 0 ? 'checked' : '' }}>
                                            </div>
                                        </div>
                                        <x-filament::button type="button" color="gray" outlined size="xs" class="remove-variant-image-row">
                                            Remove
                                        </x-filament::button>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <x-filament::button type="button" color="gray" outlined size="sm" class="add-variant-image-row" data-variant-id="{{ $variant->id }}">
                            Add image row
                        </x-filament::button>
                        <div class="mt-3">
                            <x-filament::button type="submit">
                                Save images
                            </x-filament::button>
                        </div>
                    </form>
                </div>
            </section>
        @endforeach
    @endif

    @once
        @push('scripts')
            <script>
        const form = document.getElementById('product-form');
        const hasVariantsCheckbox = document.getElementById('has_variants');
        const variantsBuilder = document.getElementById('variants-builder');
        const simpleStockField = document.getElementById('simple-stock-field');
        const productTypeSelect = document.getElementById('product_type');
        const option1NameInput = document.getElementById('option1_name');
        const option2NameInput = document.getElementById('option2_name');
        const option1ValuesInput = document.getElementById('option1_values');
        const option2ValuesInput = document.getElementById('option2_values');
        const variantRowsBody = document.getElementById('variant-rows-body');
        const generateVariantsButton = document.getElementById('generate-variants');
        const addVariantRowButton = document.getElementById('add-variant-row');
        const addProductImageButton = document.getElementById('add-product-image');
        const productImageRowsContainer = document.getElementById('product-image-rows');
        const addCustomSpecButton = document.getElementById('add-custom-spec');
        const customSpecRows = document.getElementById('custom-spec-rows');
        const statusPicker = document.getElementById('status-picker');
        const statusInput = document.getElementById('status-input');
        const saveButtons = Array.from(document.querySelectorAll('[data-save-status]'));
        const pendingSaveStatus = document.getElementById('pending-save-status');
        const pendingSaveStatusValue = document.getElementById('pending-save-status-value');
        const fashionSpecs = document.getElementById('fashion-specs');
        const skincareSpecs = document.getElementById('skincare-specs');

        let variantRowCounter = Array.from(variantRowsBody.querySelectorAll('tr')).length;
        let productImageCounter = Array.from(productImageRowsContainer.querySelectorAll('.image-row')).length;
        let customSpecCounter = Array.from(customSpecRows.querySelectorAll('.custom-spec-row')).length;
        let isSubmitting = false;
        let submitStatus = null;
        let initialFormState = '';
        const dirtyGuardMessage = 'You have unsaved changes. Leave this page?';

        const suggestions = {
            fashion: ['Color', 'Size'],
            skincare: ['Size/Volume', 'Type'],
            general: ['', ''],
        };

        const snapshotFormState = () => {
            return JSON.stringify(Array.from(new FormData(form).entries()).map(([key, value]) => {
                if (value instanceof File) {
                    return [key, value.name];
                }

                return [key, value];
            }));
        };

        const hasUnsavedChanges = () => !isSubmitting && initialFormState !== '' && snapshotFormState() !== initialFormState;

        const parseValues = (raw) => {
            return raw
                .split(/[\n,]+/)
                .map((value) => value.trim())
                .filter((value, index, list) => value !== '' && list.indexOf(value) === index);
        };

        const toggleVariantsUi = () => {
            const enabled = hasVariantsCheckbox.checked;
            variantsBuilder.classList.toggle('hidden', !enabled);
            simpleStockField.classList.toggle('hidden', enabled);
        };

        const toggleSpecGroups = () => {
            const type = productTypeSelect.value;
            fashionSpecs.classList.toggle('hidden', type !== 'fashion');
            skincareSpecs.classList.toggle('hidden', type !== 'skincare');
        };

        const maybeApplyVariantSuggestions = () => {
            const pair = suggestions[productTypeSelect.value] || ['', ''];

            if (option1NameInput.value.trim() === '') {
                option1NameInput.value = pair[0];
            }
            if (option2NameInput.value.trim() === '') {
                option2NameInput.value = pair[1];
            }
        };

        const variantLabelFromOptionValues = (option1, option2) => {
            const parts = [option1, option2].map((value) => value.trim()).filter((value) => value !== '');
            return parts.length ? parts.join(' / ') : 'Variant';
        };

        const createVariantRow = (payload = {}) => {
            const rowKey = `new_${Date.now()}_${variantRowCounter++}`;
            const option1Value = payload.option1_value || '';
            const option2Value = payload.option2_value || '';
            const label = payload.label || variantLabelFromOptionValues(option1Value, option2Value);
            const sku = payload.sku || '';
            const priceAmount = payload.price_amount ?? '';
            const stockOnHand = payload.stock_on_hand ?? 0;

            const row = document.createElement('tr');
            row.className = 'variant-row';
            row.innerHTML = `
                <td>
                    <input type="hidden" name="variant_rows[${rowKey}][id]" value="">
                    <input type="hidden" class="variant-option1-input" name="variant_rows[${rowKey}][option1_value]" value="${option1Value}">
                    <input type="hidden" class="variant-option2-input" name="variant_rows[${rowKey}][option2_value]" value="${option2Value}">
                    <input type="text" class="tiny-input variant-label-proxy" value="${label}" placeholder="Variant label">
                </td>
                <td><input class="tiny-input" type="text" name="variant_rows[${rowKey}][sku]" value="${sku}" maxlength="80"></td>
                <td><input class="tiny-input" type="number" name="variant_rows[${rowKey}][price_amount]" min="0" value="${priceAmount}"></td>
                <td><input class="tiny-input" type="number" name="variant_rows[${rowKey}][stock_on_hand]" min="0" value="${stockOnHand}"></td>
                <td>
                    <div class="variant-row-actions">
                        <button type="button" class="mini-btn" disabled>Manage images</button>
                        <button type="button" class="mini-btn remove-variant-row">Remove</button>
                    </div>
                </td>
            `;

            variantRowsBody.appendChild(row);
        };

        const rebuildVariantRowsFromOptionValues = () => {
            const option1Values = parseValues(option1ValuesInput.value);
            const option2Values = parseValues(option2ValuesInput.value);

            if (option1Values.length === 0 && option2Values.length === 0) {
                return;
            }

            variantRowsBody.innerHTML = '';

            if (option1Values.length === 0) {
                option2Values.forEach((option2) => createVariantRow({ option2_value: option2 }));
                return;
            }

            if (option2Values.length === 0) {
                option1Values.forEach((option1) => createVariantRow({ option1_value: option1 }));
                return;
            }

            option1Values.forEach((option1) => {
                option2Values.forEach((option2) => {
                    createVariantRow({
                        option1_value: option1,
                        option2_value: option2,
                    });
                });
            });
        };

        const handleVariantTableClick = (event) => {
            const removeButton = event.target.closest('.remove-variant-row');
            if (removeButton) {
                const row = removeButton.closest('tr');
                if (row) {
                    row.remove();
                }
            }
        };

        const handleVariantLabelProxyInput = (event) => {
            if (!event.target.classList.contains('variant-label-proxy')) {
                return;
            }

            const row = event.target.closest('tr');
            if (!row) {
                return;
            }

            const parts = event.target.value
                .split('/')
                .map((part) => part.trim())
                .filter((part) => part !== '');

            row.querySelector('.variant-option1-input').value = parts[0] || '';
            row.querySelector('.variant-option2-input').value = parts[1] || '';
        };

        const addProductImageRow = (payload = {}) => {
            const rowKey = `new_${Date.now()}_${productImageCounter++}`;
            const row = document.createElement('div');
            row.className = 'image-row';
            row.innerHTML = `
                <div class="image-grid">
                    <input type="hidden" name="product_images[${rowKey}][existing_url]" value="">
                    <div class="field" style="margin-top:0;">
                        <label>Upload image</label>
                        <input type="file" name="product_images[${rowKey}][upload]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                    </div>
                    <div class="field" style="margin-top:0;">
                        <label>Alt text</label>
                        <input type="text" name="product_images[${rowKey}][alt_text]" value="${payload.alt_text || ''}">
                    </div>
                    <div class="field" style="margin-top:0;">
                        <label>Position</label>
                        <input type="number" min="0" name="product_images[${rowKey}][position]" value="${payload.position ?? productImageCounter}">
                    </div>
                    <div class="field" style="margin-top:0;">
                        <label>&nbsp;</label>
                        <button type="button" class="mini-btn remove-product-image">Remove</button>
                    </div>
                </div>
            `;
            productImageRowsContainer.appendChild(row);
        };

        const addCustomSpecRow = () => {
            const rowKey = `new_${Date.now()}_${customSpecCounter++}`;
            const row = document.createElement('div');
            row.className = 'inline-grid custom-spec-row';
            row.innerHTML = `
                <div class="field">
                    <label>Key</label>
                    <input type="text" name="custom_specs[${rowKey}][key]" maxlength="80">
                </div>
                <div class="field">
                    <label>Value</label>
                    <textarea name="custom_specs[${rowKey}][value]"></textarea>
                </div>
            `;
            customSpecRows.appendChild(row);
        };

        const openModal = (modalId) => {
            const modal = document.getElementById(modalId);
            if (!modal) {
                return;
            }
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        };

        const closeModal = (modal) => {
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        };

        document.querySelectorAll('.open-variant-modal').forEach((button) => {
            button.addEventListener('click', () => {
                openModal(button.dataset.modalId);
            });
        });

        document.querySelectorAll('.close-variant-modal').forEach((button) => {
            button.addEventListener('click', () => {
                const modal = button.closest('.modal');
                if (modal) {
                    closeModal(modal);
                }
            });
        });

        document.querySelectorAll('.modal').forEach((modal) => {
            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    closeModal(modal);
                }
            });
        });

        document.querySelectorAll('.add-variant-image-row').forEach((button) => {
            button.addEventListener('click', () => {
                const variantId = button.dataset.variantId;
                const container = document.getElementById(`variant-image-rows-${variantId}`);
                if (!container) {
                    return;
                }

                const rowKey = `new_${Date.now()}`;
                const row = document.createElement('div');
                row.className = 'image-row';
                row.innerHTML = `
                    <div class="image-grid">
                        <input type="hidden" name="images[${rowKey}][existing_url]" value="">
                        <div class="field" style="margin-top:0;">
                            <label>Upload image</label>
                            <input type="file" name="images[${rowKey}][upload]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        </div>
                        <div class="field" style="margin-top:0;">
                            <label>Alt text</label>
                            <input type="text" name="images[${rowKey}][alt_text]" value="">
                        </div>
                        <div class="field" style="margin-top:0;">
                            <label>Position</label>
                            <input type="number" min="0" name="images[${rowKey}][position]" value="0">
                        </div>
                        <div class="field" style="margin-top:0;">
                            <label>Primary</label>
                            <input type="radio" name="primary_row" value="${rowKey}">
                        </div>
                    </div>
                    <button type="button" class="mini-btn remove-variant-image-row">Remove</button>
                `;
                container.appendChild(row);
            });
        });

        document.querySelectorAll('.modal').forEach((modal) => {
            modal.addEventListener('click', (event) => {
                const removeButton = event.target.closest('.remove-variant-image-row');
                if (removeButton) {
                    const row = removeButton.closest('.image-row');
                    if (row) {
                        row.remove();
                    }
                }
            });
        });

        hasVariantsCheckbox.addEventListener('change', toggleVariantsUi);
        productTypeSelect.addEventListener('change', () => {
            maybeApplyVariantSuggestions();
            toggleSpecGroups();
        });

        generateVariantsButton.addEventListener('click', rebuildVariantRowsFromOptionValues);
        addVariantRowButton.addEventListener('click', () => createVariantRow());
        variantRowsBody.addEventListener('click', handleVariantTableClick);
        variantRowsBody.addEventListener('input', handleVariantLabelProxyInput);

        addProductImageButton.addEventListener('click', () => addProductImageRow());
        productImageRowsContainer.addEventListener('click', (event) => {
            const removeButton = event.target.closest('.remove-product-image');
            if (removeButton) {
                const row = removeButton.closest('.image-row');
                if (row) {
                    row.remove();
                }
            }
        });

        addCustomSpecButton.addEventListener('click', addCustomSpecRow);

        statusPicker.addEventListener('change', () => {
            statusInput.value = statusPicker.value;
        });

        saveButtons.forEach((button) => {
            button.addEventListener('click', () => {
                submitStatus = button.dataset.saveStatus;
                statusInput.value = submitStatus;
                statusPicker.value = submitStatus;
            });
        });

        form.addEventListener('submit', (event) => {
            if (isSubmitting) {
                event.preventDefault();
                return;
            }

            isSubmitting = true;

            const finalStatus = submitStatus || statusInput.value || statusPicker.value || 'draft';
            statusInput.value = finalStatus;
            statusPicker.value = finalStatus;

            saveButtons.forEach((button) => {
                const isTargetButton = button.dataset.saveStatus === finalStatus;
                const loadingLabel = button.dataset.loadingLabel || 'Saving...';

                button.disabled = true;
                button.setAttribute('aria-busy', isTargetButton ? 'true' : 'false');

                if (isTargetButton) {
                    button.textContent = loadingLabel;
                }
            });

            if (pendingSaveStatus && pendingSaveStatusValue) {
                pendingSaveStatusValue.textContent = finalStatus.charAt(0).toUpperCase() + finalStatus.slice(1);
                pendingSaveStatus.classList.remove('hidden');
            }
        });

        window.addEventListener('beforeunload', (event) => {
            if (!hasUnsavedChanges()) {
                return;
            }

            event.preventDefault();
            event.returnValue = '';
        });

        document.addEventListener('click', (event) => {
            if (!hasUnsavedChanges()) {
                return;
            }

            const anchor = event.target.closest('a[href]');
            if (!anchor) {
                return;
            }

            if (
                anchor.target === '_blank'
                || anchor.hasAttribute('download')
                || event.metaKey
                || event.ctrlKey
                || event.shiftKey
                || event.altKey
            ) {
                return;
            }

            if (!window.confirm(dirtyGuardMessage)) {
                event.preventDefault();
                event.stopPropagation();
                return;
            }

            isSubmitting = true;
        });

        toggleVariantsUi();
        maybeApplyVariantSuggestions();
        toggleSpecGroups();
        initialFormState = snapshotFormState();
            </script>
        @endpush
    @endonce
</div>
</x-filament-panels::page>
