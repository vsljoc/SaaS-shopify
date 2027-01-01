{{-- The four things somebody can make. Each works alone. --}}
<ul role="list" class="make">
    @can('provision-tenant')
    @tool('new.website')<li><a href="{{ route('makewebsite') }}"><x-icon name="sites" /><b>A website</b><span>Show your services and your work.</span></a></li>@endtool
    @tool('new.store')<li><a href="{{ route('makecommerce') }}"><x-icon name="bag" /><b>An online store</b><span>Sell products and take payments.</span></a></li>@endtool
    @endcan
    @tool('ai.chatbot')<li><a href="{{ route('ai.assistants.index') }}#new-assistant"><x-icon name="chat" /><b>A chatbot</b><span>Answers visitors, also on a website you already have.</span></a></li>@endtool
    @tool('calendar')<li><a href="{{ route('calendar.pages.index') }}#new-page"><x-icon name="calendar" /><b>A booking page</b><span>People pick a free time. No website needed.</span></a></li>@endtool
</ul>
