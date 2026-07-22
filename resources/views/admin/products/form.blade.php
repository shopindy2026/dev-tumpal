@php
    /** @var \App\Models\Store $store */
    /** @var \App\Models\Product|null $product */
    $isEdit = $product !== null;
    $formAction = $isEdit ? route('admin.products.update', $product) : route('admin.products.store');
    $formMethod = $isEdit ? 'PUT' : 'POST';

    $initialStatus = old('status', $product?->status ?? 'draft');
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
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $isEdit ? 'Edit Product' : 'Create Product' }}</title>
    <style>
        :root {
            --bg: #f4f6f8;
            --panel: #ffffff;
            --ink: #0f172a;
            --muted: #475569;
            --line: #d8dee6;
            --accent: #14532d;
            --danger: #b91c1c;
            --ok-bg: #ecfdf5;
            --ok-ink: #065f46;
            --radius: 14px;
            --shadow: 0 14px 34px rgba(15, 23, 42, 0.1);
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            color: var(--ink);
            font-family: "IBM Plex Sans", "Segoe UI", Tahoma, sans-serif;
            background:
                radial-gradient(circle at 12% 9%, #dfece3 0, transparent 40%),
                radial-gradient(circle at 88% 16%, #edf2ef 0, transparent 36%),
                var(--bg);
        }

        .shell {
            max-width: 1240px;
            margin: 0 auto;
            padding: 26px 22px 40px;
        }

        .header {
            margin-bottom: 16px;
        }

        .title {
            margin: 0;
            font-size: 2rem;
            line-height: 1.1;
            letter-spacing: -0.02em;
        }

        .subtitle {
            margin: 8px 0 0;
            color: var(--muted);
        }

        .layout {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr);
            gap: 16px;
            align-items: start;
        }

        .card {
            border: 1px solid #e4e9ef;
            border-radius: var(--radius);
            background: var(--panel);
            box-shadow: var(--shadow);
            padding: 18px;
        }

        .section + .section {
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid #e8edf3;
        }

        .section h2 {
            margin: 0;
            font-size: 1.18rem;
            letter-spacing: -0.01em;
        }

        .section-note {
            margin: 7px 0 0;
            color: var(--muted);
            font-size: 0.9rem;
        }

        .field {
            margin-top: 12px;
        }

        .field label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .field input[type="text"],
        .field input[type="number"],
        .field textarea,
        .field select {
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 10px 12px;
            color: var(--ink);
            background: #fff;
            font-size: 0.95rem;
            font-family: inherit;
        }

        .field textarea {
            min-height: 96px;
            resize: vertical;
        }

        input:focus,
        textarea:focus,
        select:focus {
            outline: 2px solid #1f7a43;
            outline-offset: 1px;
        }

        .helper {
            margin-top: 6px;
            color: #64748b;
            font-size: 0.82rem;
        }

        .error {
            margin-top: 6px;
            color: var(--danger);
            font-size: 0.84rem;
        }

        .inline-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .switch {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
        }

        .switch input {
            width: 18px;
            height: 18px;
        }

        .table-wrap {
            overflow-x: auto;
            margin-top: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 760px;
        }

        th, td {
            text-align: left;
            border-bottom: 1px solid #e8edf3;
            padding: 9px 8px;
            vertical-align: top;
        }

        th {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #334155;
            background: #fbfcfd;
        }

        .tiny-input {
            min-width: 96px;
        }

        .mini-btn,
        .outline-btn {
            border: 1px solid #c5d3df;
            border-radius: 9px;
            background: #fff;
            color: #0f172a;
            padding: 7px 10px;
            font-size: 0.86rem;
            font-weight: 600;
            cursor: pointer;
        }

        .mini-btn[disabled] {
            cursor: not-allowed;
            color: #94a3b8;
            background: #f8fafc;
        }

        .outline-btn {
            margin-top: 8px;
        }

        .sidebar-card + .sidebar-card {
            margin-top: 12px;
        }

        .status-actions {
            display: grid;
            gap: 8px;
            margin-top: 12px;
        }

        .submit {
            width: 100%;
            border: 0;
            border-radius: 10px;
            padding: 11px 12px;
            color: #fff;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            background: linear-gradient(120deg, #14532d, #1b733d);
        }

        .submit.secondary {
            background: linear-gradient(120deg, #334155, #1e293b);
        }

        .status-ok {
            margin-bottom: 12px;
            border: 1px solid #22c55e;
            border-radius: 10px;
            background: var(--ok-bg);
            color: var(--ok-ink);
            padding: 10px 12px;
            font-weight: 600;
        }

        .variant-tools {
            margin-top: 10px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .spec-group {
            margin-top: 10px;
            padding: 10px;
            border: 1px solid #e7ecf2;
            border-radius: 10px;
            background: #fbfcfd;
        }

        .spec-group h3 {
            margin: 0;
            font-size: 0.98rem;
        }

        .spec-group p {
            margin: 6px 0 10px;
            color: var(--muted);
            font-size: 0.86rem;
        }

        .modal {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            display: none;
            padding: 20px;
            z-index: 1000;
            overflow: auto;
        }

        .modal[aria-hidden="false"] {
            display: block;
        }

        .modal-card {
            max-width: 760px;
            margin: 16px auto;
            border-radius: 14px;
            border: 1px solid #d2dae4;
            background: #fff;
            box-shadow: 0 20px 44px rgba(15, 23, 42, 0.22);
            padding: 16px;
        }

        .modal-head {
            display: flex;
            justify-content: space-between;
            align-items: start;
            gap: 8px;
        }

        .modal-title {
            margin: 0;
            font-size: 1.2rem;
        }

        .close-btn {
            border: 0;
            background: #f1f5f9;
            color: #0f172a;
            border-radius: 8px;
            padding: 8px 10px;
            cursor: pointer;
        }

        .image-row {
            margin-top: 8px;
            border: 1px solid #e4e9ef;
            border-radius: 10px;
            padding: 8px;
            background: #fbfcfd;
        }

        .image-grid {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) 90px 90px;
            gap: 8px;
            align-items: end;
        }

        .muted {
            color: var(--muted);
            font-size: 0.86rem;
        }

        .hidden {
            display: none;
        }

        @media (max-width: 1020px) {
            .layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 740px) {
            .shell { padding: 18px 14px 28px; }
            .title { font-size: 1.66rem; }
            .inline-grid { grid-template-columns: 1fr; }
            .image-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<main class="shell">
    <header class="header">
        <h1 class="title">{{ $isEdit ? 'Edit product' : 'Create product' }}</h1>
        <p class="subtitle">{{ $isEdit ? 'Update product details, variants, and media.' : 'Create a real product for your catalog.' }}</p>
    </header>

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
            <section class="card">
                <article class="section">
                    <h2>Basic info</h2>
                    <div class="field">
                        <label for="title">Product title</label>
                        <input id="title" name="title" type="text" value="{{ old('title', $product?->title) }}" required>
                        <div class="helper">Shown on your storefront and product pages.</div>
                        @error('title')
                            <div class="error">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="field">
                        <label for="description_html">Description</label>
                        <textarea id="description_html" name="description_html">{{ old('description_html', $product?->description_html) }}</textarea>
                        @error('description_html')
                            <div class="error">{{ $message }}</div>
                        @enderror
                    </div>
                </article>

                <article class="section">
                    <h2>Media</h2>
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

                    <button type="button" class="outline-btn" id="add-product-image">Add image</button>
                </article>

                <article class="section">
                    <h2>Pricing</h2>
                    <div class="inline-grid">
                        <div class="field">
                            <label for="price_amount">Price</label>
                            <input id="price_amount" name="price_amount" type="number" min="0" value="{{ old('price_amount', $product?->price_amount) }}" required>
                            <div class="helper">Current selling price</div>
                            @error('price_amount')
                                <div class="error">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="field">
                            <label for="compare_at_price_amount">Compare-at price</label>
                            <input id="compare_at_price_amount" name="compare_at_price_amount" type="number" min="0" value="{{ old('compare_at_price_amount', $product?->compare_at_price_amount) }}">
                            <div class="helper">Optional reference price for sale display</div>
                            @error('compare_at_price_amount')
                                <div class="error">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </article>

                <article class="section">
                    <h2>Inventory / shipping basics</h2>
                    <div class="field">
                        <label class="switch" for="track_inventory">
                            <input id="track_inventory" name="track_inventory" type="checkbox" value="1" {{ old('track_inventory', '1') ? 'checked' : '' }}>
                            Track inventory
                        </label>
                        <div class="helper">Default is ON for MVP inventory tracking.</div>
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
                            <div class="helper">Required for shipping calculation.</div>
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
                </article>

                <article class="section">
                    <h2>Product type</h2>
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
                </article>

                <article class="section" id="variants-section">
                    <h2>Variants</h2>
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
                            <button type="button" class="outline-btn" id="generate-variants">Generate variants</button>
                            <button type="button" class="outline-btn" id="add-variant-row">Add manual row</button>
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
                                            @if ($isEdit && $variantId !== null && $variantMap->has($variantId))
                                                <button type="button" class="mini-btn open-variant-modal" data-modal-id="variant-modal-{{ $variantId }}">Manage images</button>
                                            @else
                                                <button type="button" class="mini-btn" disabled>Manage images</button>
                                            @endif
                                            <button type="button" class="mini-btn remove-variant-row">Remove</button>
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </article>

                <article class="section">
                    <h2>Specs / Metafields</h2>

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
                        <button type="button" class="outline-btn" id="add-custom-spec">Add custom spec</button>
                    </div>
                </article>
            </section>

            <aside>
                <section class="card sidebar-card">
                    <h2>Status</h2>
                    <div class="field">
                        <label for="status-picker">Status</label>
                        <select id="status-picker">
                            <option value="draft" {{ $initialStatus === 'draft' ? 'selected' : '' }}>Draft</option>
                            <option value="active" {{ $initialStatus === 'active' ? 'selected' : '' }}>Active</option>
                        </select>
                    </div>
                </section>

                @if ($store->storefront_mode === 'single_product')
                    <section class="card sidebar-card">
                        <h2>Homepage</h2>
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
                    <h2>Save</h2>
                    <div class="status-actions">
                        <button type="submit" class="submit secondary" data-save-status="draft">Save draft</button>
                        <button type="submit" class="submit" data-save-status="active">Save active</button>
                    </div>
                </section>
            </aside>
        </div>
    </form>
</main>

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
        <section class="modal" id="variant-modal-{{ $variant->id }}" aria-hidden="true">
            <div class="modal-card">
                <div class="modal-head">
                    <div>
                        <h2 class="modal-title">Manage images: {{ $variantName }}</h2>
                        <p class="muted">If no variant images are saved, storefront falls back to product images.</p>
                    </div>
                    <button type="button" class="close-btn close-variant-modal">Close</button>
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
                                    <button type="button" class="mini-btn remove-variant-image-row">Remove</button>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <button type="button" class="outline-btn add-variant-image-row" data-variant-id="{{ $variant->id }}">Add image row</button>
                    <button type="submit" class="submit" style="margin-top:12px;">Save images</button>
                </form>
            </div>
        </section>
    @endforeach
@endif

<script>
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
    const saveButtons = document.querySelectorAll('[data-save-status]');
    const fashionSpecs = document.getElementById('fashion-specs');
    const skincareSpecs = document.getElementById('skincare-specs');

    let variantRowCounter = Array.from(variantRowsBody.querySelectorAll('tr')).length;
    let productImageCounter = Array.from(productImageRowsContainer.querySelectorAll('.image-row')).length;
    let customSpecCounter = Array.from(customSpecRows.querySelectorAll('.custom-spec-row')).length;

    const suggestions = {
        fashion: ['Color', 'Size'],
        skincare: ['Size/Volume', 'Type'],
        general: ['', ''],
    };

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
                <button type="button" class="mini-btn" disabled>Manage images</button>
                <button type="button" class="mini-btn remove-variant-row">Remove</button>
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
            statusInput.value = button.dataset.saveStatus;
            statusPicker.value = button.dataset.saveStatus;
        });
    });

    toggleVariantsUi();
    maybeApplyVariantSuggestions();
    toggleSpecGroups();
</script>
</body>
</html>
