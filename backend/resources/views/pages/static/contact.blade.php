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
        <div class="absolute -bottom-40 -left-40 w-80 h-80 bg-blue-600/10 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10">
            <div class="text-center mb-10">
                <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-3 tracking-tight">{{ __('Contact Us') }}</h1>
                <p class="text-slate-400">{{ __('Your premium destination for live sports streaming and sports news from around the world.') }}</p>
            </div>

            <div class="grid gap-6 sm:grid-cols-2 mb-12">
                <div class="bg-slate-900/50 border border-slate-700/50 hover:border-red-500/30 rounded-2xl p-6 flex items-start gap-4 group transition-all duration-300 hover:shadow-lg hover:shadow-red-500/5 hover:-translate-y-1">
                    <div class="w-12 h-12 bg-red-600/10 rounded-xl flex items-center justify-center flex-shrink-0 border border-red-500/20 group-hover:bg-red-600/20 transition-colors">
                        <i class="fa-solid fa-bug text-red-400 text-lg"></i>
                    </div>
                    <div>
                        <h2 class="text-white font-semibold mb-1 group-hover:text-red-400 transition-colors">{{ __('Report Issue') }}</h2>
                        <p class="text-slate-500 text-sm leading-relaxed">{{ __('Broken streams, site bugs, technical problems') }}</p>
                    </div>
                </div>
                <div class="bg-slate-900/50 border border-slate-700/50 hover:border-red-500/30 rounded-2xl p-6 flex items-start gap-4 group transition-all duration-300 hover:shadow-lg hover:shadow-red-500/5 hover:-translate-y-1">
                    <div class="w-12 h-12 bg-red-600/10 rounded-xl flex items-center justify-center flex-shrink-0 border border-red-500/20 group-hover:bg-red-600/20 transition-colors">
                        <i class="fa-solid fa-shield text-red-400 text-lg"></i>
                    </div>
                    <div>
                        <h2 class="text-white font-semibold mb-1 group-hover:text-red-400 transition-colors">DMCA / Copyright</h2>
                        <p class="text-slate-500 text-sm leading-relaxed">{{ __('Copyright takedown requests — include "DMCA" in message') }}</p>
                    </div>
                </div>
            </div>

            @if(session('contact_success'))
            <div class="bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 px-5 py-4 rounded-2xl mb-8 flex items-start gap-3 shadow-lg shadow-emerald-500/5 animate-fade-in">
                <i class="fa-solid fa-circle-check mt-0.5 text-lg"></i>
                <div>
                    <h2 class="font-semibold text-emerald-300">{{ __('Success!') }}</h2>
                    <p class="text-sm text-emerald-400/80 mt-1">{{ __("Your message has been sent! We'll reply within 48 hours.") }}</p>
                </div>
            </div>
            @endif

            <form action="{{ route('contact.send', ['locale' => app()->getLocale()]) }}" method="POST" class="space-y-6">
                @csrf
                <div class="grid sm:grid-cols-2 gap-6">
                    <div class="space-y-2">
                        <label for="contact-name" class="block text-sm font-medium text-slate-300">{{ __('Full name') }}</label>
                        <div class="relative group">
                            <div class="absolute inset-y-0 start-0 ps-4 flex items-center pointer-events-none text-slate-500 group-focus-within:text-red-400 transition-colors">
                                <i class="fa-regular fa-user"></i>
                            </div>
                            <input type="text" id="contact-name" name="name" value="{{ old('name') }}" required
                                   class="w-full bg-slate-900/50 border border-slate-700/50 rounded-xl ps-11 pe-4 py-3 text-white placeholder-slate-500 focus:outline-none focus:border-red-500/50 focus:ring-1 focus:ring-red-500/50 transition-all shadow-inner"
                                   placeholder="{{ __('Your name') }}">
                        </div>
                        @error('name')<p class="text-red-400 text-xs font-medium">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-2">
                        <label for="contact-email" class="block text-sm font-medium text-slate-300">{{ __('Email') }}</label>
                        <div class="relative group">
                            <div class="absolute inset-y-0 start-0 ps-4 flex items-center pointer-events-none text-slate-500 group-focus-within:text-red-400 transition-colors">
                                <i class="fa-regular fa-envelope"></i>
                            </div>
                            <input type="email" id="contact-email" name="email" value="{{ old('email') }}" required
                                   class="w-full bg-slate-900/50 border border-slate-700/50 rounded-xl ps-11 pe-4 py-3 text-white placeholder-slate-500 focus:outline-none focus:border-red-500/50 focus:ring-1 focus:ring-red-500/50 transition-all shadow-inner"
                                   placeholder="your@email.com">
                        </div>
                        @error('email')<p class="text-red-400 text-xs font-medium">{{ $message }}</p>@enderror
                    </div>
                </div>
                
                <div class="space-y-2">
                    <label for="contact-subject" class="block text-sm font-medium text-slate-300">{{ __('Subject') }}</label>
                    <div class="relative group">
                        <div class="absolute inset-y-0 start-0 ps-4 flex items-center pointer-events-none text-slate-500 group-focus-within:text-red-400 transition-colors">
                            <i class="fa-solid fa-tag text-xs"></i>
                        </div>
                        <input type="text" id="contact-subject" name="subject" value="{{ old('subject') }}" required
                               class="w-full bg-slate-900/50 border border-slate-700/50 rounded-xl ps-11 pe-4 py-3 text-white placeholder-slate-500 focus:outline-none focus:border-red-500/50 focus:ring-1 focus:ring-red-500/50 transition-all shadow-inner"
                               placeholder="{{ __('How can we help?') }}">
                    </div>
                    @error('subject')<p class="text-red-400 text-xs font-medium">{{ $message }}</p>@enderror
                </div>
                
                <div class="space-y-2">
                    <label for="contact-message" class="block text-sm font-medium text-slate-300">{{ __('Message') }}</label>
                    <div class="relative group">
                        <div class="absolute top-4 start-4 pointer-events-none text-slate-500 group-focus-within:text-red-400 transition-colors">
                            <i class="fa-regular fa-comment-dots"></i>
                        </div>
                        <textarea id="contact-message" name="message" rows="5" required
                                  class="w-full bg-slate-900/50 border border-slate-700/50 rounded-xl ps-11 pe-4 py-3 text-white placeholder-slate-500 focus:outline-none focus:border-red-500/50 focus:ring-1 focus:ring-red-500/50 transition-all shadow-inner resize-y min-h-[120px]"
                                  placeholder="{{ __('Describe your issue or question...') }}">{{ old('message') }}</textarea>
                    </div>
                    @error('message')<p class="text-red-400 text-xs font-medium">{{ $message }}</p>@enderror
                </div>
                
                <div class="pt-4">
                    <button type="submit"
                            class="w-full sm:w-auto px-8 py-3.5 bg-red-600 hover:bg-red-500 text-white font-semibold rounded-xl transition-all shadow-lg shadow-red-600/20 hover:shadow-red-500/40 hover:-translate-y-0.5 flex items-center justify-center gap-2">
                        <i class="fa-regular fa-paper-plane"></i>
                        {{ __('Send Message') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
