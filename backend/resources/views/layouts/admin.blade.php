<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') — SPORTTV.PRO</title>
    <script src="https://cdn.ckeditor.com/ckeditor5/41.4.2/classic/ckeditor.js"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .ck-dark .ck.ck-editor__main>.ck-editor__editable { background: #1e293b; color: #e2e8f0; border-color: #334155; min-height: 400px; }
        .ck-dark .ck.ck-editor__top .ck-sticky-panel .ck-toolbar { background: #0f172a; border-color: #334155; }
        .ck-dark .ck.ck-toolbar .ck-toolbar__items .ck.ck-button { color: #94a3b8; }
        .ck-dark .ck.ck-toolbar .ck-toolbar__items .ck.ck-button:hover { background: #1e293b; color: #f1f5f9; }
        .ck-dark .ck.ck-editor__editable:focus { border-color: #ef4444; box-shadow: 0 0 0 1px #ef4444; }
        .ck-dark .ck.ck-toolbar .ck-toolbar__separator { background: #334155; }
    </style>
</head>
<body class="bg-slate-950 text-slate-100 font-sans min-h-screen antialiased">

<div class="flex min-h-screen" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">
    {{-- Sidebar --}}
    <div class="fixed inset-0 z-40 bg-black/60 lg:hidden" x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"></div>
    <aside id="admin-menu" class="w-64 bg-slate-900 border-r border-slate-800 flex-shrink-0 max-lg:hidden max-lg:fixed max-lg:inset-y-0 max-lg:left-0 max-lg:z-50 max-lg:overflow-y-auto"
           :class="{ 'max-lg:hidden': !sidebarOpen }">
        <div class="p-6">
            <a href="{{ route('admin.dashboard') }}" class="text-xl font-bold">
                SPORTTV<span class="text-red-500">.PRO</span>
                <span class="block text-xs text-slate-500 font-normal mt-1">{{ __('Admin Panel') }}</span>
            </a>
        </div>

        <nav class="px-4 pb-6 space-y-1">
            <a href="{{ route('admin.dashboard') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.dashboard') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-chart-line w-5 text-center"></i> {{ __('Dashboard') }}
            </a>

            <p class="px-4 pt-4 pb-2 text-xs font-semibold text-slate-600 uppercase tracking-wider">{{ __('Content') }}</p>

            <a href="{{ route('admin.channels.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.channels.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-tv w-5 text-center"></i> {{ __('Channels') }}
            </a>
            <a href="{{ route('admin.streams.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.streams.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-tower-broadcast w-5 text-center"></i> {{ __('Streams') }}
            </a>
            <a href="{{ route('admin.news.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.news.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-newspaper w-5 text-center"></i> {{ __('News') }}
            </a>
            <a href="{{ route('admin.matches.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.matches.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-futbol w-5 text-center"></i> {{ __('Matches') }}
            </a>

            <p class="px-4 pt-4 pb-2 text-xs font-semibold text-slate-600 uppercase tracking-wider">{{ __('Taxonomy') }}</p>

            <a href="{{ route('admin.sports-categories.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.sports-categories.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-trophy w-5 text-center"></i> {{ __('Sports Categories') }}
            </a>
            <a href="{{ route('admin.leagues.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.leagues.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-list-ol w-5 text-center"></i> {{ __('Leagues') }}
            </a>
            <a href="{{ route('admin.news-categories.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.news-categories.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-folder-open w-5 text-center"></i> {{ __('News Categories') }}
            </a>
            {{-- RSS manbalar: ilgari config faylida edi, ya'ni manba qo'shish
                 uchun deploy kerak bo'lardi. Nosog'lom manbalar soni
                 yonidagi belgida ko'rinadi. --}}
            <a href="{{ route('admin.news-sources.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.news-sources.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-rss w-5 text-center"></i> {{ __('RSS Sources') }}
                @php $unhealthySources = \App\Models\NewsSource::unhealthy()->count(); @endphp
                @if($unhealthySources > 0)
                    <span class="ml-auto px-1.5 py-0.5 text-[10px] font-bold rounded bg-red-500/20 text-red-400">
                        {{ $unhealthySources }}
                    </span>
                @endif
            </a>

            <p class="px-4 pt-4 pb-2 text-xs font-semibold text-slate-600 uppercase tracking-wider">{{ __('System') }}</p>

            <a href="{{ route('admin.languages.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.languages.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-globe w-5 text-center"></i> {{ __('Languages') }}
            </a>

            <a href="{{ route('admin.ads.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.ads.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-rectangle-ad w-5 text-center"></i> {{ __('Ads') }}
            </a>

            <a href="{{ route('admin.users.index') }}"
               class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200
                      {{ request()->routeIs('admin.users.*') ? 'bg-red-600 text-white shadow-lg shadow-red-600/20' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}">
                <i class="fa-solid fa-users w-5 text-center"></i> {{ __('Users') }}
            </a>

            <div class="pt-4 space-y-1">
                <a href="{{ route('home', ['locale' => 'en']) }}"
                   class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-500 hover:text-white hover:bg-slate-800 transition-all duration-200"
                   target="_blank" rel="noopener noreferrer">
                    <i class="fa-solid fa-arrow-up-right-from-square w-5 text-center"></i> {{ __('View Site') }}
                </a>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit"
                            class="flex items-center gap-3 w-full px-4 py-2.5 rounded-xl text-sm font-medium text-red-400 hover:text-white hover:bg-red-600/20 transition-all duration-200">
                        <i class="fa-solid fa-right-from-bracket w-5 text-center"></i> {{ __('Logout') }}
                    </button>
                </form>
            </div>
        </nav>
    </aside>

    {{-- Main content --}}
    <div class="flex-1 min-w-0 flex flex-col">
        {{-- Top bar --}}
        <header class="bg-slate-900/50 border-b border-slate-800 px-4 sm:px-6 py-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" class="lg:hidden w-10 h-10 flex-shrink-0 rounded-lg bg-slate-800 text-slate-300" aria-controls="admin-menu"
                        aria-label="{{ __('Menu') }}" :aria-expanded="sidebarOpen" @click="sidebarOpen = true"><i class="fa-solid fa-bars"></i></button>
                <h1 class="text-lg font-semibold break-words min-w-0">@yield('title', __('Dashboard'))</h1>
            </div>
            <div class="flex flex-wrap items-center gap-3 sm:gap-4">
                {{-- Language Switcher --}}
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" class="flex items-center gap-1.5 px-3 py-1.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-sm text-slate-300 transition-colors">
                        <i class="fa-solid fa-globe text-xs text-slate-500"></i>
                        <span>{{ strtoupper(app()->getLocale()) }}</span>
                        <i class="fa-solid fa-chevron-down text-[10px] text-slate-500"></i>
                    </button>
                    <div x-show="open" @click.away="open = false" x-transition
                         class="absolute right-0 mt-2 w-36 bg-slate-800 border border-slate-700 rounded-xl shadow-xl z-50 py-1 overflow-hidden">
                        @foreach(['en' => 'English', 'uz' => "O'zbekcha", 'ru' => 'Русский', 'es' => 'Español', 'ar' => 'العربية'] as $code => $name)
                        <form action="{{ route('admin.locale', $code) }}" method="POST">
                            @csrf
                            <button type="submit" class="w-full text-left px-4 py-2 text-sm transition-colors flex items-center justify-between
                                {{ app()->getLocale() === $code ? 'bg-red-600/20 text-red-400' : 'text-slate-300 hover:bg-slate-700' }}">
                                {{ $name }}
                                @if(app()->getLocale() === $code)
                                <i class="fa-solid fa-check text-xs"></i>
                                @endif
                            </button>
                        </form>
                        @endforeach
                    </div>
                </div>
                @yield('actions')
            </div>
        </header>

        {{-- Flash messages --}}
        @if(session('success'))
        <div class="mx-6 mt-4 bg-emerald-900/50 border border-emerald-700 text-emerald-200 px-4 py-3 rounded-lg">
            {{ session('success') }}
        </div>
        @endif
        @if(session('error'))
        <div class="mx-6 mt-4 bg-red-900/50 border border-red-700 text-red-200 px-4 py-3 rounded-lg">
            {{ session('error') }}
        </div>
        @endif
        @if($errors->any())
        <div class="mx-6 mt-4 bg-red-900/50 border border-red-700 text-red-200 px-4 py-3 rounded-lg">
            <p class="font-semibold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> {{ __('Please fix the following errors:') }}</p>
            <ul class="list-disc list-inside text-sm space-y-0.5">
                @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        {{-- Page content --}}
        <main class="flex-1 p-4 sm:p-6">
            @yield('content')
        </main>
    </div>
</div>

@stack('scripts')
</body>
</html>
