<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
    <div class="max-w-4xl mx-auto mt-10">
        <div class="bg-blue-600 text-white p-6 rounded-t-lg shadow-md">
            <h1 class="text-2xl font-bold">Store Owner Dashboard</h1>
            <p>Welcome, {{ auth()->user()->name }}! | Active Plan: <span class="uppercase font-bold">{{ auth()->user()->plan ?? 'None' }}</span></p>
        </div>
        <div class="bg-white p-6 rounded-b-lg shadow-md">
            <h2 class="text-xl font-semibold mb-4">Your Store</h2>
            <ul class="list-disc pl-5">
                <li><a href="{{ route('admin.setup') }}" class="text-blue-600 underline">Setup / Edit Website</a></li>
                <li>Manage Products & Orders</li>
                <li>View Store Traffic</li>
            </ul>
            <form method="POST" action="{{ route('logout') }}" class="mt-6">
                @csrf
                <button type="submit" class="bg-blue-800 text-white px-4 py-2 rounded">Log Out</button>
            </form>
        </div>
    </div>
</body>
</html>