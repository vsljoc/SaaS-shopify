{{-- Projects (business case studies) and portfolio (creative selected work). --}}
@php
    $workClass = ['grid' => '', 'horizontal' => 'tpl-work--rows', 'featured' => 'tpl-work--featured'][$cardLayout];
    $title = $isBusiness ? 'Case studies' : 'Selected work';
@endphp
@if ($projects->isEmpty())
    @if ($ownerView)
        <section class="sf-section {{ $isBusiness ? 'sf-section--surface' : 'tpl-cr-work' }}" id="work" aria-labelledby="work-title">
            <div class="wrap">
                <div class="sf-head"><h2 class="sf-h2 display" id="work-title">{{ $title }}</h2></div>
                <div class="sf-empty">
                    <h3>{{ $isBusiness ? 'Your case studies will appear here' : 'Your work will appear here' }}</h3>
                    <p>Visitors do not see this section until you publish a project. Each one needs a title, a short summary and the project story; a picture is optional.</p>
                    @isset($ownerAddUrl)<a class="sf-btn" href="{{ $ownerAddUrl }}">Add a project</a>@endisset
                </div>
            </div>
        </section>
    @endif
@else
    <section class="sf-section {{ $isBusiness ? 'sf-section--surface' : 'tpl-cr-work' }}" id="work" aria-labelledby="work-title">
        <div class="wrap">
            <div class="sf-head"><h2 class="sf-h2 display" id="work-title">{{ $title }}</h2><p class="tpl-count">{{ $projectTotal }} {{ \Illuminate\Support\Str::plural('project', $projectTotal) }}</p></div>
            <ul class="sf-work {{ $workClass }}" role="list">
                @foreach ($projects as $project)
                    @php
                        $url = $projectUrl($project);
                        $img = \App\Support\SiteContent::imageUrl($project);
                    @endphp
                    <li class="sf-work__item">
                        <div class="sf-work__media" style="--fit:{{ $fit }}">@if ($img)<img src="{{ $img }}" alt="{{ $project->title }}" width="1200" height="900" loading="lazy">@else<span class="sf-card__ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($project->title, 0, 1)) }}</span>@endif</div>
                        <h3>@if ($url)<a href="{{ $url }}">{{ $project->title }}</a>@else{{ $project->title }}@endif @if ($isCreative && $cue)<span class="tpl-cr-cue" aria-hidden="true">{{ $cue }}</span>@endif</h3>
                        @if (filled($project->summary ?? null))<p>{{ $project->summary }}</p>@endif
                        @if ($isBusiness && $cue)<span class="tpl-cue" aria-hidden="true">Read the case study {{ $cue }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
