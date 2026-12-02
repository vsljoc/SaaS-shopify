<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Create account · {{ $content['brand_name'] }}</title>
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
        input[type=text],input[type=email],input[type=password],input[type=tel]{width:100%;padding:10px 14px;border:1px solid color-mix(in srgb,var(--ink) 25%,transparent);border-radius:6px;font:inherit;background:var(--canvas);color:var(--ink);margin-bottom:18px}
        input:focus{outline:2px solid var(--accent);outline-offset:1px;border-color:var(--accent)}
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
                <h1>Create account</h1>
                <p class="sub">Join {{ $content['brand_name'] }} to shop and track orders</p>
                @if ($errors->any())
                    <div class="error">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif
                <form method="POST" action="{{ route('storefront.register') }}">
                    @csrf
                    <label for="name">Full name</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus>
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required>
                    <label for="phone">Phone <span style="font-weight:400;opacity:.6">(optional)</span></label>
                    <input id="phone" type="tel" name="phone" value="{{ old('phone') }}">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" required>
                    <label for="password_confirmation">Confirm password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required>
                    <button class="btn" type="submit">Create account</button>
                </form>
                <p class="link">Already have an account? <a href="{{ route('storefront.login') }}">Sign in</a></p>
            </div>
        </div>
    </main>
    <footer>&copy; {{ date('Y') }} {{ $content['brand_name'] }}</footer>
</body>
</html>
