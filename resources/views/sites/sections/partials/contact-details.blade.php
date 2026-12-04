{{-- Phone, address and map link under the contact line. Needs $email, $tel, $phone, $address, $map, $ctx. --}}
<dl class="sf-contact__more">
    @if ($email && $tel)
        <div><dt>Phone</dt><dd><a href="{{ $tel }}"{!! $ctx->edit('phone') !!}>{{ $phone }}</a></dd></div>
    @endif
    @if ($address !== '')
        <div><dt>Address</dt><dd><span class="sf-contact__address"{!! $ctx->edit('address') !!}>{{ $address }}</span>@if ($map) <a class="sf-link" href="{{ $map }}" rel="noopener" target="_blank">Open the map<span class="sr-only"> (opens in a new tab)</span></a>@endif</dd></div>
    @elseif ($map)
        <div><dt>Find us</dt><dd><a class="sf-link" href="{{ $map }}" rel="noopener" target="_blank">Open the map<span class="sr-only"> (opens in a new tab)</span></a></dd></div>
    @endif
</dl>
