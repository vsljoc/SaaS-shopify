{{-- Account section navigation (design/notes/ACCOUNT.md §3). $current: account | orders | addresses | settings --}}
@php
    $current = $current ?? 'account';
    $accountLinks = [
        'account' => ['storefront.account', 'Overview'],
        'orders' => ['storefront.orders', 'Orders'],
        'addresses' => ['storefront.addresses', 'Addresses'],
        'settings' => ['storefront.settings', 'Settings'],
    ];
@endphp
<nav class="sf-account__nav sfc-account-nav" aria-label="Account">
    @foreach ($accountLinks as $key => [$routeName, $text])
        @if (Route::has($routeName))
            <a href="{{ route($routeName) }}" @if ($current === $key) aria-current="page" @endif>{{ $text }}</a>
        @endif
    @endforeach
    <form method="POST" action="{{ route('storefront.logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
</nav>
