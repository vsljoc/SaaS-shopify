<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Order {{ $order->order_number }} · {{ $content['brand_name'] }}</title>
    <style>
        :root{--canvas:{{ $template['theme']['canvas'] }};--ink:{{ $template['theme']['ink'] }};--accent:{{ $template['theme']['accent'] }};--surface:{{ $template['theme']['surface'] }}}
        *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font:16px/1.6 system-ui,sans-serif}
        a{color:var(--accent)}.wrap{width:min(100% - 32px,900px);margin:0 auto}
        header{padding:20px 0;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid color-mix(in srgb,var(--ink) 15%,transparent)}
        .brand{font-weight:700;font-size:20px;text-decoration:none;color:var(--ink)}
        nav{display:flex;gap:16px;font-size:14px;font-weight:600}nav a{text-decoration:none}
        main{padding:40px 0}
        h1{font-size:24px;margin:0 0 4px}
        .order-meta{font-size:14px;opacity:.7;margin-bottom:24px}
        .badge{display:inline-block;padding:3px 10px;border-radius:12px;font-size:12px;font-weight:700;text-transform:uppercase}
        .badge-pending{background:#fff3e0;color:#e65100}.badge-confirmed{background:#e8f5e9;color:#2e7d32}
        .badge-shipped{background:#e3f2fd;color:#1565c0}.badge-delivered{background:#e8f5e9;color:#1b5e20}
        .badge-cancelled{background:#fce4ec;color:#c62828}.badge-processing{background:#f3e5f5;color:#6a1b9a}
        .badge-out_for_delivery{background:#e3f2fd;color:#0d47a1}
        .grid{display:grid;grid-template-columns:1.2fr .8fr;gap:30px}
        .section{background:var(--surface);padding:24px;border-radius:8px;margin-bottom:20px}
        .section h2{font-size:16px;margin:0 0 16px;text-transform:uppercase;letter-spacing:.08em;font-size:12px;font-weight:700}
        .item{display:grid;grid-template-columns:60px 1fr auto;gap:12px;padding:10px 0;border-bottom:1px solid color-mix(in srgb,var(--ink) 8%,transparent);align-items:center}
        .item:last-child{border:none}
        .item-img{width:60px;height:60px;background:color-mix(in srgb,var(--accent) 10%,var(--surface));border-radius:6px;overflow:hidden;display:grid;place-items:center}
        .item-img img{width:100%;height:100%;object-fit:cover}
        .item-img span{font:700 24px system-ui;color:var(--accent)}
        .item-name{font-weight:600;font-size:14px;margin-bottom:2px}
        .item-detail{font-size:13px;opacity:.7}
        .item-total{font-weight:700;font-size:14px}
        .total-row{display:flex;justify-content:space-between;padding:6px 0;font-size:14px}
        .total-row.final{font-weight:700;font-size:17px;border-top:2px solid var(--ink);margin-top:8px;padding-top:12px}
        .timeline{position:relative;padding-left:28px}
        .timeline::before{content:'';position:absolute;left:8px;top:6px;bottom:6px;width:2px;background:color-mix(in srgb,var(--ink) 15%,transparent)}
        .tl-entry{position:relative;padding-bottom:18px}
        .tl-entry:last-child{padding-bottom:0}
        .tl-dot{position:absolute;left:-23px;top:5px;width:12px;height:12px;border-radius:50%;background:var(--accent);border:2px solid var(--canvas)}
        .tl-entry:not(:first-child) .tl-dot{background:color-mix(in srgb,var(--ink) 30%,transparent)}
        .tl-status{font-weight:700;font-size:14px;text-transform:capitalize}
        .tl-note{font-size:13px;opacity:.7}
        .tl-time{font-size:12px;opacity:.5}
        .addr{font-size:14px;line-height:1.7}
        .success{background:#e8f5e9;color:#2e7d32;padding:10px 14px;border-radius:6px;font-size:14px;margin-bottom:18px}
        .review-form{margin-top:12px;padding-top:12px;border-top:1px solid color-mix(in srgb,var(--ink) 10%,transparent)}
        .review-form h3{font-size:14px;margin:0 0 8px}
        .stars{display:flex;gap:4px;margin-bottom:8px}
        .stars label{cursor:pointer;font-size:24px;color:color-mix(in srgb,var(--ink) 25%,transparent)}
        .stars input{display:none}
        .stars input:checked~label,.stars label:hover,.stars label:hover~label{color:var(--accent)}
        .review-input{width:100%;padding:8px 10px;border:1px solid color-mix(in srgb,var(--ink) 20%,transparent);border-radius:4px;font:14px system-ui;margin-bottom:8px;background:var(--canvas);color:var(--ink)}
        .review-btn{padding:6px 16px;background:var(--accent);color:#fff;border:none;border-radius:4px;font:600 13px system-ui;cursor:pointer}
        footer{padding:20px 0;text-align:center;font-size:13px;opacity:.6;border-top:1px solid color-mix(in srgb,var(--ink) 10%,transparent);margin-top:40px}
        @media(max-width:700px){.grid{grid-template-columns:1fr}}
    </style>
</head>
<body>
    <header class="wrap">
        <a class="brand" href="/">{{ $content['brand_name'] }}</a>
        <nav><a href="{{ route('storefront.orders') }}">My orders</a><a href="{{ route('storefront.account') }}">Account</a></nav>
    </header>
    <main class="wrap">
        @if(session('success'))<div class="success">{{ session('success') }}</div>@endif
        <h1>Order {{ $order->order_number }}</h1>
        <p class="order-meta">Placed {{ $order->created_at->format('d M Y, h:i A') }} · <span class="badge badge-{{ $order->status }}">{{ str_replace('_', ' ', $order->status) }}</span></p>

        <div class="grid">
            <div>
                <div class="section">
                    <h2>Items</h2>
                    @foreach($order->items as $item)
                        <div class="item">
                            <div class="item-img">
                                @if($item->product_image_path)<img src="{{ global_asset('storage/'.$item->product_image_path) }}" alt="">@else<span>{{ mb_strtoupper(mb_substr($item->product_name, 0, 1)) }}</span>@endif
                            </div>
                            <div>
                                <div class="item-name">{{ $item->product_name }}</div>
                                <div class="item-detail">Qty: {{ $item->quantity }} × ₹{{ number_format($item->unit_price_minor / 100, 2) }}</div>
                            </div>
                            <div class="item-total">₹{{ number_format($item->line_total_minor / 100, 2) }}</div>
                        </div>
                        @if(in_array($order->status, ['delivered','returned']) && $item->product_id)
                            @php($hasReview = \App\Models\Tenant\Review::where('product_id', $item->product_id)->where('customer_id', $customer->id)->exists())
                            @unless($hasReview)
                                <div class="review-form">
                                    <h3>Rate this product</h3>
                                    <form method="POST" action="{{ route('storefront.order.review', $order->order_number) }}">
                                        @csrf
                                        <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                                        <div class="stars" style="direction:rtl;justify-content:flex-end">
                                            @for($i = 5; $i >= 1; $i--)
                                                <input type="radio" name="rating" value="{{ $i }}" id="star{{ $item->id }}_{{ $i }}" {{ $i === 5 ? 'checked' : '' }}>
                                                <label for="star{{ $item->id }}_{{ $i }}">★</label>
                                            @endfor
                                        </div>
                                        <input class="review-input" type="text" name="title" placeholder="Review title (optional)">
                                        <textarea class="review-input" name="body" rows="2" placeholder="Write your review..."></textarea>
                                        <button class="review-btn" type="submit">Submit review</button>
                                    </form>
                                </div>
                            @endunless
                        @endif
                    @endforeach
                    <div class="total-row"><span>Subtotal</span><span>₹{{ number_format($order->subtotal_minor / 100, 2) }}</span></div>
                    @if($order->shipping_minor > 0)<div class="total-row"><span>Shipping</span><span>₹{{ number_format($order->shipping_minor / 100, 2) }}</span></div>@endif
                    @if($order->tax_minor > 0)<div class="total-row"><span>Tax</span><span>₹{{ number_format($order->tax_minor / 100, 2) }}</span></div>@endif
                    <div class="total-row final"><span>Total</span><span>₹{{ number_format($order->total_minor / 100, 2) }}</span></div>
                </div>

                <div class="section">
                    <h2>Shipping address</h2>
                    <div class="addr">
                        {{ $order->shipping_name }}<br>
                        {{ $order->shipping_address }}<br>
                        {{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}<br>
                        @if($order->shipping_phone)Phone: {{ $order->shipping_phone }}@endif
                    </div>
                </div>
            </div>
            <div>
                <div class="section">
                    <h2>Payment</h2>
                    <p style="font-size:14px;margin:0">{{ $order->payment_method === 'cod' ? 'Cash on delivery' : 'Online payment' }}<br><strong>{{ ucfirst(str_replace('_', ' ', $order->payment_status)) }}</strong></p>
                    @if($order->payment_reference)<p style="font-size:12px;opacity:.5;margin:8px 0 0">Ref: {{ $order->payment_reference }}</p>@endif
                </div>
                <div class="section">
                    <h2>Delivery timeline</h2>
                    <div class="timeline">
                        @foreach($order->statusHistory as $entry)
                            <div class="tl-entry">
                                <div class="tl-dot"></div>
                                <div class="tl-status">{{ str_replace('_', ' ', $entry->status) }}</div>
                                @if($entry->note)<div class="tl-note">{{ $entry->note }}</div>@endif
                                <div class="tl-time">{{ $entry->created_at->format('d M Y, h:i A') }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </main>
    <footer class="wrap">&copy; {{ date('Y') }} {{ $content['brand_name'] }}</footer>
</body>
</html>
