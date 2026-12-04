{{-- Server-confirmed feedback only: shown after a redirect that carries a status message. --}}
@if (session('status'))
    <div class="alert alert--ok" role="status" style="margin-bottom:20px"><x-icon name="check" /><span>{{ session('status') }}</span></div>
@endif
@if (session('error'))
    <div class="alert alert--bad" role="alert" style="margin-bottom:20px"><x-icon name="alert" /><span>{{ session('error') }}</span></div>
@endif
