@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
    <div class="mb-8">
        <a href="{{ route('home', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors flex items-center gap-2 w-fit group">
            <i class="fa-solid fa-arrow-left rtl:rotate-180 text-xs group-hover:-translate-x-1 transition-transform"></i> {{ __('Home') }}
        </a>
    </div>

    <div class="mb-12 text-center relative">
        <div class="absolute inset-0 bg-red-500/10 blur-3xl -z-10 rounded-full w-48 h-48 mx-auto"></div>
        <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-4 tracking-tight">{{ __('Help Center') }}</h1>
        <p class="text-slate-400 text-sm md:text-base max-w-2xl mx-auto">{{ __('Find answers to the most common questions about SPORTTV.PRO') }}</p>
    </div>

    <div class="space-y-4 relative z-10" x-data="{ open: null }">
        @php
        $faqs = [
            ['q' => __('Why is a stream not loading?'), 'a' => __('Streams may go offline temporarily when the broadcast ends or the source has issues. Try clicking "Try Next" in the player to switch to an alternative stream. If all streams are unavailable, the broadcast may have ended.')],
            ['q' => __('Which browsers are supported?'), 'a' => __('SPORTTV.PRO works best on modern browsers: Chrome 90+, Firefox 88+, Safari 14+, and Edge 90+. HLS streaming requires a browser with Media Source Extensions support. Some older browsers may not support HLS playback.')],
            ['q' => __('Why is the video quality low?'), 'a' => __('Video quality depends on the source stream and your internet connection. We offer multiple stream options when available — use the stream selector in the player to try a different quality option.')],
            ['q' => __('Can I watch on mobile?'), 'a' => __('Yes! SPORTTV.PRO is fully responsive and works on mobile browsers. For the best experience on iOS, use Safari. On Android, Chrome works best.')],
            ['q' => __('How do I change the language?'), 'a' => __('Use the language switcher in the header or footer to change your language. The site supports English, Русский, Español, العربية, and O\'zbekcha.')],
            ['q' => __('Are the streams free?'), 'a' => __('Yes, all streams on SPORTTV.PRO are free to watch. We are supported by advertising.')],
            ['q' => __('How do I report a broken stream?'), 'a' => __('Use our Contact Us page to report broken streams. Please include the channel name and the time you noticed the issue.')],
            ['q' => __('Do you have an app?'), 'a' => __('Currently SPORTTV.PRO is available as a web application only. Our mobile-optimized website works great on all devices.')],
        ];
        @endphp

        @foreach($faqs as $i => $faq)
        <div class="bg-slate-800/40 backdrop-blur-sm border border-slate-700/50 rounded-2xl overflow-hidden hover:border-red-500/30 transition-all duration-300"
             :class="open === {{ $i }} ? 'ring-1 ring-red-500/50 bg-slate-800/80 shadow-lg shadow-red-500/5' : ''">
            <button @click="open = open === {{ $i }} ? null : {{ $i }}"
                    type="button" :aria-expanded="open === {{ $i }}" aria-controls="faq-{{ $i }}"
                    class="w-full flex items-center justify-between px-6 py-5 text-start group">
                <span class="font-semibold text-white group-hover:text-red-400 transition-colors"
                      :class="open === {{ $i }} ? 'text-red-400' : ''">
                    {{ $faq['q'] }}
                </span>
                <div class="w-8 h-8 rounded-full bg-white/5 flex items-center justify-center flex-shrink-0 group-hover:bg-red-500/20 transition-colors"
                     :class="open === {{ $i }} ? 'bg-red-500/20 text-red-400' : 'text-slate-400'">
                    <i class="fa-solid fa-chevron-down text-sm transition-transform duration-300"
                       :class="open === {{ $i }} ? 'rotate-180' : ''"></i>
                </div>
            </button>
            <div x-show="open === {{ $i }}" id="faq-{{ $i }}"
                 class="px-6 pb-6 text-slate-400 text-sm md:text-base leading-relaxed">
                {{ $faq['a'] }}
            </div>
        </div>
        @endforeach
    </div>

    <div class="mt-12 relative overflow-hidden rounded-3xl p-8 md:p-10 text-center flex flex-col items-center justify-center group">
        <div class="absolute inset-0 bg-gradient-to-br from-red-600/20 to-slate-900/80 border border-red-500/20 rounded-3xl group-hover:border-red-500/40 transition-colors duration-500"></div>
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCI+PGNpcmNsZSBjeD0iMiIgY3k9IjIiIHI9IjIiIGZpbGw9InJnYmEoMjU1LDI1NSwyNTUsMC4wMykiLz48L3N2Zz4=')] opacity-50"></div>
        
        <div class="relative z-10 w-16 h-16 bg-red-600/20 rounded-2xl flex items-center justify-center mb-5 border border-red-500/30">
            <i class="fa-solid fa-headset text-2xl text-red-400"></i>
        </div>
        <h2 class="relative z-10 text-xl font-bold text-white mb-2">{{ __('Still need help?') }}</h2>
        <p class="relative z-10 text-slate-400 mb-6 max-w-md">{{ __('Our support team is ready to assist you with any other questions you may have.') }}</p>
        
        <a href="{{ route('contact', ['locale' => app()->getLocale()]) }}"
           class="relative z-10 inline-flex items-center gap-2 px-8 py-3 bg-red-600 hover:bg-red-500 text-white font-semibold rounded-xl transition-all shadow-lg shadow-red-600/20 hover:shadow-red-500/40 hover:-translate-y-0.5">
            <i class="fa-solid fa-envelope text-sm"></i>
            {{ __('Contact Us') }}
        </a>
    </div>
</div>
@endsection
