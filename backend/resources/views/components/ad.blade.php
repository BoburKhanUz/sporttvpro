{{-- <x-ad slot="header_banner" class="my-4" /> --}}
{{-- max-w-full + overflow: 728px li banner telefonda butun sahifani yonga surib yuborardi --}}
<div class="ad-container ad-{{ $slotKey }} max-w-full overflow-hidden {{ $class ?? '' }}" data-ad-slot="{{ $slotKey }}">
    {!! $adHtml !!}
</div>
