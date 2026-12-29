{{-- Ko'rinadigan yo'l va BreadcrumbList bitta ro'yxatdan: Google ikkalasi mos bo'lishini talab qiladi.
     $items: [[nom, url|null], ...]. "Bosh sahifa" o'zi qo'shiladi. --}}
@props(['items'])
@php
    $crumbs = [[__('Home'), route('home', ['locale' => app()->getLocale()])], ...$items];
    $last = array_key_last($crumbs);
@endphp
<nav {{ $attributes->merge(['class' => 'flex items-center gap-2 text-sm text-slate-500 min-w-0']) }} aria-label="{{ __('Breadcrumb') }}">
    @foreach($crumbs as $i => [$name, $url])
        @if($i > 0)
        <i class="fa-solid fa-chevron-right rtl:rotate-180 text-[10px] text-slate-700" aria-hidden="true"></i>
        @endif
        @if($i === $last || ! $url)
        <span dir="auto" class="text-slate-300 truncate" @if($i === $last) aria-current="page" @endif>{{ $name }}</span>
        @elseif($i === 0)
        <a href="{{ $url }}" class="hover:text-red-400 transition-colors" aria-label="{{ $name }}"><i class="fa-solid fa-house" aria-hidden="true"></i></a>
        @else
        <a href="{{ $url }}" class="hover:text-red-400 transition-colors whitespace-nowrap">{{ $name }}</a>
        @endif
    @endforeach
</nav>
<script type="application/ld+json">{!! Js::encode([
    '@@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => array_map(fn ($crumb, $i) => array_filter([
        '@type' => 'ListItem',
        'position' => $i + 1,
        'name' => $crumb[0],
        'item' => $i === $last ? null : $crumb[1],
    ]), $crumbs, array_keys($crumbs)),
]) !!}</script>
