<p>Hello,</p>
<p><strong>{{ $workspace }}</strong> paid for {{ count($services) === 1 ? 'a service' : 'services' }} you do by hand:</p>
<ul>@foreach ($services as $service)<li>{{ $service }}</li>@endforeach</ul>
<p>The buyer is {{ $buyer }}. Get in touch, and mark it as done when it is.</p>
<p><a href="{{ $link }}"><strong>Open what is to do</strong></a></p>
