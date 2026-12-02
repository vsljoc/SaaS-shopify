<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>My orders · {{ $content['brand_name'] }}</title>
    <style>
        :root{--canvas:{{ $template['theme']['canvas'] }};--ink:{{ $template['theme']['ink'] }};--accent:{{ $template['theme']['accent'] }};--surface:{{ $template['theme']['surface'] }}}
        *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font:16px/1.6 system-ui,sans-serif;min-height:100vh;display:flex;flex-direction:column}
        a{color:var(--accent)}.wrap{width:min(100% - 32px,900px);margin:0 auto}
        header{padding:20px 0;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid color-mix(in srgb,var(--ink) 15%,transparent)}
        .brand{font-weight:700;font-size:20px;text-decoration:none;color:var(--ink)}
        nav{display:flex;gap:16px;font-size:14px;font-weight:600}nav a{text-decoration:none}
        main{flex:1;padding:40px 0}h1{font-size:28px;margin:0 0 24px}
        .order-card{background:var(--surface);padding:20px;border-radius:8px;margin-bottom:16px;display:grid;grid-template-columns:1fr auto;gap:12px;align-items:center}
        .order-num{font-weight:700;font-size:16px;margin-bottom:4px}
        .order-meta{font-size:13px;opacity:.7}
        .badge{display:inline-block;padding:3px 10px;border-radius:12px;font-size:12px;font-weight:700;text-transform:uppercase}
        .badge-pending{background:#fff3e0;color:#e65100}.badge-confirmed{background:#e8f5e9;color:#2e7d32}
        .badge-shipped{background:#e3f2fd;color:#1565c0}.badge-delivered{background:#e8f5e9;color:#1b5e20}
        .badge-cancelled{background:#fce4ec;color:#c62828}.badge-processing{background:#f3e5f5;color:#6a1b9a}
        .empty{text-align:center;padding:60px 0;opacity:.6}
        .btn-outline{display:inline-flex;align-items:center;padding:8px 18px;border:2px solid var(--accent);color:var(--accent);border-radius:6px;text-decoration:none;font:600 14px system-ui}
        footer{padding:20px 0;text-align:center;font-size:13px;opacity:.6;border-top:1px solid color-mix(in srgb,var(--ink) 10%,transparent)}
        @media(max-width:600px){.order-card{grid-template-columns:1fr}}
    </style>
</head>
<body>
    <header class="wrap">
        <a class="brand" href="/">{{ $content['brand_name'] }}</a>
        <nav><a href="/">Shop</a><a href="{{ route('storefront.account') }}">Account</a></nav>
    </header>
    <main class="wrap">
        <h1>My orders</h1>
        @forelse($orders as $order)
            <a href="{{ route('storefront.order.show', $order->order_number) }}" style="text-decoration:none;color:inherit">
                <div class="order-card">
                    <div>
                        <div class="order-num">{{ $order->order_number }}</div>
                        <div class="order-meta">{{ $order->created_at->format('d M Y, h:i A') }} · ₹{{ number_format($order->total_minor / 100, 2) }} · {{ $order->items()->count() }} item(s)</div>
                    </div>
                    <span class="badge badge-{{ $order->status }}">{{ str_replace('_', ' ', $order->status) }}</span>
                </div>
            </a>
        @empty
            <div class="empty">
                <p>No orders yet</p>
                <a class="btn-outline" href="/">Start shopping</a>
            </div>
        @endforelse
        {{ $orders->links() }}
    </main>
    <footer class="wrap">&copy; {{ date('Y') }} {{ $content['brand_name'] }}</footer>
</body>
</html>
