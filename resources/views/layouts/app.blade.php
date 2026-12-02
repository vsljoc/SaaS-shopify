<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title','Your sites') · Studio</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
      :root{color-scheme:light}*{box-sizing:border-box}body{margin:0;background:#f5f3ef;color:#172923;font-family:Inter,ui-sans-serif,system-ui,sans-serif}a{text-underline-offset:3px}button,input,textarea,select{font:inherit}button{cursor:pointer}:focus-visible{outline:3px solid #ad6e28;outline-offset:3px}::selection{background:#d6e8db;color:#123d2c}.studio-shell{max-width:1200px;margin:auto;padding:28px 28px 80px}.studio-nav{display:flex;align-items:center;justify-content:space-between;gap:24px;padding:8px 0 28px;border-bottom:1px solid #d7ded7}.studio-logo{font-size:24px;font-weight:800;letter-spacing:-.04em;color:#173e2f;text-decoration:none}.studio-links{display:flex;align-items:center;gap:22px;flex-wrap:wrap}.studio-links a{font-size:14px;color:#325247;text-decoration:none;font-weight:600}.studio-button{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:11px 20px;border:0;border-radius:8px;background:#145b42;color:#fff!important;text-decoration:none;font-weight:700}.studio-button:hover{background:#0d4833}.studio-button.secondary{background:#fff;color:#145b42!important;border:1px solid #a8beb0}.studio-muted{color:#52665c}.studio-input{width:100%;border:1px solid #aabbb0;border-radius:8px;background:#fff;padding:12px 14px;min-height:46px}.studio-input:focus{border-color:#145b42;outline:2px solid #a2c8b5}.studio-card{background:#fff;border:1px solid #e1e7e0;border-radius:14px}.studio-label{display:block;font-weight:650;margin-bottom:8px}.studio-error{color:#a52222;font-size:14px;margin-top:6px}.studio-step{color:#426454;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}@media(max-width:650px){.studio-shell{padding:18px 18px 50px}.studio-nav{align-items:flex-start}.studio-links{gap:12px}}
    </style>
    @stack('css')
</head>
<body>

    @yield('content')

</body>
@stack('js')
</html>
