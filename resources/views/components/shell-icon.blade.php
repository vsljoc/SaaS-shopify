{{-- An icon of the menu: most live in x-icon, the ones of the catalogue in x-catalogue-icon. --}}
@props(['name'])
@if (in_array($name, ['categories', 'collections'], true))<x-catalogue-icon :name="$name" />@else<x-icon :name="$name" />@endif
