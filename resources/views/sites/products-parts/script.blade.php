{{-- Catalogue behaviour (resources/js/catalogue.js), inlined so it works without a new Vite entry. Plain script, no user data. --}}
@once
@push('scripts')
<script>{!! file_get_contents(resource_path('js/catalogue.js')) !!}</script>
@endpush
@endonce
