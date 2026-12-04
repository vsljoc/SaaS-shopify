{{-- Account section navigation. $current: account | orders --}}
<nav class="sf-account__nav" aria-label="Account">
    <a href="{{ route('storefront.account') }}" @if ($current === 'account') aria-current="page" @endif>Overview</a>
    <a href="{{ route('storefront.orders') }}" @if ($current === 'orders') aria-current="page" @endif>Orders</a>
    <form method="POST" action="{{ route('storefront.logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
</nav>
