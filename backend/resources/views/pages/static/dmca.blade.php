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
            <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-3 tracking-tight">{{ __('DMCA Policy') }}</h1>
            <p class="text-slate-400 text-sm md:text-base mb-10 border-b border-slate-700/50 pb-6">{{ __('Updated') }}: <span class="text-slate-300 font-medium">{{ \Illuminate\Support\Carbon::parse(config('site.legal_updated'))->isoFormat('LL') }}</span></p>

            <div class="space-y-8 text-slate-300 leading-relaxed text-sm md:text-base">
                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <div class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm"><i class="fa-solid fa-copyright"></i></div>
                        {{ __('Copyright Notice') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('SPORTTV.PRO respects the intellectual property rights of others. We do not host, upload, or store any video content. Our platform indexes publicly available third-party streams.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <div class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm"><i class="fa-solid fa-file-signature"></i></div>
                        {{ __('Filing a DMCA Takedown Notice') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p class="mb-4">{{ __('If you believe that content linked on SPORTTV.PRO infringes your copyright, please send a written notification containing:') }}</p>
                        <ul class="space-y-3">
                            <li class="flex items-start gap-3"><i class="fa-solid fa-check text-red-400 mt-1.5 text-xs"></i> <span>{{ __('Your physical or electronic signature') }}</span></li>
                            <li class="flex items-start gap-3"><i class="fa-solid fa-check text-red-400 mt-1.5 text-xs"></i> <span>{{ __('Identification of the copyrighted work claimed to be infringed') }}</span></li>
                            <li class="flex items-start gap-3"><i class="fa-solid fa-check text-red-400 mt-1.5 text-xs"></i> <span>{{ __('The URL(s) on SPORTTV.PRO where the allegedly infringing content appears') }}</span></li>
                            <li class="flex items-start gap-3"><i class="fa-solid fa-check text-red-400 mt-1.5 text-xs"></i> <span>{{ __('Your contact information (address, phone, email)') }}</span></li>
                            <li class="flex items-start gap-3"><i class="fa-solid fa-check text-red-400 mt-1.5 text-xs"></i> <span>{{ __('A statement that you have a good faith belief the use is not authorized') }}</span></li>
                            <li class="flex items-start gap-3"><i class="fa-solid fa-check text-red-400 mt-1.5 text-xs"></i> <span>{{ __('A statement that the information is accurate and you are authorized to act') }}</span></li>
                        </ul>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <div class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm"><i class="fa-solid fa-stopwatch"></i></div>
                        {{ __('Response Time') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('We will review all valid DMCA notices within 48 hours and remove links to infringing content promptly upon verification.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <div class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm"><i class="fa-solid fa-paper-plane"></i></div>
                        {{ __('Submit DMCA Notice') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{!! __('Please use our :linkcontact form:/link to submit DMCA takedown requests. Please include "DMCA" in the subject.', ['link' => '<a href="' . route('contact', ['locale' => app()->getLocale()]) . '" class="text-red-400 hover:text-red-300 underline underline-offset-4 decoration-red-500/30 hover:decoration-red-400 transition-all">', '/link' => '</a>']) !!}</p>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
