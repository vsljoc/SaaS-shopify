<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>My account · {{ $content['brand_name'] }}</title>
    <style>
        :root{--canvas:{{ $template['theme']['canvas'] }};--ink:{{ $template['theme']['ink'] }};--accent:{{ $template['theme']['accent'] }};--surface:{{ $template['theme']['surface'] }}}
        *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font:16px/1.6 system-ui,sans-serif}
        a{color:var(--accent)}a:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
        .wrap{width:min(100% - 32px,900px);margin:0 auto}
        header{padding:20px 0;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid color-mix(in srgb,var(--ink) 15%,transparent)}
        .brand{font-weight:700;font-size:20px;text-decoration:none;color:var(--ink)}
        nav{display:flex;gap:16px;align-items:center;font-size:14px}
        nav a{text-decoration:none;font-weight:600}
        main{padding:40px 0}
        h1{font-size:28px;margin:0 0 8px}
        .greeting{opacity:.7;margin:0 0 32px}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:20px}
        .tile{background:var(--surface);padding:28px;border-radius:8px}
        .tile h2{font-size:18px;margin:0 0 12px}
        .tile p{margin:0 0 16px;font-size:14px;opacity:.7}
        .tile a.action{display:inline-flex;align-items:center;gap:4px;font-size:14px;font-weight:600;text-decoration:none}
        .tile a.action:hover{text-decoration:underline}
        .info{font-size:14px;margin:0 0 6px}
        .info strong{font-weight:600}
        .logout-form{display:inline}
        .logout-btn{background:none;border:none;color:var(--accent);cursor:pointer;font:600 14px system-ui,sans-serif;padding:0}
        .logout-btn:hover{text-decoration:underline}
        footer{padding:20px 0;text-align:center;font-size:13px;opacity:.6;border-top:1px solid color-mix(in srgb,var(--ink) 10%,transparent);margin-top:60px}
    </style>
</head>
<body>
    <header class="wrap">
        <a class="brand" href="/">{{ $content['brand_name'] }}</a>
        <nav>
            <a href="/">Shop</a>
            <form class="logout-form" method="POST" action="{{ route('storefront.logout') }}">@csrf<button class="logout-btn" type="submit">Sign out</button></form>
        </nav>
    </header>
    <main class="wrap">
        <h1>My account</h1>
        <p class="greeting">Welcome, {{ $customer->name }}</p>
        <div class="grid">
            <div class="tile">
                <h2>Profile</h2>
                <p class="info"><strong>Name:</strong> {{ $customer->name }}</p>
                <p class="info"><strong>Email:</strong> {{ $customer->email }}</p>
                @if($customer->phone)<p class="info"><strong>Phone:</strong> {{ $customer->phone }}</p>@endif
                <p class="info"><strong>Member since:</strong> {{ $customer->created_at->format('M Y') }}</p>
            </div>
            <div class="tile">
                <h2>Orders</h2>
                <a class="action" href="{{ route('storefront.orders') }}">View all orders <span aria-hidden="true">↗</span></a>
            </div>
            <div class="tile">
                <h2>Addresses</h2>
                @php($addr = $customer->defaultAddress())
                @if($addr)
                    <p class="info">{{ $addr->line_1 }}@if($addr->line_2), {{ $addr->line_2 }}@endif</p>
                    <p class="info">{{ $addr->city }}, {{ $addr->state }} {{ $addr->postal_code }}</p>
                @else
                    <p>No saved addresses yet. Add one at checkout.</p>
                @endif
            </div>
        </div>
    </main>
    <footer class="wrap">&copy; {{ date('Y') }} {{ $content['brand_name'] }}</footer>
</body>
</html>
