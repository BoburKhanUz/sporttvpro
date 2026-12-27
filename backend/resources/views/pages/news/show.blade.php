@extends('layouts.app')

@push('head')
<script type="application/ld+json">
{
    "@@context": "https://schema.org",
    "@@type": "NewsArticle",
    "headline": {!! Js::encode($tr->title) !!},
    "description": {!! Js::encode($tr->excerpt ?? '') !!},
    "url": "{{ url()->current() }}",
    @if($news->image_url)
    "image": {
        "@@type": "ImageObject",
        "url": "{{ $news->image_url }}",
        "width": 1200,
        "height": 630
    },
    @endif
    "datePublished": "{{ $news->published_at?->toIso8601String() }}",
    "dateModified": "{{ $news->updated_at->toIso8601String() }}",
    "author": {
        "@@type": "Organization",
        "name": "SPORTTV.PRO"
    },
    "publisher": {
        "@@type": "Organization",
        "name": "SPORTTV.PRO",
        "logo": {
            "@@type": "ImageObject",
            "url": "{{ asset('images/og-default.jpg') }}"
        }
    }
    @if($news->category)
    ,"articleSection": {!! Js::encode($news->category->name) !!}
    @endif
}
</script>
@endpush

@section('content')

@php
    $locale = app()->getLocale();
    $shareUrl = urlencode(url()->current());
    $shareTitle = urlencode($tr->title);
    $sharePlatforms = [
        ['name' => 'X',        'icon' => 'fa-brands fa-x-twitter',  'url' => "https://twitter.com/intent/tweet?url={$shareUrl}&text={$shareTitle}"],
        ['name' => 'Facebook', 'icon' => 'fa-brands fa-facebook-f', 'url' => "https://www.facebook.com/sharer/sharer.php?u={$shareUrl}"],
        ['name' => 'Telegram', 'icon' => 'fa-brands fa-telegram',   'url' => "https://t.me/share/url?url={$shareUrl}&text={$shareTitle}"],
        ['name' => 'WhatsApp', 'icon' => 'fa-brands fa-whatsapp',   'url' => "https://wa.me/?text={$shareTitle}%20{$shareUrl}"],
    ];
    $shareButton = 'inline-flex items-center justify-center w-11 h-11 rounded-full bg-white/[0.04] border border-white/[0.08] text-slate-300 hover:bg-red-600 hover:border-red-600 hover:text-white transition-colors';
@endphp

{{-- Sarlavha va rasm --}}
<header class="border-b border-white/[0.06] bg-gradient-to-b from-[#0d1326] to-transparent">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-8 lg:pb-12">
        <nav class="flex items-center gap-2 text-sm text-slate-500 mb-6 lg:mb-8">
            <a href="{{ route('home', ['locale' => $locale]) }}" class="hover:text-red-400 transition-colors" aria-label="{{ __('Home') }}"><i class="fa-solid fa-house"></i></a>
            <i class="fa-solid fa-chevron-right rtl:rotate-180 text-[10px] text-slate-700"></i>
            <a href="{{ route('news.index', ['locale' => $locale]) }}" class="hover:text-red-400 transition-colors">{{ __('News') }}</a>
            @if($news->category)
                <i class="fa-solid fa-chevron-right rtl:rotate-180 text-[10px] text-slate-700"></i>
                <span class="text-slate-400">{{ $news->category->name }}</span>
            @endif
        </nav>

        <div class="grid lg:grid-cols-12 gap-6 lg:gap-12 items-center">
            <div class="lg:col-span-7 min-w-0">
                <div class="flex flex-wrap items-center gap-2 mb-4">
                    @if($news->category)
                        <span class="px-3 py-1 bg-red-600 text-white text-[11px] font-bold rounded-md uppercase tracking-wider">{{ $news->category->name }}</span>
                    @endif
                    @if($news->sport)
                        <span class="px-3 py-1 bg-white/[0.06] text-slate-300 text-xs font-semibold rounded-md">
                            <i class="fa-solid {{ $news->sport->icon ?: 'fa-trophy' }} me-1"></i> {{ $news->sport->name }}
                        </span>
                    @endif
                    @if($news->is_featured)
                        <span class="px-3 py-1 bg-amber-500/15 text-amber-400 text-xs font-bold rounded-md">
                            <i class="fa-solid fa-star me-1"></i> {{ __('Featured') }}
                        </span>
                    @endif
                </div>

                <h1 class="text-3xl sm:text-4xl xl:text-5xl font-extrabold leading-[1.15] tracking-tight text-white text-balance break-words">{{ $tr->title }}</h1>

                @if($tr->excerpt)
                    <p class="mt-5 text-lg text-slate-400 leading-relaxed">{{ $tr->excerpt }}</p>
                @endif

                <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-slate-500">
                    @if($news->published_at)
                        <span class="flex items-center gap-1.5">
                            <i class="fa-regular fa-calendar"></i>
                            <time datetime="{{ $news->published_at->toISOString() }}">{{ $news->published_at->isoFormat('LL') }}</time>
                        </span>
                    @endif
                    <span class="flex items-center gap-1.5">
                        <i class="fa-regular fa-clock"></i> {{ $readingTime }} {{ __('min read') }}
                    </span>
                    @if($news->source_name)
                        <span class="flex items-center gap-1.5">
                            <i class="fa-solid fa-link text-xs"></i>
                            @if($news->source_url)
                                <a href="{{ $news->source_url }}" target="_blank" rel="nofollow noopener" class="text-red-400 hover:text-red-300 transition-colors">{{ $news->source_name }}</a>
                            @else
                                {{ $news->source_name }}
                            @endif
                        </span>
                    @endif
                </div>
            </div>

            <x-news-image :news="$news" :alt="$tr->title" :eager="true" icon-class="text-8xl lg:text-9xl"
                          class="lg:col-span-5 aspect-video lg:aspect-[4/3] rounded-2xl ring-1 ring-white/10 shadow-2xl shadow-black/40" />
        </div>
    </div>
