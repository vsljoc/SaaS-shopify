{{-- Hero picture: owner height (desktop), fit and focal point. Needs $heroUrl, $heroHeight, $fit, $focusX, $focusY, $brand. --}}
<div class="sf-hero__media" style="--hero-h:{{ $heroHeight }}px;--fit:{{ $fit }}"><img src="{{ $heroUrl }}" alt="{{ $brand }}" width="1600" height="1200" fetchpriority="high" style="object-position:{{ $focusX }}% {{ $focusY }}%"></div>
