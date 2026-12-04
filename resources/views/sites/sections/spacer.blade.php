{{-- Space between two sections, with an optional thin line. --}}
@php($size = in_array($settings['size'], ['small', 'medium', 'large'], true) ? $settings['size'] : 'medium')
<div class="sf-sec-spacer sf-spacer sf-spacer--{{ $size }}" id="{{ \App\Site\Sections\SectionView::anchor($section, $settings) }}" role="presentation">
    @if ($settings['divider'])<div class="wrap"><hr class="sf-spacer__rule"></div>@endif
</div>
