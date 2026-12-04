{{-- Business: three facts from the site's own records (published projects and the contact email). --}}
@php($latest = $projects->first())
<section class="tpl-proofband" aria-label="At a glance">
    <div class="wrap">
        <div class="sf-proof">
            <a href="#work"><strong>{{ $projectTotal }} {{ \Illuminate\Support\Str::plural('case study', $projectTotal) }}</strong><span>Read each one in full below</span></a>
            @if ($projectUrl($latest))
                <a href="{{ $projectUrl($latest) }}"><strong>{{ $latest->title }}</strong><span>Our latest project</span></a>
            @else
                <a href="#work"><strong>{{ $latest->title }}</strong><span>Our latest project</span></a>
            @endif
            @if ($showContact)
                <a href="mailto:{{ $email }}"><strong>{{ $email }}</strong><span>Write to us directly</span></a>
            @endif
        </div>
    </div>
</section>
