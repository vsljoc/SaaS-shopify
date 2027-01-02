{{-- Everything that puts a booking page in front of people. Needs $page and $sites. --}}
@php($link = \App\Services\Calendar\OwnAddress::link($page, 'book.page', $page->slug))
@php($script = '<script async src="'.url('/widget/book-v1.js').'" data-page="'.$page->slug.'"')
<div id="share-{{ $page->id }}" data-job="Share &amp; embed" data-job-note="{{ $page->title }}" data-job-size="wide">
    @if (! $page->is_active)<div class="alert alert--warn" role="note">This page is off, so none of these show free times yet. <a class="link" href="#page-{{ $page->id }}" data-job-close>Edit page</a></div>@endif
    <h3>Send the link</h3>
    <div class="ai-copy"><label class="label" for="share-link-{{ $page->id }}">For emails, messages and social media</label>
        <div class="cal-feed-link"><input class="input" id="share-link-{{ $page->id }}" value="{{ $link }}" readonly onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#share-link-{{ $page->id }}">Copy link</button></div></div>
    <p class="hint">Want to send one meeting only, or a private one? Each has its own link under <a class="link" href="{{ route('calendar.event-types.index', ['workspace' => $workspace->id]) }}">Meeting types</a>.</p>
    @tool('domains')
    <p class="hint">{{ $page->main_domain ? 'This page is on your own domain.' : 'Want it on your own domain, such as book.your-business.com?' }} <a class="link" href="{{ route('domains.index', ['workspace' => $workspace->id]) }}">{{ $page->main_domain ? 'Change it under Domains' : 'Set it up under Domains' }}</a>.</p>
    @endtool
    @tool('connections')
    @tool('design')
    @if ($sites->isNotEmpty())
    <h3>Make it a page of your site</h3>
    <p class="hint">The editor opens with a new page that shows these free times. Publish it when you like it.</p>
    <div class="cal-hook__actions">@foreach ($sites as $site)<a class="btn btn--secondary" href="{{ route('sites.editor', ['tenantId' => $site->id, 'booking' => $page->id]) }}">Add to {{ $site->store_name }}</a>@endforeach</div>
    @endif
    @endtool
    @endtool
    <h3>Put it on any other website</h3>
    <div class="ai-copy"><label class="label" for="share-in-{{ $page->id }}">Free times inside a page. Paste it where they should appear</label>
        <textarea class="input ai-embed-code" id="share-in-{{ $page->id }}" rows="3" readonly spellcheck="false">{{ $script }}&gt;&lt;/script&gt;</textarea>
        <button type="button" class="btn btn--secondary" data-copy="#share-in-{{ $page->id }}">Copy the code</button></div>
    <div class="ai-copy"><label class="label" for="share-button-{{ $page->id }}">Or a button in the corner. Paste it just before &lt;/body&gt;</label>
        <textarea class="input ai-embed-code" id="share-button-{{ $page->id }}" rows="3" readonly spellcheck="false">{{ $script }} data-button="Book a time" data-position="right" data-color="{{ $page->accent ?: '#0f6b5c' }}"&gt;&lt;/script&gt;</textarea>
        <button type="button" class="btn btn--secondary" data-copy="#share-button-{{ $page->id }}">Copy the code</button></div>
    <p class="hint">Visitors see the free times on that website. When they choose one, the booking page opens in a new tab, where they give their details and pay if the meeting has a price. To show one meeting only, add data-type="its-link-name". If the website uses a Content Security Policy, allow {{ request()->getSchemeAndHttpHost() }} in script-src and frame-src.</p>
</div>
