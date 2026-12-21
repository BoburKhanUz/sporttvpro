{{-- Premium Header --}}
<header class="sticky top-0 z-50" x-data="{ mobileOpen: false }">
    {{-- Top accent line --}}
    <div class="h-[2px] bg-gradient-to-r from-transparent via-red-500 to-transparent"></div>

    <div class="glass-strong">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16 lg:h-[68px]">
                {{-- Logo --}}
                <a href="{{ route('home', ['locale' => app()->getLocale()]) }}"
                   class="flex items-center gap-2.5 group flex-shrink-0">
                    <div class="relative w-10 h-10 bg-gradient-to-br from-red-500 to-red-700 rounded-xl flex items-center justify-center shadow-lg shadow-red-500/25 group-hover:shadow-red-500/40 transition-all duration-300 group-hover:scale-105">
                        <svg class="w-5 h-5 text-white" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M19 5h-2V4a1 1 0 00-1-1H8a1 1 0 00-1 1v1H5a2 2 0 00-2 2v1c0 2.55 1.92 4.63 4.39 4.94A5.01 5.01 0 0011 15.9V18H9a1 1 0 000 2h6a1 1 0 000-2h-2v-2.1a5.01 5.01 0 003.61-2.96C19.08 12.63 21 10.55 21 8V7a2 2 0 00-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z"/>
                        </svg>
                        <div class="absolute inset-0 rounded-xl bg-white/10 opacity-0 group-hover:opacity-100 transition-opacity"></div>
                    </div>
                    <div class="flex flex-col">
                        <span class="text-lg font-extrabold tracking-tight leading-none">
                            <span class="text-white">SPORT</span><span class="text-red-500">TV</span><span class="text-slate-500 font-medium">.PRO</span>
                        </span>
                        <span class="text-[9px] font-medium uppercase tracking-[0.2em] text-slate-500 leading-none mt-0.5">{{ __('Live Sports Platform') }}</span>
                    </div>
                </a>

                {{-- Center Navigation --}}
                <nav class="hidden lg:flex items-center bg-slate-800/40 rounded-xl p-1 border border-slate-700/30">
                    <a href="{{ route('home', ['locale' => app()->getLocale()]) }}"
                       class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200
                              {{ request()->routeIs('home') ? 'bg-red-600 text-white shadow-lg shadow-red-600/25' : 'text-slate-400 hover:text-white hover:bg-white/5' }}">
                        <i class="fa-solid fa-house text-xs"></i> {{ __('Home') }}
                    </a>
                    <a href="{{ route('live.index', ['locale' => app()->getLocale()]) }}"
                       class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200
                              {{ request()->routeIs('live.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/25' : 'text-slate-400 hover:text-white hover:bg-white/5' }}">
                        <span class="relative flex h-2 w-2"><span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span><span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span></span>
                        {{ __('Live TV') }}
                    </a>
                    <a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}"
                       class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200
                              {{ request()->routeIs('matches.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/25' : 'text-slate-400 hover:text-white hover:bg-white/5' }}">
                        <i class="fa-solid fa-futbol text-xs"></i> {{ __('Matches') }}
                    </a>
                    <a href="{{ route('news.index', ['locale' => app()->getLocale()]) }}"
                       class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200
                              {{ request()->routeIs('news.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/25' : 'text-slate-400 hover:text-white hover:bg-white/5' }}">
                        <i class="fa-solid fa-newspaper text-xs"></i> {{ __('News') }}
                    </a>
                </nav>

                {{-- Right side --}}
                <div class="flex items-center gap-2">
                    @include('components.language-switcher')

                    {{-- Mobile menu button --}}
                    <button x-on:click="mobileOpen = !mobileOpen"
                            class="lg:hidden p-2.5 rounded-xl text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
                            :class="{ 'bg-white/5 text-white': mobileOpen }">
                        <svg x-show="!mobileOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                        <svg x-show="mobileOpen" x-cloak class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Mobile menu --}}
    <div x-show="mobileOpen" x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-2"
         class="lg:hidden glass-strong border-t border-white/5">
        <nav class="max-w-7xl mx-auto px-4 sm:px-6 py-4 flex flex-col gap-1">
            <a href="{{ route('home', ['locale' => app()->getLocale()]) }}"
               class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium {{ request()->routeIs('home') ? 'bg-red-600 text-white' : 'text-slate-300 hover:bg-white/5' }}">
                <i class="fa-solid fa-house w-5 text-center"></i> {{ __('Home') }}
            </a>
            <a href="{{ route('live.index', ['locale' => app()->getLocale()]) }}"
               class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium {{ request()->routeIs('live.*') ? 'bg-red-600 text-white' : 'text-slate-300 hover:bg-white/5' }}">
                <i class="fa-solid fa-tower-broadcast w-5 text-center text-red-500"></i> {{ __('Live TV') }}
            </a>
            <a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}"
               class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium {{ request()->routeIs('matches.*') ? 'bg-red-600 text-white' : 'text-slate-300 hover:bg-white/5' }}">
                <i class="fa-solid fa-futbol w-5 text-center"></i> {{ __('Matches') }}
            </a>
            <a href="{{ route('news.index', ['locale' => app()->getLocale()]) }}"
               class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium {{ request()->routeIs('news.*') ? 'bg-red-600 text-white' : 'text-slate-300 hover:bg-white/5' }}">
                <i class="fa-solid fa-newspaper w-5 text-center"></i> {{ __('News') }}
            </a>
        </nav>
    </div>
</header>
