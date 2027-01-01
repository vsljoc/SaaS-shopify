{{-- Sends the browser on to a payment page that wants a form. Needs $form {action, fields} and $to (its name). --}}
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Going to {{ $to }}…</title>
<style>body{font:16px/1.5 system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;color:#0e1822;background:#fff}form{text-align:center;padding:24px}button{font:inherit;font-weight:600;min-height:44px;padding:10px 20px;border:0;border-radius:8px;background:#0e1822;color:#fff;cursor:pointer}</style></head>
<body>
<form id="away" method="POST" action="{{ $form['action'] }}">
    @foreach ($form['fields'] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
    <p>You go to {{ $to }} to pay, then come back here.</p>
    <button type="submit">Go to {{ $to }}</button>
</form>
<script>document.getElementById('away').submit();</script>
</body>
</html>
