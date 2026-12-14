{{-- A small glyph for a social network ($network); networks without one show their first letter. --}}
@switch($network)
    @case('instagram')<svg viewBox="0 0 24 24" aria-hidden="true" class="sf-glyph--line"><rect x="4" y="4" width="16" height="16" rx="5"/><circle cx="12" cy="12" r="3.6"/><circle cx="17" cy="7" r=".6"/></svg>@break
    @case('facebook')<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13.5 21v-7.2h2.4l.4-2.8h-2.8V9.3c0-.8.3-1.4 1.4-1.4h1.5V5.4a19 19 0 0 0-2.2-.1c-2.2 0-3.7 1.3-3.7 3.8V11H8v2.8h2.5V21z"/></svg>@break
    @case('x')<svg viewBox="0 0 24 24" aria-hidden="true" class="sf-glyph--line"><path d="M5 4.5l14 15M19 4.5l-14 15"/></svg>@break
    @case('youtube')<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21.2 8.2a2.6 2.6 0 0 0-1.8-1.8C17.8 6 12 6 12 6s-5.8 0-7.4.4a2.6 2.6 0 0 0-1.8 1.8C2.4 9.8 2.4 12 2.4 12s0 2.2.4 3.8c.2.9.9 1.6 1.8 1.8C6.2 18 12 18 12 18s5.8 0 7.4-.4a2.6 2.6 0 0 0 1.8-1.8c.4-1.6.4-3.8.4-3.8s0-2.2-.4-3.8zM10.1 14.7V9.3L14.8 12z"/></svg>@break
    @case('whatsapp')@include('sites.sections.partials.whatsapp-glyph')@break
    @default<span aria-hidden="true">{{ mb_strtoupper(mb_substr($network, 0, 1)) }}</span>
@endswitch
