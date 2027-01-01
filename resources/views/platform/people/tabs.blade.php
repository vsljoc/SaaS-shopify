<nav class="tabs" aria-label="Customers or sites" style="margin-bottom:16px">
    <a href="{{ route('platform.people') }}" @if ($tab === 'people') aria-current="page" @endif>Customers</a>
    <a href="{{ route('platform.people.sites') }}" @if ($tab === 'sites') aria-current="page" @endif>Sites</a>
</nav>
