<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $currentDirection ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $seo['metaTitle'] ?? 'SPORTTV.PRO — Live Sports & News' }}</title>
    <meta name="description" content="{{ $seo['metaDescription'] ?? 'Watch live sports and read AI-generated sports news' }}">

    {{-- Open Graph --}}
    <meta property="og:site_name" content="SPORTTV.PRO">
    <meta property="og:title" content="{{ $seo['metaTitle'] ?? 'SPORTTV.PRO' }}">
    <meta property="og:description" content="{{ $seo['metaDescription'] ?? '' }}">
    <meta property="og:type" content="{{ $seo['ogType'] ?? 'website' }}">
    <meta property="og:url" content="{{ $seo['ogUrl'] ?? url()->current() }}">
    <meta property="og:locale" content="{{ $seo['ogLocale'] ?? app()->getLocale() }}">
    @if(!empty($seo['metaImage']))
    <meta property="og:image" content="{{ $seo['metaImage'] }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    @else
    <meta property="og:image" content="{{ asset('images/og-default.jpg') }}">
    @endif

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
    <meta name="twitter:card" content="{{ !empty($seo['metaImage']) ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $seo['metaTitle'] ?? 'SPORTTV.PRO' }}">
    <meta name="twitter:description" content="{{ $seo['metaDescription'] ?? '' }}">
    @if(!empty($seo['metaImage']))
    <meta name="twitter:image" content="{{ $seo['metaImage'] }}">
    @endif

    {{-- Canonical --}}
    <link rel="canonical" href="{{ $canonicalUrl ?? url()->current() }}">

    {{-- Hreflang tags --}}
    @if(!empty($hreflangs))
        @foreach($hreflangs as $code => $href)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ $href }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ $hreflangs['en'] ?? (reset($hreflangs) ?: url()->current()) }}">
    @endif

    @stack('head')

    {{-- Favicon --}}
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">

    {{-- Fonts --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,100..900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#060918] text-slate-100 font-sans min-h-screen antialiased">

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
    <main>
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
