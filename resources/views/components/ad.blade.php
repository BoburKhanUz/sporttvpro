{{-- Ad Slot Component --}}
{{-- Usage: <x-ad slot="header_banner" /> or <x-ad slot="sidebar_top" class="my-4" /> --}}
<div class="ad-container ad-{{ $slot }} {{ $class ?? '' }}" data-ad-slot="{{ $slot }}">
    {!! $adHtml !!}
</div>