</header>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 lg:py-12">
    <div class="grid lg:grid-cols-12 gap-10 lg:gap-12">
        <div class="lg:col-span-8 min-w-0">
            <article>
                <x-ad slot="in_article" class="flex justify-center mb-8" />

                <div class="prose prose-invert lg:prose-lg max-w-none break-words
                            prose-p:text-slate-300 prose-li:text-slate-300 prose-headings:text-white
                            prose-a:text-red-400 prose-a:no-underline hover:prose-a:underline
                            prose-blockquote:border-red-500 prose-blockquote:text-slate-200
                            prose-li:marker:text-red-500 prose-img:rounded-2xl">
                    {!! $tr->content !!}
                </div>
            </article>

            @if($news->tags->count())
                <div class="mt-10 flex flex-wrap gap-2" aria-label="{{ __('Tags') }}">
                    @foreach($news->tags as $tag)
                        <a href="{{ route('news.byTag', ['locale' => $locale, 'tag' => $tag->slug]) }}"
                           class="px-3.5 py-1.5 bg-white/[0.04] border border-white/[0.08] text-slate-300 text-sm rounded-full hover:border-red-500/50 hover:text-red-400 transition-colors">
                            <bdi>#{{ $tag->name }}</bdi>
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="mt-10 py-5 border-y border-white/[0.08] flex flex-wrap items-center justify-between gap-4">
                <span class="font-semibold text-slate-300">{{ __('Share This Article') }}</span>
                <div class="flex flex-wrap gap-2.5">
                    @foreach($sharePlatforms as $platform)
                        <a href="{{ $platform['url'] }}" target="_blank" rel="noopener" class="{{ $shareButton }}"
                           title="{{ $platform['name'] }}" aria-label="{{ $platform['name'] }}"><i class="{{ $platform['icon'] }}"></i></a>
                    @endforeach
                    <button type="button" x-data="{ copied: false }" class="{{ $shareButton }}"
                            @click="navigator.clipboard.writeText(window.location.href).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                            title="{{ __('Copy Link') }}" aria-label="{{ __('Copy Link') }}">
                        <i class="fa-solid fa-link" x-show="!copied"></i>
                        <i class="fa-solid fa-check" x-show="copied" x-cloak></i>
                    </button>
                </div>
            </div>

            @if($relatedNews->contains(fn ($item) => $item->translations->isNotEmpty()))
                <section class="mt-12">
                    <h2 class="text-2xl font-bold text-white mb-6">{{ __('Related Articles') }}</h2>
                    <div class="grid sm:grid-cols-2 gap-5">
                        @foreach($relatedNews as $related)
                            @if($rTr = $related->translations->first())
                                @include('components.news-card', ['news' => $related, 'tr' => $rTr])
                            @endif
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <aside class="lg:col-span-4 space-y-6">
            <x-ad slot="sidebar_ad" class="flex justify-center" />

            @if($latestNews->contains(fn ($item) => $item->translations->isNotEmpty()))
                <div class="bg-white/[0.02] border border-white/[0.06] rounded-2xl p-6 lg:sticky lg:top-24">
                    <h2 class="font-bold text-lg text-white mb-2">{{ __('Latest News') }}</h2>
                    <div class="divide-y divide-white/[0.06]">
                        @foreach($latestNews as $latest)
                            @if($lTr = $latest->translations->first())
                                <a href="{{ route('news.show', ['locale' => $locale, 'news' => $latest->id, 'slug' => $lTr->slug]) }}"
                                   class="group flex items-center gap-4 py-4">
                                    <x-news-image :news="$latest" icon-class="text-2xl" class="w-24 h-[4.5rem] rounded-xl flex-shrink-0" />
                                    <div class="min-w-0 flex-1">
                                        <h3 class="font-semibold text-sm leading-snug text-slate-200 line-clamp-2 group-hover:text-red-400 transition-colors">{{ $lTr->title }}</h3>
                                        @if($latest->published_at)
                                            <span class="text-xs text-slate-500 mt-1.5 block">{{ $latest->published_at->diffForHumans() }}</span>
                                        @endif
                                    </div>
                                </a>
                            @endif
                        @endforeach
                    </div>
                    <a href="{{ route('news.index', ['locale' => $locale]) }}"
                       class="mt-2 flex items-center justify-center gap-2 px-4 py-3 bg-red-600/10 border border-red-500/20 text-red-400 text-sm font-semibold rounded-xl hover:bg-red-600 hover:text-white transition-colors">
                        {{ __('All News') }} <i class="fa-solid fa-arrow-right rtl:rotate-180 text-xs"></i>
                    </a>
                </div>
            @endif
        </aside>
    </div>
</div>

@endsection
