{{-- Premium News Card --}}
{{-- Usage: @include('components.news-card', ['news' => $newsItem, 'tr' => $translation]) --}}

@if($tr)
<a href="{{ route('news.show', ['locale' => app()->getLocale(), 'news' => $news->id, 'slug' => $tr->slug]) }}"
   class="group relative rounded-2xl overflow-hidden card-hover h-full flex flex-col">
    <div class="absolute inset-0 rounded-2xl bg-gradient-to-br from-slate-800/50 to-slate-900/80 border border-white/[0.06] group-hover:border-red-500/20 transition-all duration-300"></div>

    <div class="relative flex flex-col flex-1">
        {{-- Image --}}
        <div class="relative overflow-hidden aspect-[16/10] flex-shrink-0">
            @if($news->image_path)
                <img src="{{ $news->image_url }}" loading="lazy"
                     alt="{{ $tr->title }}"
                     class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700"
                     loading="lazy">
                <div class="absolute inset-0 bg-gradient-to-t from-black/40 to-transparent"></div>
            @else
                <div class="w-full h-full bg-gradient-to-br from-slate-800 to-slate-900 flex items-center justify-center">
                    <i class="fa-solid fa-newspaper text-3xl text-slate-700"></i>
                </div>
            @endif

            {{-- Category badge --}}
            @if($news->category)
            <span class="absolute top-3 left-3 px-3 py-1 bg-red-600/90 backdrop-blur-sm text-white text-[11px] font-bold rounded-lg uppercase tracking-wider">
                {{ $news->category->name }}
            </span>
            @endif

            {{-- Featured badge --}}
            @if($news->is_featured)
            <span class="absolute top-3 right-3 px-2.5 py-1 bg-amber-500/90 backdrop-blur-sm text-black text-[11px] font-bold rounded-lg flex items-center gap-1">
                <i class="fa-solid fa-star text-[9px]"></i> {{ __('Featured') }}
            </span>
            @endif
        </div>

        {{-- Content --}}
        <div class="p-5 flex flex-col flex-1">
            <h3 class="font-bold text-[15px] leading-snug mb-2 group-hover:text-red-400 transition-colors line-clamp-2">
                {{ $tr->title }}
            </h3>

            @if($tr->excerpt)
            <p class="text-slate-500 text-sm line-clamp-2 mb-4 leading-relaxed">{{ $tr->excerpt }}</p>
            @endif

            <div class="flex items-center justify-between text-xs mt-auto">
                @if($news->published_at)
                <time datetime="{{ $news->published_at->toISOString() }}" class="text-slate-600 flex items-center gap-1.5">
                    <i class="fa-regular fa-clock text-[10px]"></i>
                    {{ $news->published_at->diffForHumans() }}
                </time>
                @endif

                @if($news->sport)
                <span class="px-2 py-1 bg-white/[0.04] text-slate-500 rounded-lg border border-white/[0.04] text-[11px] font-medium">{{ $news->sport->name }}</span>
                @endif
            </div>
        </div>
    </div>
</a>
@endif
