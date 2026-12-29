<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $currentDirection ?? 'ltr' }}" data-page="{{ request()->route()?->getName() }}" data-vitals="{{ config('services.analytics.vitals_sample') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $seo['metaTitle'] ?? 'SPORTTV.PRO — Live Sports & News' }}</title>
    <meta name="description" content="{{ $seo['metaDescription'] ?? __('Watch live sports TV channels on SPORTTV.PRO') }}">

    @if(!empty($seo['noindex']))
    <meta name="robots" content="noindex, follow">
    @else
    <meta name="robots" content="max-image-preview:large">
    @endif
    <meta name="theme-color" content="#060918">
    @if($googleCode = config('services.search_console.google'))
    <meta name="google-site-verification" content="{{ $googleCode }}">
    @endif
    @if($bingCode = config('services.search_console.bing'))
    <meta name="msvalidate.01" content="{{ $bingCode }}">
    @endif

    {{-- Open Graph --}}
    <meta property="og:site_name" content="SPORTTV.PRO">
    <meta property="og:title" content="{{ $seo['metaTitle'] ?? 'SPORTTV.PRO' }}">
    <meta property="og:description" content="{{ $seo['metaDescription'] ?? '' }}">
    <meta property="og:type" content="{{ $seo['ogType'] ?? 'website' }}">
    <meta property="og:url" content="{{ $seo['ogUrl'] ?? url()->current() }}">
    <meta property="og:locale" content="{{ $seo['ogLocale'] ?? \App\Services\SeoService::ogLocale(app()->getLocale()) }}">
    @foreach(array_diff(array_keys($hreflangs ?? []), [app()->getLocale()]) as $code)
    <meta property="og:locale:alternate" content="{{ \App\Services\SeoService::ogLocale($code) }}">
    @endforeach
    @if(!empty($seo['metaImage']))
    {{-- O'lcham yozilmaydi: logo va tashqi rasmlarniki noma'lum, yolg'on raqam rasmni qirqtiradi --}}
    <meta property="og:image" content="{{ $seo['metaImage'] }}">
    @else
    <meta property="og:image" content="{{ asset('images/og-default.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    @endif
    <meta property="og:image:alt" content="{{ $seo['metaTitle'] ?? 'SPORTTV.PRO' }}">

    {{-- Article-specific OG (news pages) --}}
    @if(($seo['ogType'] ?? '') === 'article')
    @if(!empty($seo['articlePublishedTime']))
    <meta property="article:published_time" content="{{ $seo['articlePublishedTime'] }}">
    @endif
    @if(!empty($seo['articleModifiedTime']))
    <meta property="article:modified_time" content="{{ $seo['articleModifiedTime'] }}">
    @endif
    @if(!empty($seo['articleAuthor']))
    <meta property="article:author" content="{{ $seo['articleAuthor'] }}">
    @endif
    @if(!empty($seo['articleSection']))
    <meta property="article:section" content="{{ $seo['articleSection'] }}">
    @endif
    @if(!empty($seo['articleTags']))
    @foreach($seo['articleTags'] as $tag)
    <meta property="article:tag" content="{{ $tag }}">
    @endforeach
    @endif
    @endif

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="{{ empty($seo['metaImage']) || ($seo['ogType'] ?? '') === 'article' ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $seo['metaTitle'] ?? 'SPORTTV.PRO' }}">
    <meta name="twitter:description" content="{{ $seo['metaDescription'] ?? '' }}">
    <meta name="twitter:image" content="{{ $seo['metaImage'] ?? asset('images/og-default.jpg') }}">

    {{-- Canonical --}}
    <link rel="canonical" href="{{ $seo['canonical'] ?? url()->current() }}">

    {{-- Hreflang tags --}}
    @if(!empty($hreflangs))
        @foreach($hreflangs as $code => $href)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ $href }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ $hreflangs['en'] ?? (reset($hreflangs) ?: url()->current()) }}">
    @endif

    @stack('head')

    {{-- Favicon --}}
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ asset('images/icon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">


    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-analytics />
</head>
<body class="bg-[#060918] text-slate-100 font-sans min-h-screen antialiased">

    <a href="#content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:start-3 focus:z-[60] focus:px-4 focus:py-2 focus:rounded-lg focus:bg-red-600 focus:text-white focus:font-semibold">{{ __('Skip to content') }}</a>

    {{-- Header --}}
    @include('components.header')

    {{-- Top Ad Banner --}}
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4">
        <x-ad slot="header_banner" class="flex justify-center" />
    </div>

    {{-- Flash messages --}}
    @if(session('success'))
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4">
        <div class="bg-emerald-900/50 border border-emerald-700 text-emerald-200 px-4 py-3 rounded-xl flex items-center gap-3">
            <i class="fa-solid fa-circle-check"></i>
            {{ session('success') }}
        </div>
    </div>
    @endif
    @if(session('error'))
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4">
        <div class="bg-red-900/50 border border-red-700 text-red-200 px-4 py-3 rounded-xl flex items-center gap-3">
            <i class="fa-solid fa-circle-exclamation"></i>
            {{ session('error') }}
        </div>
    </div>
    @endif
    @if(session('warning'))
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4">
        <div class="bg-yellow-900/50 border border-yellow-700 text-yellow-200 px-4 py-3 rounded-xl flex items-center gap-3">
            <i class="fa-solid fa-triangle-exclamation"></i>
            {{ session('warning') }}
        </div>
    </div>
    @endif

    {{-- Main content --}}
    <main id="content" tabindex="-1" class="focus:outline-none">
        @yield('content')
    </main>

    {{-- Footer Ad Banner --}}
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mb-4">
        <x-ad slot="footer_banner" class="flex justify-center" />
    </div>

    {{-- Footer --}}
    @include('components.footer')

    @stack('scripts')
</body>
</html>
