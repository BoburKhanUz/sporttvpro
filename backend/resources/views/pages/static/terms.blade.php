@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
    <div class="mb-8">
        <a href="{{ route('home', ['locale' => app()->getLocale()]) }}" class="text-sm text-slate-500 hover:text-red-400 transition-colors flex items-center gap-2 w-fit group">
            <i class="fa-solid fa-arrow-left rtl:rotate-180 text-xs group-hover:-translate-x-1 transition-transform"></i> {{ __('Home') }}
        </a>
    </div>

    <div class="relative bg-slate-800/40 backdrop-blur-md border border-slate-700/50 rounded-3xl p-8 lg:p-12 overflow-hidden shadow-2xl">
        {{-- Decorative background glow --}}
        <div class="absolute -top-40 -right-40 w-80 h-80 bg-red-600/10 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10">
            <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-3 tracking-tight">{{ __('Terms of Service') }}</h1>
            <p class="text-slate-400 text-sm md:text-base mb-10 border-b border-slate-700/50 pb-6">{{ __('Updated') }}: <span class="text-slate-300 font-medium">{{ \Illuminate\Support\Carbon::parse(config('site.legal_updated'))->isoFormat('LL') }}</span></p>

            <div class="space-y-8 text-slate-300 leading-relaxed text-sm md:text-base">
                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">1</span> 
                        {{ __('Acceptance of Terms') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('By accessing SPORTTV.PRO, you agree to be bound by these Terms of Service. If you do not agree with any part of these terms, please do not use our service.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">2</span> 
                        {{ __('Use of Service') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p class="mb-3">{{ __('SPORTTV.PRO provides links to publicly available live sports streams. We do not host any video content on our servers. All streams are sourced from third-party providers.') }}</p>
                        <p>{{ __('You agree to use the service only for personal, non-commercial purposes and not to use any automated tools to access or scrape our content.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">3</span> 
                        {{ __('Content Disclaimer') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('We do not guarantee the availability, quality, or legality of any stream linked on our platform. Streams may become unavailable at any time. We are not responsible for the content displayed on third-party streaming sources.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">4</span> 
                        {{ __('Intellectual Property') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{!! __('Sports broadcasts may be protected by copyright. SPORTTV.PRO only indexes publicly available streams. If you believe a stream infringes your copyright, please refer to our :linkDMCA policy:/link.', ['link' => '<a href="' . route('dmca', ['locale' => app()->getLocale()]) . '" class="text-red-400 hover:text-red-300 underline underline-offset-4 decoration-red-500/30 hover:decoration-red-400 transition-all">', '/link' => '</a>']) !!}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">5</span> 
                        {{ __('Limitation of Liability') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('SPORTTV.PRO is provided "as is" without any warranties. We are not liable for any damages arising from use or inability to use the service, stream interruptions, or third-party content.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">6</span> 
                        {{ __('Changes to Terms') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('We reserve the right to modify these terms at any time. Continued use of the service after changes constitutes acceptance of the new terms.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">7</span> 
                        {{ __('Contact') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{!! __('For questions about these terms, please use our :linkcontact form:/link.', ['link' => '<a href="' . route('contact', ['locale' => app()->getLocale()]) . '" class="text-red-400 hover:text-red-300 underline underline-offset-4 decoration-red-500/30 hover:decoration-red-400 transition-all">', '/link' => '</a>']) !!}</p>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
