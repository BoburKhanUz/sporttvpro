@extends('layouts.app')

@push('head')
<script type="application/ld+json">
{
    "@@context": "https://schema.org",
    "@@type": "NewsArticle",
    "headline": {{ Js::from($tr->title) }},
    "description": {{ Js::from($tr->excerpt ?? '') }},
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
    ,"articleSection": {{ Js::from($news->category->name) }}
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
        ['name' => 'Twitter',  'icon' => 'fa-brands fa-x-twitter',  'url' => "https://twitter.com/intent/tweet?url={$shareUrl}&text={$shareTitle}", 'color' => '#1da1f2'],
        ['name' => 'Facebook', 'icon' => 'fa-brands fa-facebook-f', 'url' => "https://www.facebook.com/sharer/sharer.php?u={$shareUrl}",            'color' => '#1877f2'],
        ['name' => 'Telegram', 'icon' => 'fa-brands fa-telegram',   'url' => "https://t.me/share/url?url={$shareUrl}&text={$shareTitle}",           'color' => '#0088cc'],
        ['name' => 'WhatsApp', 'icon' => 'fa-brands fa-whatsapp',   'url' => "https://wa.me/?text={$shareTitle}%20{$shareUrl}",                     'color' => '#25d366'],
    ];
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
    <nav class="flex items-center gap-2 text-sm text-slate-500 mb-6">
        <a href="{{ route('home', ['locale' => $locale]) }}" class="hover:text-red-400 transition-colors"><i class="fa-solid fa-house"></i></a>
        <i class="fa-solid fa-chevron-right text-[10px] text-slate-700"></i>
        <a href="{{ route('news.index', ['locale' => $locale]) }}" class="hover:text-red-400 transition-colors">{{ __('News') }}</a>
        @if($news->category)
            <i class="fa-solid fa-chevron-right text-[10px] text-slate-700"></i>
            <span class="text-slate-400">{{ $news->category->name }}</span>
        @endif
    </nav>

    <div class="grid lg:grid-cols-3 gap-8">
        <article class="lg:col-span-2">
            <div class="flex flex-wrap items-center gap-3 mb-5">
                @if($news->category)
                    <span class="px-3 py-1 bg-red-600/20 text-red-400 text-xs font-bold rounded-full uppercase tracking-wide">{{ $news->category->name }}</span>
                @endif
                @if($news->sport)
                    <span class="px-3 py-1 bg-blue-600/20 text-blue-400 text-xs font-semibold rounded-full">
                        <i class="fa-solid fa-trophy mr-1"></i> {{ $news->sport->name }}
                    </span>
                @endif
                @if($news->is_featured)
                    <span class="px-3 py-1 bg-amber-500/20 text-amber-400 text-xs font-bold rounded-full">
                        <i class="fa-solid fa-star mr-1"></i> {{ __('Featured') }}
                    </span>
                @endif
            </div>

            <h1 class="text-3xl md:text-4xl lg:text-[2.75rem] font-extrabold leading-tight mb-5 text-white">{{ $tr->title }}</h1>

            <div class="flex flex-wrap items-center gap-4 text-sm text-slate-500 mb-6 pb-6 border-b border-slate-800">
                @if($news->published_at)
                    <div class="flex items-center gap-1.5">
                        <i class="fa-regular fa-calendar"></i>
                        <time datetime="{{ $news->published_at->toISOString() }}">{{ $news->published_at->format('F d, Y') }}</time>
                    </div>
                @endif
                <div class="flex items-center gap-1.5">
                    <i class="fa-regular fa-clock"></i>
                    <span>{{ $readingTime }} {{ __('min read') }}</span>
                </div>
                @if($news->source_name)
                    <div class="flex items-center gap-1.5">
                        <i class="fa-solid fa-link text-xs"></i>
                        @if($news->source_url)
                            <a href="{{ $news->source_url }}" target="_blank" rel="nofollow noopener" class="text-red-400 hover:text-red-300 transition-colors">{{ $news->source_name }}</a>
                        @else
                            <span>{{ $news->source_name }}</span>
                        @endif
                    </div>
                @endif
            </div>

            @if($tr->excerpt)
                <div class="relative mb-8">
                    <div class="absolute left-0 top-0 bottom-0 w-1 bg-gradient-to-b from-red-500 to-red-700 rounded-full"></div>
                    <p class="text-xl text-slate-300 leading-relaxed pl-5 font-light italic">{{ $tr->excerpt }}</p>
                </div>
            @endif

            @if($news->image_path)
                <figure class="mb-8">
                    <div class="rounded-2xl overflow-hidden bg-slate-900 border border-slate-800">
                        <img src="{{ $news->image_url }}" alt="{{ $tr->title }}" class="w-full object-cover max-h-[520px]" loading="eager">
                    </div>
                </figure>
            @endif

            <x-ad slot="in_article" class="flex justify-center mb-8" />

            <div class="prose prose-invert prose-lg max-w-none mb-10
                        prose-headings:text-slate-100 prose-headings:font-bold
                        prose-h2:text-2xl prose-h2:mt-10 prose-h2:mb-4 prose-h2:border-b prose-h2:border-slate-800 prose-h2:pb-3
                        prose-h3:text-xl prose-h3:mt-8 prose-h3:mb-3
                        prose-p:text-slate-300 prose-p:leading-[1.85] prose-p:mb-5
                        prose-a:text-red-400 prose-a:no-underline hover:prose-a:underline
                        prose-strong:text-white prose-strong:font-semibold
                        prose-blockquote:border-l-red-500 prose-blockquote:bg-slate-900/50 prose-blockquote:py-1 prose-blockquote:px-6 prose-blockquote:rounded-r-xl prose-blockquote:not-italic prose-blockquote:text-slate-300
                        prose-img:rounded-2xl prose-img:border prose-img:border-slate-800
                        prose-ul:text-slate-300 prose-ol:text-slate-300
                        prose-li:marker:text-red-500
                        prose-code:text-red-400 prose-code:bg-slate-900 prose-code:px-1.5 prose-code:py-0.5 prose-code:rounded prose-code:text-sm
                        prose-pre:bg-slate-900 prose-pre:border prose-pre:border-slate-800 prose-pre:rounded-xl
                        prose-table:border-collapse prose-th:bg-slate-800 prose-th:px-4 prose-th:py-2 prose-td:px-4 prose-td:py-2 prose-td:border prose-td:border-slate-800">
                {!! $tr->content !!}
            </div>

            @if($news->tags->count())
                <section class="mb-8 pb-8 border-b border-slate-800">
                    <h4 class="text-sm font-semibold text-slate-400 mb-3 uppercase tracking-wide">
                        <i class="fa-solid fa-tags mr-1.5"></i> {{ __('Tags') }}
                    </h4>
                    <div class="flex flex-wrap gap-2">
                        @foreach($news->tags as $tag)
                            <a href="{{ route('news.byTag', ['locale' => $locale, 'tag' => $tag->slug]) }}"
                               class="px-4 py-2 bg-slate-900 border border-slate-800 text-slate-300 text-sm rounded-xl hover:border-red-500/50 hover:text-red-400 transition-all">
                                #{{ $tag->name }}
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="mb-10 pb-8 border-b border-slate-800">
                <h4 class="text-sm font-semibold text-slate-400 mb-4 uppercase tracking-wide">
                    <i class="fa-solid fa-share-nodes mr-1.5"></i> {{ __('Share This Article') }}
                </h4>
                <div class="flex flex-wrap gap-3">
                    @foreach($sharePlatforms as $platform)
                        <a href="{{ $platform['url'] }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-2 px-5 py-2.5 bg-slate-900 border border-slate-800 rounded-xl text-sm font-medium text-slate-300 transition-all hover:bg-[{{ $platform['color'] }}]/10 hover:border-[{{ $platform['color'] }}]/30 hover:text-[{{ $platform['color'] }}]">
                            <i class="{{ $platform['icon'] }}"></i> {{ $platform['name'] }}
                        </a>
                    @endforeach
                    <button onclick="navigator.clipboard.writeText(window.location.href); this.innerHTML='<i class=\'fa-solid fa-check\'></i> {{ __('Copied!') }}'; setTimeout(() => this.innerHTML='<i class=\'fa-solid fa-link\'></i> {{ __('Copy Link') }}', 2000)"
                            class="inline-flex items-center gap-2 px-5 py-2.5 bg-slate-900 border border-slate-800 rounded-xl text-sm font-medium text-slate-300 hover:bg-red-600/10 hover:border-red-500/30 hover:text-red-400 transition-all">
                        <i class="fa-solid fa-link"></i> {{ __('Copy Link') }}
                    </button>
                </div>
            </section>

            @if($relatedNews->count())
                <section>
                    <h3 class="text-xl font-bold mb-6 flex items-center gap-2">
                        <i class="fa-solid fa-fire text-red-500"></i> {{ __('Related Articles') }}
                    </h3>
                    <div class="grid sm:grid-cols-2 gap-5">
                        @foreach($relatedNews as $related)
                            @php $rTr = $related->translations->first(); @endphp
                            @if($rTr)
                                <a href="{{ route('news.show', ['locale' => $locale, 'news' => $related->id, 'slug' => $rTr->slug]) }}"
                                   class="group flex gap-4 p-4 bg-slate-900/60 border border-slate-800 rounded-xl hover:border-slate-700 transition-all">
                                    @if($related->image_path)
                                        <div class="w-24 h-20 rounded-lg overflow-hidden flex-shrink-0">
                                            <img src="{{ $related->image_url }}" alt="{{ $rTr->title }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy">
                                        </div>
                                    @else
                                        <div class="w-24 h-20 rounded-lg bg-slate-800 flex items-center justify-center flex-shrink-0">
                                            <i class="fa-solid fa-newspaper text-slate-700"></i>
                                        </div>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <h4 class="font-semibold text-sm leading-snug line-clamp-2 group-hover:text-red-400 transition-colors mb-1.5">{{ $rTr->title }}</h4>
                                        <div class="flex items-center gap-3 text-xs text-slate-500">
                                            @if($related->published_at)
                                                <span>{{ $related->published_at->diffForHumans() }}</span>
                                            @endif
                                            @if($related->category)
                                                <span class="text-red-400/70">{{ $related->category->name }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </a>
                            @endif
                        @endforeach
                    </div>
                </section>
            @endif
        </article>

        <aside class="lg:col-span-1 space-y-6">
            <x-ad slot="sidebar_ad" class="flex justify-center" />

            {{-- Latest News --}}
            @if(isset($latestNews) && $latestNews->count())
            <div class="bg-slate-900/60 border border-slate-800 rounded-2xl p-5 sticky top-20">
                <h3 class="font-bold text-sm uppercase tracking-wide text-slate-400 mb-4 flex items-center gap-2">
                    <i class="fa-solid fa-bolt text-amber-400"></i> {{ __('Latest News') }}
                </h3>
                <div class="space-y-4">
                    @foreach($latestNews->take(5) as $latest)
                        @php $lTr = $latest->translations->first(); @endphp
                        @if($lTr)
                        <a href="{{ route('news.show', ['locale' => $locale, 'news' => $latest->id, 'slug' => $lTr->slug]) }}"
                           class="group flex gap-3 {{ !$loop->last ? 'pb-4 border-b border-white/[0.04]' : '' }}">
                            @if($latest->image_path)
                                <div class="w-16 h-14 rounded-lg overflow-hidden flex-shrink-0">
                                    <img src="{{ $latest->image_url }}" alt="{{ $lTr->title }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy">
                                </div>
                            @else
                                <div class="w-16 h-14 rounded-lg bg-slate-800 flex items-center justify-center flex-shrink-0">
                                    <i class="fa-solid fa-newspaper text-slate-700 text-xs"></i>
                                </div>
                            @endif
                            <div class="min-w-0 flex-1">
                                <h4 class="font-medium text-xs leading-snug line-clamp-2 group-hover:text-red-400 transition-colors">{{ $lTr->title }}</h4>
                                @if($latest->published_at)
                                    <span class="text-[10px] text-slate-500 mt-1 block">{{ $latest->published_at->diffForHumans() }}</span>
                                @endif
                            </div>
                        </a>
                        @endif
                    @endforeach
                </div>

                <div class="mt-5 pt-4 border-t border-slate-800">
                    <a href="{{ route('news.index', ['locale' => $locale]) }}"
                       class="flex items-center justify-center gap-2 w-full px-4 py-2.5 bg-red-600/10 border border-red-500/20 text-red-400 text-sm font-medium rounded-xl hover:bg-red-600 hover:text-white hover:border-red-600 transition-all">
                        <i class="fa-solid fa-arrow-left text-xs"></i> {{ __('All News') }}
                    </a>
                </div>
            </div>
            @endif
        </aside>
    </div>
</div>

@endsection
