<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title','Your App Name')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    @stack('css')
</head>
<body>
 
    @yield('content')
  
</body>
@stack('js')
</html>
