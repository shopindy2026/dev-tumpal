<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Address label - {{ $order->order_number }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #0f172a; background: #fff; }
        .sheet { max-width: 720px; margin: 0 auto; padding: 28px; }
        .toolbar { display: flex; gap: 12px; margin-bottom: 20px; }
        .toolbar a { display: inline-flex; align-items: center; justify-content: center; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 14px; color: #0f172a; text-decoration: none; font-weight: 600; }
        .label { border: 2px solid #0f172a; border-radius: 20px; padding: 24px; min-height: 320px; display: grid; gap: 18px; }
        h1, h2, p { margin: 0; }
        h1 { font-size: 22px; line-height: 1.15; }
        h2 { font-size: 15px; text-transform: uppercase; letter-spacing: .1em; color: #475569; }
        .muted { color: #475569; font-size: 14px; }
        .address { display: grid; gap: 8px; font-size: 18px; line-height: 1.45; }
        .meta { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; font-size: 14px; color: #475569; }
        .meta strong { color: #0f172a; }
        @media print {
            .toolbar { display: none; }
            .sheet { padding: 0; }
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="toolbar">
            <a href="javascript:window.print()">Print</a>
            <a href="{{ url('/admin/orders/'.$order->id) }}">Back to order</a>
        </div>

        <div class="label">
            <div class="meta">
                <div>
                    <h2>Address label</h2>
                    <h1>{{ $store->name }}</h1>
                </div>
                <div style="text-align: right;">
                    <p><strong>Order:</strong> {{ $order->order_number }}</p>
                    <p><strong>Date:</strong> {{ $order->created_at->format('Y-m-d H:i') }}</p>
                </div>
            </div>

            @if ($order->shippingAddress)
                <div class="address">
                    <p><strong>{{ $order->shippingAddress->recipient_name }}</strong></p>
                    <p>{{ $order->shippingAddress->phone }}</p>
                    <p>{{ $order->shippingAddress->address_line1 }}</p>
                    @if ($order->shippingAddress->address_line2)
                        <p>{{ $order->shippingAddress->address_line2 }}</p>
                    @endif
                    <p>{{ $order->shippingAddress->subdistrict_name ?: 'Subdistrict unavailable' }}, {{ $order->shippingAddress->district_name ?: 'District unavailable' }}, {{ $order->shippingAddress->city_name ?: 'City '.$order->shippingAddress->city_id }}, {{ $order->shippingAddress->province_name ?: 'Province '.$order->shippingAddress->province_id }} @if($order->shippingAddress->postal_code) {{ $order->shippingAddress->postal_code }} @endif</p>
                </div>
            @else
                <p class="muted">Shipping address snapshot unavailable.</p>
            @endif

            <div class="meta">
                <p><strong>Sender:</strong> {{ $store->name }}</p>
                <p><strong>Reference:</strong> {{ $order->order_number }}</p>
            </div>
        </div>
    </div>
</body>
</html>
