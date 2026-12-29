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
            <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-3 tracking-tight">{{ __('Privacy Policy') }}</h1>
            <p class="text-slate-400 text-sm md:text-base mb-10 border-b border-slate-700/50 pb-6">{{ __('Updated') }}: <span class="text-slate-300 font-medium">{{ \Illuminate\Support\Carbon::parse(config('site.legal_updated'))->isoFormat('LL') }}</span></p>

            <div class="space-y-8 text-slate-300 leading-relaxed text-sm md:text-base">
                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">1</span> 
                        {{ __('Information We Collect') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p class="mb-3">{{ __('SPORTTV.PRO collects minimal data necessary to provide our live sports streaming service. We collect anonymized session identifiers for analytics purposes, browser type and operating system for compatibility, and pages visited and streams watched for improving our service.') }}</p>
                        {{-- {!! !!} SHART: o'rin egallagich <strong> tegiga aylanadi, {{ }} esa
                             uni ekranlab, sahifada `<strong class="text-white">not</strong>` degan
                             MATNNI ko'rsatardi. Mazmun — qattiq yozilgan tarjima satri va qattiq
                             yozilgan HTML, foydalanuvchi kiritmasi yo'q, shuning uchun xavfsiz
                             (quyidagi :link bloklari ham aynan shunday). --}}
                        <p>{!! __('We do :strongnot:/strong collect personally identifiable information from visitors who browse the site without registering.', ['strong' => '<strong class="text-white">', '/strong' => '</strong>']) !!}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">2</span> 
                        {{ __('How We Use Your Information') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('We use collected data to improve site performance and user experience, analyze which streams and content are most popular, detect and prevent abuse, and serve geographically relevant advertisements.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">3</span> 
                        {{ __('Cookies') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('SPORTTV.PRO uses essential cookies for session management and language preferences. Analytics cookies are anonymized — the last octet of your IP address is zeroed before storage. We do not use tracking cookies for advertising targeting.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">4</span> 
                        {{ __('Third-Party Services') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('We may display advertisements served by third-party networks. These networks may use cookies according to their own privacy policies. We use GeoIP services to detect your country for ad targeting — only your anonymized IP is used.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">5</span> 
                        {{ __('Data Retention') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('Anonymized analytics events are retained for 30 days, then automatically deleted. Aggregated statistics (without any identifying information) may be kept longer for trend analysis.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">6</span> 
                        {{ __('Your Rights') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{{ __('You have the right to know what data we hold about you, request deletion of your data, and opt out of non-essential cookies. Since we collect minimal data and anonymize IPs, most users have no personally identifiable data on our servers.') }}</p>
                    </div>
                </section>

                <section class="group">
                    <h2 class="text-xl font-bold text-white mb-4 flex items-center gap-3 group-hover:text-red-400 transition-colors">
                        <span class="w-8 h-8 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center text-sm">7</span> 
                        {{ __('Contact') }}
                    </h2>
                    <div class="bg-slate-900/40 rounded-2xl p-6 border border-slate-700/30">
                        <p>{!! __('For privacy-related inquiries, please use our :linkcontact form:/link.', ['link' => '<a href="' . route('contact', ['locale' => app()->getLocale()]) . '" class="text-red-400 hover:text-red-300 underline underline-offset-4 decoration-red-500/30 hover:decoration-red-400 transition-all">', '/link' => '</a>']) !!}</p>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
