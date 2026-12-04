{{-- At a glance: three facts from the site's own records. $data: total, latest (newest published project). --}}
@php
    use App\Site\Sections\SectionView as V;
    use Illuminate\Support\Str;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $total = (int) $data['total'];
    $latest = $data['latest'];
    $countHref = $ctx->href($settings['count_link']) ?? '#work';
    $latestHref = $ctx->demo ? $countHref : $ctx->pageUrl('work/'.$latest->slug);
    $email = V::email($settings['email']);
    $noun = $t === 'business' ? 'case study' : 'project';
@endphp
<section class="sf-section sf-sec-proof tpl-proofband" id="{{ $id }}" aria-label="At a glance">
    <div class="wrap">
        <div class="sf-proof">
            <a href="{{ $countHref }}"><strong>{{ $total }} {{ Str::plural($noun, $total) }}</strong>@if (filled($settings['count_note']))<span{!! $ctx->edit('count_note') !!}>{{ $settings['count_note'] }}</span>@endif</a>
            <a href="{{ $latestHref }}"><strong>{{ $latest->title }}</strong>@if (filled($settings['latest_note']))<span{!! $ctx->edit('latest_note') !!}>{{ $settings['latest_note'] }}</span>@endif</a>
            @if ($email)
                <a href="mailto:{{ $email }}"><strong{!! $ctx->edit('email') !!}>{{ $email }}</strong>@if (filled($settings['email_note']))<span{!! $ctx->edit('email_note') !!}>{{ $settings['email_note'] }}</span>@endif</a>
            @endif
        </div>
    </div>
</section>
