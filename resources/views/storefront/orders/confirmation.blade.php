<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Order confirmed · {{ $content['brand_name'] }}</title>
    <style>
        :root{--canvas:{{ $template['theme']['canvas'] }};--ink:{{ $template['theme']['ink'] }};--accent:{{ $template['theme']['accent'] }};--surface:{{ $template['theme']['surface'] }}}
        *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font:16px/1.6 system-ui,sans-serif;min-height:100vh;display:flex;flex-direction:column}
        a{color:var(--accent)}.wrap{width:min(100% - 32px,700px);margin:0 auto}
        header{padding:20px 0;text-align:center;border-bottom:1px solid color-mix(in srgb,var(--ink) 15%,transparent)}
        .brand{font-weight:700;font-size:20px;text-decoration:none;color:var(--ink)}
        main{flex:1;padding:60px 0;text-align:center}
        .check{width:64px;height:64px;background:var(--accent);border-radius:50%;display:inline-grid;place-items:center;color:#fff;font-size:32px;margin-bottom:20px}
        h1{font-size:28px;margin:0 0 8px}
        .order-num{font-size:18px;font-weight:700;color:var(--accent);margin:12px 0}
        .details{background:var(--surface);padding:28px;border-radius:8px;text-align:left;margin:30px 0}
        .detail-row{display:flex;justify-content:space-between;padding:6px 0;font-size:14px}
        .detail-row.total{font-weight:700;font-size:16px;border-top:1px solid color-mix(in srgb,var(--ink) 15%,transparent);margin-top:8px;padding-top:12px}
        .actions{display:flex;gap:12px;justify-content:center;margin-top:28px;flex-wrap:wrap}
        .btn{display:inline-flex;align-items:center;min-height:44px;padding:10px 24px;border-radius:6px;font:600 15px system-ui;text-decoration:none;cursor:pointer;border:0}
        .btn-primary{background:var(--accent);color:#fff}.btn-outline{background:transparent;color:var(--accent);border:2px solid var(--accent)}
        footer{padding:20px 0;text-align:center;font-size:13px;opacity:.6;border-top:1px solid color-mix(in srgb,var(--ink) 10%,transparent)}
    </style>
</head>
<body>
    <header><a class="brand" href="/">{{ $content['brand_name'] }}</a></header>
    <main class="wrap">
        <div class="check">✓</div>
        <h1>Order placed!</h1>
        <p>Thank you for your purchase.</p>
        <p class="order-num">{{ $order->order_number }}</p>
        <div class="details">
            <div class="detail-row"><span>Status</span><span>{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span></div>
            <div class="detail-row"><span>Payment</span><span>{{ $order->payment_method === 'cod' ? 'Cash on delivery' : 'Paid online' }} — {{ ucfirst(str_replace('_', ' ', $order->payment_status)) }}</span></div>
            @foreach($order->items as $item)
                <div class="detail-row"><span>{{ $item->product_name }} × {{ $item->quantity }}</span><span>₹{{ number_format($item->line_total_minor / 100, 2) }}</span></div>
            @endforeach
            <div class="detail-row total"><span>Total</span><span>₹{{ number_format($order->total_minor / 100, 2) }}</span></div>
        </div>
        <div class="actions">
            <a class="btn btn-primary" href="{{ route('storefront.order.show', $order->order_number) }}">Track order</a>
            <a class="btn btn-outline" href="/">Continue shopping</a>
        </div>
    </main>
    <footer>&copy; {{ date('Y') }} {{ $content['brand_name'] }}</footer>
</body>
</html>
