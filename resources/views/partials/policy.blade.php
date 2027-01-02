{{-- One legal page (App\Site\Policies). Needs $policy {title, sections, contact, changed}. --}}
<article class="policy">
    <h1>{{ $policy['title'] }}</h1>
    @if ($policy['changed'])<p class="policy__date">Last changed on {{ $policy['changed'] }}</p>@endif
    @foreach ($policy['sections'] as [$heading, $paragraphs])
        <section><h2>{{ $heading }}</h2>@foreach ($paragraphs as $text)<p>{!! preg_replace('~https://[^\s<]*[^\s<.,]~', '<a href="$0" rel="noopener">$0</a>', e($text)) !!}</p>@endforeach</section>
    @endforeach
    <section>
        @if ($policy['sections'] !== [])<h2>Contact</h2>@endif
        <dl>@foreach ($policy['contact'] as $name => $value)<div><dt>{{ $name }}</dt><dd>@if ($name === 'Email')<a href="mailto:{{ $value }}">{{ $value }}</a>@elseif ($name === 'Phone')<a href="tel:{{ preg_replace('/[^0-9+]/', '', $value) }}">{{ $value }}</a>@else{!! nl2br(e($value)) !!}@endif</dd></div>@endforeach</dl>
    </section>
</article>
