@php
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Packing slip - {{ $order->order_number }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #0f172a; background: #fff; }
        .sheet { max-width: 920px; margin: 0 auto; padding: 28px; }
        .toolbar { display: flex; gap: 12px; margin-bottom: 20px; }
        .toolbar a { display: inline-flex; align-items: center; justify-content: center; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 14px; color: #0f172a; text-decoration: none; font-weight: 600; }
        .card { border: 1px solid #e2e8f0; border-radius: 16px; padding: 18px; margin-bottom: 16px; }
        .heading { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; }
        h1, h2, p { margin: 0; }
        h1 { font-size: 28px; line-height: 1.1; }
        h2 { font-size: 16px; margin-bottom: 10px; }
        .muted { color: #475569; font-size: 14px; }
        .grid { display: grid; gap: 14px; }
        .grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .meta { font-size: 13px; color: #475569; }
        .meta strong { color: #0f172a; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; }
        .right { text-align: right; }
        @media print {
            .toolbar { display: none; }
            .sheet { padding: 0; }
            .card { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="toolbar">
            <a href="javascript:window.print()">Print</a>
            <a href="{{ url('/admin/orders/'.$order->id) }}">Back to order</a>
        </div>

        <div class="card heading">
            <div>
                <p class="muted" style="text-transform: uppercase; letter-spacing: .14em; font-weight: 700;">Packing slip</p>
                <h1>{{ $store->name }}</h1>
                <p class="muted" style="margin-top: 8px;">Internal merchant packing document for a single-shipment order.</p>
            </div>
            <div class="meta" style="text-align: right;">
                <p><strong>Order:</strong> {{ $order->order_number }}</p>
                <p><strong>Date:</strong> {{ $order->created_at->format('Y-m-d H:i') }}</p>
                <p><strong>Fulfillment:</strong> {{ $order->fulfillmentStatusLabel() }}</p>
            </div>
        </div>

        <div class="grid grid-2">
            <div class="card">
                <h2>Recipient</h2>
                @if ($order->shippingAddress)
                    <div class="grid" style="gap: 6px;">
                        <p class="meta"><strong>{{ $order->shippingAddress->recipient_name }}</strong></p>
                        <p class="meta">{{ $order->shippingAddress->phone }}</p>
                        <p class="meta">{{ $order->shippingAddress->address_line1 }}</p>
                        @if ($order->shippingAddress->address_line2)
                            <p class="meta">{{ $order->shippingAddress->address_line2 }}</p>
                        @endif
                        <p class="meta">{{ $order->shippingAddress->subdistrict_name ?: 'Subdistrict unavailable' }}, {{ $order->shippingAddress->district_name ?: 'District unavailable' }}, {{ $order->shippingAddress->city_name ?: 'City '.$order->shippingAddress->city_id }}, {{ $order->shippingAddress->province_name ?: 'Province '.$order->shippingAddress->province_id }} @if($order->shippingAddress->postal_code) {{ $order->shippingAddress->postal_code }} @endif</p>
                    </div>
                @else
                    <p class="meta">Shipping address snapshot unavailable.</p>
                @endif
            </div>

            <div class="card">
                <h2>Shipping method</h2>
                @if ($order->shippingLine)
                    <div class="grid" style="gap: 6px;">
                        <p class="meta"><strong>{{ $order->shippingLine->displayServiceSummary() ?: 'Shipping service unavailable' }}</strong></p>
                        @if ($order->shippingLine->etd_text)
                            <p class="meta">ETA {{ $order->shippingLine->etd_text }}</p>
                        @endif
                        <p class="meta">Shipping amount {{ $money($order->shippingLine->cost_amount) }}</p>
                    </div>
                @else
                    <p class="meta">No shipping method snapshot is available.</p>
                @endif
            </div>
        </div>

        <div class="card">
            <h2>Order items</h2>
            <table>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>SKU</th>
                        <th class="right">Qty</th>
                        <th class="right">Unit</th>
                        <th class="right">Line total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td>
                                <div class="grid" style="gap: 4px;">
                                    <strong>{{ $item->title_snapshot }}</strong>
                                    @if ($item->variant_snapshot)
                                        <span class="meta">{{ $item->variant_snapshot }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="meta">{{ $item->variant?->sku ?: 'N/A' }}</td>
                            <td class="right">{{ $item->quantity }}</td>
                            <td class="right">{{ $money($item->unit_price_amount) }}</td>
                            <td class="right">{{ $money($item->line_subtotal_amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
