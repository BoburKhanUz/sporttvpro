{{-- Premium Footer --}}
<footer class="relative mt-16">
    {{-- Top gradient line --}}
    <div class="h-px bg-gradient-to-r from-transparent via-red-500/30 to-transparent"></div>

    <div class="bg-[#050815]">
        {{-- Main footer content --}}
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 lg:py-16">
            <div class="grid md:grid-cols-2 lg:grid-cols-12 gap-10 lg:gap-8">
                {{-- Brand --}}
                <div class="lg:col-span-4">
                    <a href="{{ route('home', ['locale' => app()->getLocale()]) }}" class="flex items-center gap-2.5 w-fit group">
                        <div class="w-10 h-10 bg-gradient-to-br from-red-500 to-red-700 rounded-xl flex items-center justify-center shadow-lg shadow-red-500/15 group-hover:shadow-red-500/30 transition-shadow">
                            <svg class="w-5 h-5 text-white" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M19 5h-2V4a1 1 0 00-1-1H8a1 1 0 00-1 1v1H5a2 2 0 00-2 2v1c0 2.55 1.92 4.63 4.39 4.94A5.01 5.01 0 0011 15.9V18H9a1 1 0 000 2h6a1 1 0 000-2h-2v-2.1a5.01 5.01 0 003.61-2.96C19.08 12.63 21 10.55 21 8V7a2 2 0 00-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z"/>
                            </svg>
                        </div>
                        <span class="text-lg font-extrabold">
                            <span class="text-white">SPORT</span><span class="text-red-500">TV</span><span class="text-slate-500 font-medium">.PRO</span>
                        </span>
                    </a>
                    <p class="text-slate-500 text-sm mt-4 max-w-xs leading-relaxed">
                        {{ __('Your premium destination for live sports streaming and sports news from around the world.') }}
                    </p>
                    @php $social = config('site.social'); @endphp
                    @if(array_filter($social))
                    <div class="flex items-center gap-2 mt-5">
                        @if($social['twitter'])
                        <a href="{{ $social['twitter'] }}" target="_blank" rel="noopener" aria-label="Twitter"
                           class="w-9 h-9 rounded-xl bg-white/[0.04] hover:bg-red-600 flex items-center justify-center text-slate-500 hover:text-white transition-all duration-200 border border-white/[0.04] hover:border-red-600">
                            <i class="fa-brands fa-x-twitter text-sm"></i>
                        </a>
                        @endif
                        @if($social['youtube'])
                        <a href="{{ $social['youtube'] }}" target="_blank" rel="noopener" aria-label="YouTube"
                           class="w-9 h-9 rounded-xl bg-white/[0.04] hover:bg-red-600 flex items-center justify-center text-slate-500 hover:text-white transition-all duration-200 border border-white/[0.04] hover:border-red-600">
                            <i class="fa-brands fa-youtube text-sm"></i>
                        </a>
                        @endif
                        @if($social['telegram'])
                        <a href="{{ $social['telegram'] }}" target="_blank" rel="noopener" aria-label="Telegram"
                           class="w-9 h-9 rounded-xl bg-white/[0.04] hover:bg-red-600 flex items-center justify-center text-slate-500 hover:text-white transition-all duration-200 border border-white/[0.04] hover:border-red-600">
                            <i class="fa-brands fa-telegram text-sm"></i>
                        </a>
                        @endif
                        @if($social['instagram'])
                        <a href="{{ $social['instagram'] }}" target="_blank" rel="noopener" aria-label="Instagram"
                           class="w-9 h-9 rounded-xl bg-white/[0.04] hover:bg-red-600 flex items-center justify-center text-slate-500 hover:text-white transition-all duration-200 border border-white/[0.04] hover:border-red-600">
                            <i class="fa-brands fa-instagram text-sm"></i>
                        </a>
                        @endif
                    </div>
                    @endif
                </div>

                {{-- Quick Links --}}
                <div class="lg:col-span-2">
                    <h4 class="text-sm font-semibold text-white mb-4 uppercase tracking-wider">{{ __('Platform') }}</h4>
                    <ul class="space-y-2.5">
                        <li><a href="{{ route('live.index', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors flex items-center gap-2"><i class="fa-solid fa-tower-broadcast w-4 text-[10px]"></i> {{ __('Live TV') }}</a></li>
                        <li><a href="{{ route('matches.index', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors flex items-center gap-2"><i class="fa-solid fa-futbol w-4 text-[10px]"></i> {{ __('Matches') }}</a></li>
                        <li><a href="{{ route('standings.index', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors flex items-center gap-2"><i class="fa-solid fa-list-ol w-4 text-[10px]"></i> {{ __('Standings') }}</a></li>
                        <li><a href="{{ route('news.index', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors flex items-center gap-2"><i class="fa-solid fa-newspaper w-4 text-[10px]"></i> {{ __('Sports News') }}</a></li>
                    </ul>
                </div>

                {{-- Support --}}
                <div class="lg:col-span-2">
                    <h4 class="text-sm font-semibold text-white mb-4 uppercase tracking-wider">{{ __('Support') }}</h4>
                    <ul class="space-y-2.5">
                        <li><a href="{{ route('help', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors">{{ __('Help Center') }}</a></li>
                        <li><a href="{{ route('contact', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors">{{ __('Contact Us') }}</a></li>
                        <li><a href="{{ route('contact', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors">{{ __('Report Issue') }}</a></li>
                    </ul>
                </div>

                {{-- Languages --}}
                <div class="lg:col-span-4">
                    <h4 class="text-sm font-semibold text-white mb-4 uppercase tracking-wider flex items-center gap-2">
                        <i class="fa-solid fa-globe text-[10px]"></i> {{ __('Languages') }}
                    </h4>
                    <div class="flex flex-wrap gap-2">
                        @if(isset($enabledLanguages))
                            @foreach($enabledLanguages as $lang)
                            <a href="/{{ $lang->code }}"
                               class="px-3 py-1.5 rounded-lg text-xs font-medium transition-all duration-200
                                      {{ app()->getLocale() === $lang->code
                                          ? 'bg-red-600/15 text-red-400 border border-red-500/20'
                                          : 'bg-white/[0.03] text-slate-500 border border-white/[0.04] hover:text-white hover:bg-white/[0.06]' }}">
                                {{ $lang->native_name ?? $lang->name }}
                            </a>
                            @endforeach
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- Bottom bar --}}
        <div class="border-t border-white/[0.04]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col md:flex-row items-center justify-between gap-4">
                <p class="text-xs text-slate-600">&copy; {{ date('Y') }} SPORTTV.PRO — {{ __('All rights reserved.') }}</p>
                <div class="flex items-center gap-6 text-xs text-slate-600">
                    <a href="{{ route('privacy', ['locale' => app()->getLocale()]) }}" class="hover:text-red-400 transition-colors">{{ __('Privacy Policy') }}</a>
                    <a href="{{ route('terms', ['locale' => app()->getLocale()]) }}" class="hover:text-red-400 transition-colors">{{ __('Terms of Service') }}</a>
                    <a href="{{ route('dmca', ['locale' => app()->getLocale()]) }}" class="hover:text-red-400 transition-colors">{{ __('DMCA') }}</a>
                </div>
            </div>
        </div>
    </div>
</footer>
