{{-- Server-confirmed feedback only: shown after a redirect that carries a status message. --}}
@if (session('status'))
    @if ($toast ?? false)
        {{-- In the tool: a note at the foot of the screen (resources/js/tool.js); without scripts it stays here on top. --}}
        <div class="alert alert--ok flash-note" role="status" data-toast><x-icon name="check" /><span>{{ session('status') }}</span></div>
    @else
        <div class="alert alert--ok" role="status" style="margin-bottom:20px"><x-icon name="check" /><span>{{ session('status') }}</span></div>
    @endif
@endif
@if (session('error'))
    <div class="alert alert--bad" role="alert" style="margin-bottom:20px"><x-icon name="alert" /><span>{{ session('error') }}</span></div>
@endif
