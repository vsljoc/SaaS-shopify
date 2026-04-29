<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guest Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
    <div class="max-w-4xl mx-auto mt-10">
        <div class="bg-green-600 text-white p-6 rounded-t-lg shadow-md">
            <h1 class="text-2xl font-bold">User Dashboard</h1>
            <p>Welcome, {{ auth()->user()->name }}!</p>
        </div>
        <div class="bg-white p-6 rounded-b-lg shadow-md">
            <h2 class="text-xl font-semibold mb-4">Your Account</h2>
            <p class="mb-4">You are currently logged in as a normal user. You can browse stores and make purchases.</p>
            <div class="bg-gray-50 p-4 border rounded mb-4">
                <strong>Want to build your own store?</strong>
                <br>
                <button class="bg-green-600 text-white px-4 py-2 rounded mt-2">Upgrade Plan</button>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="bg-green-800 text-white px-4 py-2 rounded">Log Out</button>
            </form>
        </div>
    </div>
</body>
</html>