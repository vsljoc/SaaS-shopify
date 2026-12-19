{{-- Footer app buttons: App Store and Google Play links (each shows only when its link is set).
    RULE: templates never set these links (App\Site\NoAppViews); only an owner with an app does. --}}
@php
    $ios = $ctx->href($settings['app_ios'] ?? null);
    $android = $ctx->href($settings['app_android'] ?? null);
@endphp
@if ($ios || $android)
    <div class="sf-apps">
        @if (filled($settings['app_heading'] ?? ''))<p class="sf-apps__head"{!! $ctx->edit('app_heading') !!}>{{ $settings['app_heading'] }}</p>@endif
        <ul class="sf-apps__list" role="list">
            @if ($ios)<li><a class="sf-apps__btn" href="{{ $ios }}" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16.4 12.6c0-2.3 1.9-3.4 2-3.5-1.1-1.6-2.8-1.8-3.4-1.8-1.4-.1-2.8.9-3.5.9s-1.8-.9-3-.8c-1.5 0-3 .9-3.8 2.3-1.6 2.8-.4 7 1.2 9.2.8 1.1 1.7 2.3 2.8 2.3 1.1-.1 1.6-.7 2.9-.7s1.7.7 2.9.7c1.2 0 2-1.1 2.7-2.2.9-1.3 1.2-2.5 1.2-2.6 0 0-2.4-.9-2.4-3.6zM14.2 5.8c.6-.8 1-1.8.9-2.8-.9 0-2 .6-2.6 1.4-.6.7-1.1 1.7-.9 2.7 1 .1 2-.5 2.6-1.3z"/></svg><span><small>Download on the</small>App Store</span></a></li>@endif
            @if ($android)<li><a class="sf-apps__btn" href="{{ $android }}" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.2 2.6 13.6 12l-9.4 9.4c-.4-.2-.7-.7-.7-1.3V3.9c0-.6.3-1.1.7-1.3zm10.6 10.6 2.5 2.5-11 6.3 8.5-8.8zm0-2.4L6.3 2l11 6.3-2.5 2.5zm3.7-1.8 2.7 1.6c.8.5.8 1.6 0 2.1l-2.7 1.6-2.7-2.3 2.7-3z"/></svg><span><small>Get it on</small>Google Play</span></a></li>@endif
        </ul>
    </div>
@endif
