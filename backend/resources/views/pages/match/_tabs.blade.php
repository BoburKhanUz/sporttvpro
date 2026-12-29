{{-- O'yinlar / Natijalar va sport filtri — ikkala sahifada bir xil. $routeName — joriy sahifa. --}}
<div class="border-b border-white/[0.04] bg-[#0a0d1a]">
    <nav aria-label="{{ __('Matches') }}" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex gap-6">
        @foreach(['matches.index' => __('Matches'), 'matches.results' => __('Results')] as $tabRoute => $tabLabel)
        <a href="{{ route($tabRoute, array_filter(['locale' => app()->getLocale(), 'sport' => $activeSport?->slug])) }}"
           @if($tabRoute === $routeName) aria-current="page" @endif
           class="py-3 text-sm font-semibold border-b-2 transition-colors {{ $tabRoute === $routeName ? 'border-red-500 text-white' : 'border-transparent text-slate-400 hover:text-white' }}">{{ $tabLabel }}</a>
        @endforeach
    </nav>
</div>

{{-- Sport Filter Tabs --}}
@if(isset($sportsCategories) && $sportsCategories->count())
<div class="border-b border-white/[0.04] bg-[#080b16]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center gap-1 overflow-x-auto scrollbar-hidden py-3">
            <a href="{{ route($routeName, ['locale' => app()->getLocale()]) }}"
               class="flex-shrink-0 px-4 py-2 rounded-lg text-xs font-semibold transition-all
                      {{ !($activeSport ?? false) ? 'bg-red-600 text-white' : 'text-slate-400 hover:text-white hover:bg-white/[0.04]' }}">
                {{ __('All') }}
            </a>
            @foreach($sportsCategories as $sport)
            <a href="{{ route($routeName, ['locale' => app()->getLocale(), 'sport' => $sport->slug]) }}"
               class="flex-shrink-0 inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold transition-all
                      {{ ($activeSport ?? false) && $activeSport->id === $sport->id ? 'bg-red-600 text-white' : 'text-slate-400 hover:text-white hover:bg-white/[0.04]' }}">
                <i class="fa-solid {{ $sport->icon ?? 'fa-medal' }} text-[10px]"></i>
                {{ $sport->name }}
            </a>
            @endforeach
        </div>
    </div>
</div>
@endif
