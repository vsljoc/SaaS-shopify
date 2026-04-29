<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
    <div class="max-w-4xl mx-auto mt-10">
        <div class="bg-red-600 text-white p-6 rounded-t-lg shadow-md">
            <h1 class="text-2xl font-bold">Super Admin Control Panel</h1>
            <p>Welcome, {{ auth()->user()->name }}!</p>
        </div>
        <div class="bg-white p-6 rounded-b-lg shadow-md">
            <h2 class="text-xl font-semibold mb-4">Platform Overview</h2>
            <ul class="list-disc pl-5">
                <li>Manage All Users</li>
                <li>Manage Subscription Plans</li>
                <li>View Platform Revenue</li>
            </ul>
            <form method="POST" action="{{ route('logout') }}" class="mt-6">
                @csrf
                <button type="submit" class="bg-red-800 text-white px-4 py-2 rounded">Log Out</button>
            </form>
        </div>
    </div>
</body>
</html>