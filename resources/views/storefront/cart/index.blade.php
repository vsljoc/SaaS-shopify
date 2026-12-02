<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Cart · {{ $content['brand_name'] }}</title>
    <style>
        :root{--canvas:{{ $template['theme']['canvas'] }};--ink:{{ $template['theme']['ink'] }};--accent:{{ $template['theme']['accent'] }};--surface:{{ $template['theme']['surface'] }}}
        *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font:16px/1.6 system-ui,sans-serif;min-height:100vh;display:flex;flex-direction:column}
        a{color:var(--accent)}a:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
        .wrap{width:min(100% - 32px,900px);margin:0 auto}
        header{padding:20px 0;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid color-mix(in srgb,var(--ink) 15%,transparent)}
        .brand{font-weight:700;font-size:20px;text-decoration:none;color:var(--ink)}
        nav{display:flex;gap:16px;align-items:center;font-size:14px;font-weight:600}
        nav a{text-decoration:none}
        main{flex:1;padding:40px 0}
        h1{font-size:28px;margin:0 0 24px}
        .success{background:#e8f5e9;color:#2e7d32;padding:10px 14px;border-radius:6px;font-size:14px;margin-bottom:18px}
        .empty{text-align:center;padding:60px 0}
        .empty p{font-size:18px;opacity:.6;margin-bottom:20px}
        .item{display:grid;grid-template-columns:80px 1fr auto auto;gap:16px;align-items:center;padding:20px 0;border-bottom:1px solid color-mix(in srgb,var(--ink) 10%,transparent)}
        .item-img{width:80px;height:80px;background:var(--surface);display:grid;place-items:center;overflow:hidden;border-radius:6px}
        .item-img img{width:100%;height:100%;object-fit:cover}
        .item-img span{font:700 32px system-ui;color:var(--accent)}
        .item-name{font-weight:600;margin:0 0 4px}
        .item-price{font-size:14px;opacity:.7}
        .qty-form{display:flex;align-items:center;gap:8px}
        .qty-input{width:50px;padding:6px 8px;border:1px solid color-mix(in srgb,var(--ink) 25%,transparent);border-radius:4px;text-align:center;font:14px system-ui}
        .qty-btn{padding:4px 10px;background:var(--surface);border:1px solid color-mix(in srgb,var(--ink) 20%,transparent);border-radius:4px;cursor:pointer;font-size:13px}
        .qty-btn:hover{background:color-mix(in srgb,var(--accent) 15%,var(--surface))}
        .remove-form{display:inline}
        .remove-btn{background:none;border:none;color:#c00;cursor:pointer;font-size:13px;text-decoration:underline}
        .item-total{font-weight:700;min-width:90px;text-align:right}
        .summary{margin-top:24px;display:flex;justify-content:flex-end}
        .summary-box{background:var(--surface);padding:28px;border-radius:8px;min-width:280px}
        .summary-row{display:flex;justify-content:space-between;margin-bottom:10px;font-size:15px}
        .summary-row.total{font-size:20px;font-weight:700;border-top:2px solid var(--ink);padding-top:12px;margin-top:12px}
        .btn{display:inline-flex;align-items:center;justify-content:center;min-height:48px;background:var(--accent);color:#fff;text-decoration:none;padding:12px 28px;font:600 16px system-ui,sans-serif;border:0;border-radius:6px;cursor:pointer;width:100%;margin-top:16px}
        .btn:hover{opacity:.9}
        .btn-outline{background:transparent;color:var(--accent);border:2px solid var(--accent)}
        footer{padding:20px 0;text-align:center;font-size:13px;opacity:.6;border-top:1px solid color-mix(in srgb,var(--ink) 10%,transparent)}
        @media(max-width:600px){.item{grid-template-columns:60px 1fr;gap:12px}.item-img{width:60px;height:60px}.item-total{grid-column:span 2;text-align:left}}
    </style>
</head>
<body>
    <header class="wrap">
        <a class="brand" href="/">{{ $content['brand_name'] }}</a>
        <nav>
            <a href="/">Shop</a>
            @if(auth('storefront')->check())<a href="{{ route('storefront.account') }}">Account</a>@else<a href="{{ route('storefront.login') }}">Sign in</a>@endif
        </nav>
    </header>
    <main class="wrap">
        <h1>Shopping cart</h1>
        @if(session('success'))<div class="success">{{ session('success') }}</div>@endif
        @if($items->isEmpty())
            <div class="empty">
                <p>Your cart is empty</p>
                <a class="btn btn-outline" href="/" style="width:auto;display:inline-flex">Continue shopping</a>
            </div>
        @else
            @foreach($items as $item)
                <div class="item">
                    <div class="item-img">
                        @if($item->product && $item->product->image_path)
                            <img src="{{ global_asset('storage/'.$item->product->image_path) }}" alt="{{ $item->product->name ?? '' }}">
                        @else
                            <span>{{ mb_strtoupper(mb_substr($item->product->name ?? '?', 0, 1)) }}</span>
                        @endif
                    </div>
                    <div>
                        <p class="item-name">{{ $item->product->name ?? 'Product removed' }}</p>
                        <p class="item-price">₹{{ number_format($item->unit_price_minor / 100, 2) }} each</p>
                        <div class="qty-form">
                            <form method="POST" action="{{ route('storefront.cart.update', $item->id) }}" style="display:inline">
                                @csrf @method('PATCH')
                                <input type="hidden" name="quantity" value="{{ max(1, $item->quantity - 1) }}">
                                <button class="qty-btn" type="submit">−</button>
                            </form>
                            <span class="qty-input">{{ $item->quantity }}</span>
                            <form method="POST" action="{{ route('storefront.cart.update', $item->id) }}" style="display:inline">
                                @csrf @method('PATCH')
                                <input type="hidden" name="quantity" value="{{ $item->quantity + 1 }}">
                                <button class="qty-btn" type="submit">+</button>
                            </form>
                            <form class="remove-form" method="POST" action="{{ route('storefront.cart.remove', $item->id) }}">
                                @csrf @method('DELETE')
                                <button class="remove-btn" type="submit">Remove</button>
                            </form>
                        </div>
                    </div>
                    <div class="item-total">₹{{ number_format(($item->quantity * $item->unit_price_minor) / 100, 2) }}</div>
                </div>
            @endforeach
            <div class="summary">
                <div class="summary-box">
                    <div class="summary-row"><span>Subtotal ({{ $items->sum('quantity') }} items)</span><span>₹{{ number_format($cart->totalMinor() / 100, 2) }}</span></div>
                    <div class="summary-row"><span>Shipping</span><span>Calculated at checkout</span></div>
                    <div class="summary-row total"><span>Estimated total</span><span>₹{{ number_format($cart->totalMinor() / 100, 2) }}</span></div>
                    @if(auth('storefront')->check())
                        <a class="btn" href="{{ route('storefront.checkout') }}">Proceed to checkout</a>
                    @else
                        <a class="btn" href="{{ route('storefront.login') }}?redirect={{ urlencode(route('storefront.checkout')) }}">Sign in to checkout</a>
                    @endif
                    <a class="btn btn-outline" href="/" style="margin-top:10px">Continue shopping</a>
                </div>
            </div>
        @endif
    </main>
    <footer class="wrap">&copy; {{ date('Y') }} {{ $content['brand_name'] }}</footer>
</body>
</html>
