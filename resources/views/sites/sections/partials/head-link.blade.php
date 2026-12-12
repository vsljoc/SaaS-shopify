{{-- The small "View all" style link at the right of a section heading (fields link_label + link). --}}
@php($headHref = filled($settings['link_label'] ?? '') ? $ctx->href($settings['link'] ?? null) : null)
@if ($headHref)<a class="sf-head__link" href="{{ $headHref }}"><span{!! $ctx->edit('link_label') !!}>{{ $settings['link_label'] }}</span> <span aria-hidden="true">→</span></a>@endif
