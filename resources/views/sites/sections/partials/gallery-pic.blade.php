{{-- One gallery picture: a link to its largest file when the lightbox is on (see gallery.blade.php). Needs $it, $sizes, $lightbox, $ctx. --}}
@if ($lightbox && $it['img'] && $it['big'])
<a class="sf-gallery__open" href="{{ $it['big'] }}" data-caption="{{ $it['caption'] }}" aria-label="Open {{ $it['caption'] !== '' ? $it['caption'] : 'picture '.($it['i'] + 1) }} full screen">@include('sites.sections.partials.img', ['img' => $it['img'], 'alt' => $it['caption'], 'sizes' => $sizes, 'ph' => '', 'field' => $ctx->edit('image', $it['i'])])</a>
@else
@include('sites.sections.partials.img', ['img' => $it['img'], 'alt' => $it['caption'], 'sizes' => $sizes, 'ph' => '', 'field' => $ctx->edit('image', $it['i'])])
@endif
