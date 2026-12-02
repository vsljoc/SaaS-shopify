<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Sign in · {{ $content['brand_name'] }}</title>
    <style>
        :root{--canvas:{{ $template['theme']['canvas'] }};--ink:{{ $template['theme']['ink'] }};--accent:{{ $template['theme']['accent'] }};--surface:{{ $template['theme']['surface'] }}}
        *{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font:16px/1.6 system-ui,sans-serif;min-height:100vh;display:flex;flex-direction:column}
        a{color:var(--accent)}a:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
        .wrap{width:min(100% - 32px,440px);margin:0 auto}
        header{padding:20px 0;text-align:center;border-bottom:1px solid color-mix(in srgb,var(--ink) 15%,transparent)}
        .brand{font-weight:700;font-size:20px;text-decoration:none;color:var(--ink)}
        main{flex:1;display:flex;align-items:center;padding:40px 0}
        .card{width:100%;background:var(--surface);padding:clamp(28px,5vw,48px);border-radius:8px}
        h1{font-size:24px;margin:0 0 8px;font-weight:700}
        .sub{margin:0 0 28px;opacity:.7;font-size:14px}
        label{display:block;font-size:14px;font-weight:600;margin-bottom:6px}
        input[type=email],input[type=password]{width:100%;padding:10px 14px;border:1px solid color-mix(in srgb,var(--ink) 25%,transparent);border-radius:6px;font:inherit;background:var(--canvas);color:var(--ink);margin-bottom:18px}
        input:focus{outline:2px solid var(--accent);outline-offset:1px;border-color:var(--accent)}
        .row{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}
        .row label{margin:0;display:flex;align-items:center;gap:6px;font-weight:400;font-size:13px}
        .btn{display:block;width:100%;padding:12px;background:var(--accent);color:#fff;border:0;border-radius:6px;font:600 16px system-ui,sans-serif;cursor:pointer}
        .btn:hover{opacity:.9}
        .error{background:#fee;color:#c00;padding:10px 14px;border-radius:6px;font-size:14px;margin-bottom:18px}
        .link{text-align:center;margin-top:24px;font-size:14px}
        footer{padding:20px 0;text-align:center;font-size:13px;opacity:.6;border-top:1px solid color-mix(in srgb,var(--ink) 10%,transparent)}
    </style>
</head>
<body>
    <header><a class="brand" href="/">{{ $content['brand_name'] }}</a></header>
    <main>
        <div class="wrap">
            <div class="card">
                <h1>Sign in</h1>
                <p class="sub">Welcome back to {{ $content['brand_name'] }}</p>
                @if ($errors->any())
                    <div class="error">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ route('storefront.login') }}">
                    @csrf
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" required>
                    <div class="row">
                        <label><input type="checkbox" name="remember" value="1"> Remember me</label>
                    </div>
                    <button class="btn" type="submit">Sign in</button>
                </form>
                <p class="link">Don't have an account? <a href="{{ route('storefront.register') }}">Create one</a></p>
            </div>
        </div>
    </main>
    <footer>&copy; {{ date('Y') }} {{ $content['brand_name'] }}</footer>
</body>
</html>
