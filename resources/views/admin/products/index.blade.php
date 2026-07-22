<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products</title>
    <style>
        :root {
            --bg: #f4f6f8;
            --panel: #ffffff;
            --ink: #0f172a;
            --muted: #475569;
            --line: #d8dee6;
            --accent: #14532d;
            --accent-soft: #e9f7ef;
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
            max-width: 1180px;
            margin: 0 auto;
            padding: 28px 22px 40px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 16px;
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

        .add-btn {
            display: inline-block;
            text-decoration: none;
            border: 0;
            border-radius: 10px;
            padding: 10px 14px;
            background: linear-gradient(120deg, #14532d, #1b733d);
            color: #fff;
            font-weight: 700;
            white-space: nowrap;
        }

        .panel {
            border: 1px solid #e4e9ef;
            border-radius: var(--radius);
            background: var(--panel);
            box-shadow: var(--shadow);
            padding: 18px;
        }

        .controls {
            display: grid;
            grid-template-columns: minmax(280px, 2fr) repeat(3, minmax(140px, 1fr));
            gap: 10px;
            margin-bottom: 14px;
        }

        input[type="search"],
        select {
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 0.95rem;
            background: #fff;
            color: var(--ink);
        }

        input:focus,
        select:focus {
            outline: 2px solid #1f7a43;
            outline-offset: 1px;
        }

        .filters-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
        }

        .filter-btn {
            border: 1px solid #c5d3df;
            border-radius: 10px;
            background: #fff;
            color: #0f172a;
            font-weight: 600;
            padding: 9px 12px;
            text-decoration: none;
            cursor: pointer;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
        }

        th, td {
            text-align: left;
            border-bottom: 1px solid #e7ecf2;
            padding: 11px 8px;
            vertical-align: top;
            font-size: 0.91rem;
        }

        th {
            color: #334155;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-weight: 700;
            background: #fbfcfd;
        }

        .thumb {
            width: 46px;
            height: 46px;
            border-radius: 8px;
            border: 1px solid #dbe2ea;
            object-fit: cover;
            background: #f8fafc;
            display: block;
        }

        .thumb-placeholder {
            width: 46px;
            height: 46px;
            border-radius: 8px;
            border: 1px solid #dbe2ea;
            background: linear-gradient(145deg, #f3f6fa, #e8eef5);
        }

        .status {
            display: inline-block;
            border-radius: 999px;
            padding: 4px 9px;
            font-size: 0.76rem;
            font-weight: 700;
            border: 1px solid #d7dde6;
            color: #334155;
            background: #f8fafc;
        }

        .status.active {
            border-color: #22c55e;
            color: #065f46;
            background: #ecfdf5;
        }

        .edit-link {
            color: #0f172a;
            font-weight: 700;
            text-decoration: none;
        }

        .empty {
            border: 1px dashed #cfd8e3;
            border-radius: 12px;
            background: #fbfcfd;
            text-align: center;
            padding: 40px 18px;
        }

        .empty h2 {
            margin: 0;
            font-size: 1.3rem;
        }

        .empty p {
            margin: 10px 0 18px;
            color: var(--muted);
        }

        .empty a {
            display: inline-block;
            border: 0;
            border-radius: 10px;
            background: linear-gradient(120deg, #14532d, #1b733d);
            color: #fff;
            text-decoration: none;
            padding: 10px 14px;
            font-weight: 700;
        }

        @media (max-width: 1020px) {
            .controls {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 720px) {
            .shell { padding: 18px 14px 28px; }
            .header {
                flex-direction: column;
                align-items: stretch;
            }
            .title { font-size: 1.68rem; }
            .controls {
                grid-template-columns: 1fr;
            }
            .filters-actions {
                flex-direction: column;
                align-items: stretch;
            }
        }
    </style>
</head>
<body>
<main class="shell">
    <header class="header">
        <div>
            <h1 class="title">Products</h1>
            <p class="subtitle">Manage your catalog and product variants.</p>
        </div>
        <a class="add-btn" href="{{ url('/admin/products/create') }}">Add product</a>
    </header>

    <section class="panel" aria-label="Products List">
        <form method="GET" action="{{ route('admin.products.index') }}">
            <div class="controls">
                <input
                    type="search"
                    name="search"
                    placeholder="Search by product title"
                    value="{{ $filters['search'] }}"
                    aria-label="Search by product title"
                >
                <select name="status" aria-label="Filter by status">
                    <option value="">Status: All</option>
                    <option value="draft" {{ $filters['status'] === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="active" {{ $filters['status'] === 'active' ? 'selected' : '' }}>Active</option>
                </select>
                <select name="stock" aria-label="Filter by stock">
                    <option value="">Stock: All</option>
                    <option value="in_stock" {{ $filters['stock'] === 'in_stock' ? 'selected' : '' }}>In stock</option>
                    <option value="out_of_stock" {{ $filters['stock'] === 'out_of_stock' ? 'selected' : '' }}>Out of stock</option>
                </select>
                <select name="product_type" aria-label="Filter by product type">
                    <option value="">Product type: All</option>
                    <option value="fashion" {{ $filters['product_type'] === 'fashion' ? 'selected' : '' }}>Fashion</option>
                    <option value="skincare" {{ $filters['product_type'] === 'skincare' ? 'selected' : '' }}>Skincare</option>
                    <option value="general" {{ $filters['product_type'] === 'general' ? 'selected' : '' }}>Other</option>
                </select>
            </div>
            <div class="filters-actions">
                <button class="filter-btn" type="submit">Apply filters</button>
                <a class="filter-btn" href="{{ route('admin.products.index') }}">Reset</a>
            </div>
        </form>

        @if ($products->isEmpty())
            <div class="empty">
                <h2>No products yet</h2>
                <p>Add your first product to start building your store.</p>
                <a href="{{ url('/admin/products/create') }}">Add product</a>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Image</th>
                        <th>Product title</th>
                        <th>Status</th>
                        <th>Inventory summary</th>
                        <th>Variants count</th>
                        <th>Price / range</th>
                        <th>Updated at</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($products as $product)
                        @php
                            $firstImage = $product->images->sortBy('position')->first();
                            $totalStock = $product->variants->sum('stock_on_hand');
                            $prices = $product->variants->map(static fn ($variant) => $variant->price_amount ?? $product->price_amount);
                            $minPrice = $prices->min();
                            $maxPrice = $prices->max();
                        @endphp
                        <tr>
                            <td>
                                @if ($firstImage !== null)
                                    <img class="thumb" src="{{ $firstImage->url }}" alt="{{ $firstImage->alt_text ?? $product->title }}">
                                @else
                                    <div class="thumb-placeholder" aria-hidden="true"></div>
                                @endif
                            </td>
                            <td>
                                <a class="edit-link" href="{{ url("/admin/products/{$product->id}/edit") }}">{{ $product->title }}</a>
                            </td>
                            <td>
                                <span class="status {{ $product->status === 'active' ? 'active' : '' }}">
                                    {{ ucfirst($product->status) }}
                                </span>
                            </td>
                            <td>{{ $totalStock }} in stock</td>
                            <td>{{ $product->variants->count() }}</td>
                            <td>
                                @if ($minPrice !== null && $maxPrice !== null && $minPrice !== $maxPrice)
                                    IDR {{ number_format($minPrice) }} - {{ number_format($maxPrice) }}
                                @elseif ($minPrice !== null)
                                    IDR {{ number_format($minPrice) }}
                                @else
                                    IDR 0
                                @endif
                            </td>
                            <td>{{ $product->updated_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</main>
</body>
</html>
