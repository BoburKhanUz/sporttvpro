@props(['news', 'alt' => '', 'eager' => false, 'iconClass' => 'text-3xl'])
{{--
    Yangilik rasmi. O'lchamni chaqiruvchi beradi (class orqali).

    Fon har doim ostida turadi: rasm bo'lmasa ham, tashqi saytdagi rasm
    o'chib ketgan bo'lsa ham bo'sh kulrang to'rtburchak qolmaydi.
--}}
@php
    // sport hamma ro'yxatda ham yuklanmaydi, lazy loading esa taqiqlangan
    $sportIcon = $news->relationLoaded('sport') ? $news->sport?->icon : null;
@endphp
<div {{ $attributes->merge(['class' => 'relative overflow-hidden bg-gradient-to-br from-[#1b2440] via-[#141a30] to-[#3a0f1c]']) }}>
    <div class="absolute inset-0 flex items-center justify-center" aria-hidden="true">
        <i class="fa-solid {{ $sportIcon ?: 'fa-newspaper' }} {{ $iconClass }} text-white/15"></i>
    </div>
    @if($news->image_url)
        <img src="{{ $news->image_url }}" alt="{{ $alt }}" loading="{{ $eager ? 'eager' : 'lazy' }}" onerror="this.remove()"
             class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
    @endif
</div>
