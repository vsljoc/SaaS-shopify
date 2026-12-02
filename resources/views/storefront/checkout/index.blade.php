<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Checkout · {{ $content['brand_name'] }}</title>
    <style>
        :root{--canvas:{{ $template['theme']['canvas'] }};--ink:{{ $template['theme']['ink'] }};--accent:{{ $template['theme']['accent'] }};--surface:{{ $template['theme']['surface'] }}}
        *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font:16px/1.6 system-ui,sans-serif}
        a{color:var(--accent)}.wrap{width:min(100% - 32px,960px);margin:0 auto}
        header{padding:20px 0;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid color-mix(in srgb,var(--ink) 15%,transparent)}
        .brand{font-weight:700;font-size:20px;text-decoration:none;color:var(--ink)}
        main{padding:40px 0;display:grid;grid-template-columns:1.2fr .8fr;gap:40px}
        h1{font-size:28px;margin:0 0 24px}h2{font-size:18px;margin:20px 0 12px}
        label{display:block;font-size:14px;font-weight:600;margin-bottom:6px}
        input[type=text],input[type=tel],textarea{width:100%;padding:10px 14px;border:1px solid color-mix(in srgb,var(--ink) 25%,transparent);border-radius:6px;font:inherit;background:var(--canvas);color:var(--ink);margin-bottom:16px}
        input:focus,textarea:focus{outline:2px solid var(--accent);outline-offset:1px}
        .row2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
        .radio-group{margin-bottom:20px}.radio-group label{display:flex;align-items:center;gap:8px;padding:12px 14px;background:var(--surface);border-radius:6px;margin-bottom:8px;cursor:pointer;font-weight:400;border:2px solid transparent}
        .radio-group input:checked+label,.radio-group label:has(input:checked){border-color:var(--accent)}
        .radio-group input[type=radio]{accent-color:var(--accent)}
        .radio-group .desc{font-size:13px;opacity:.6;margin-left:24px}
        .order-summary{background:var(--surface);padding:28px;border-radius:8px;position:sticky;top:20px}
        .os-item{display:flex;justify-content:space-between;padding:8px 0;font-size:14px;border-bottom:1px solid color-mix(in srgb,var(--ink) 8%,transparent)}
        .os-item .name{flex:1}
        .os-total{display:flex;justify-content:space-between;font-weight:700;font-size:18px;margin-top:12px;padding-top:12px;border-top:2px solid var(--ink)}
        .btn{display:block;width:100%;padding:14px;background:var(--accent);color:#fff;border:0;border-radius:6px;font:600 16px system-ui;cursor:pointer;margin-top:20px}
        .btn:hover{opacity:.9}
        .error{background:#fee;color:#c00;padding:10px 14px;border-radius:6px;font-size:14px;margin-bottom:18px}
        .save-addr{display:flex;align-items:center;gap:8px;font-size:14px;margin-bottom:16px}
        footer{padding:20px 0;text-align:center;font-size:13px;opacity:.6;border-top:1px solid color-mix(in srgb,var(--ink) 10%,transparent)}
        @media(max-width:700px){main{grid-template-columns:1fr}.order-summary{position:static}}
    </style>
</head>
<body>
    <header class="wrap"><a class="brand" href="/">{{ $content['brand_name'] }}</a><a href="{{ route('storefront.cart') }}">← Back to cart</a></header>
    <main class="wrap">
        <div>
            <h1>Checkout</h1>
            @if($errors->any())<div class="error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
            <form method="POST" action="{{ route('storefront.checkout.place') }}">
                @csrf
                <h2>Shipping address</h2>
                <label for="shipping_name">Full name</label>
                <input id="shipping_name" type="text" name="shipping_name" value="{{ old('shipping_name', $address->line_1 ?? $customer->name) }}" required>
                <label for="shipping_phone">Phone</label>
                <input id="shipping_phone" type="tel" name="shipping_phone" value="{{ old('shipping_phone', $customer->phone) }}" required>
                <label for="shipping_address">Address</label>
                <textarea id="shipping_address" name="shipping_address" rows="2" required>{{ old('shipping_address', $address->line_1 ?? '') }}</textarea>
                <div class="row2">
                    <div><label for="shipping_city">City</label><input id="shipping_city" type="text" name="shipping_city" value="{{ old('shipping_city', $address->city ?? '') }}" required></div>
                    <div><label for="shipping_state">State</label><input id="shipping_state" type="text" name="shipping_state" value="{{ old('shipping_state', $address->state ?? '') }}" required></div>
                </div>
                <label for="shipping_postal_code">PIN code</label>
                <input id="shipping_postal_code" type="text" name="shipping_postal_code" value="{{ old('shipping_postal_code', $address->postal_code ?? '') }}" required style="max-width:200px">
                <label class="save-addr"><input type="checkbox" name="save_address" value="1" checked> Save this address for next time</label>

                <h2>Payment method</h2>
                <div class="radio-group">
                    <label><input type="radio" name="payment_method" value="mock_gateway" checked> Pay online (test mode)</label>
                    <p class="desc">Simulated payment — no real charges</p>
                    <label><input type="radio" name="payment_method" value="cod"> Cash on delivery</label>
                    <p class="desc">Pay when your order arrives</p>
                </div>

                <label for="notes">Order notes <span style="font-weight:400;opacity:.6">(optional)</span></label>
                <textarea id="notes" name="notes" rows="2">{{ old('notes') }}</textarea>

                <button class="btn" type="submit">Place order · ₹{{ number_format($cart->totalMinor() / 100, 2) }}</button>
            </form>
        </div>
        <div>
            <div class="order-summary">
                <h2 style="margin-top:0">Order summary</h2>
                @foreach($items as $item)
                    <div class="os-item"><span class="name">{{ $item->product->name ?? 'Item' }} × {{ $item->quantity }}</span><span>₹{{ number_format(($item->quantity * $item->unit_price_minor) / 100, 2) }}</span></div>
                @endforeach
                <div class="os-total"><span>Total</span><span>₹{{ number_format($cart->totalMinor() / 100, 2) }}</span></div>
            </div>
        </div>
    </main>
    <footer class="wrap">&copy; {{ date('Y') }} {{ $content['brand_name'] }}</footer>
</body>
</html>
