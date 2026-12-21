<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Admin Login') }} — SPORTTV.PRO</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-[#060918] text-white antialiased">

<div class="min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-sm">
        {{-- Logo --}}
        <div class="text-center mb-8">
            <a href="/" class="inline-flex items-center gap-2 text-2xl font-extrabold tracking-tight">
                <span class="text-red-500">SPORT</span><span class="text-white">TV</span><span class="text-slate-500 text-lg">.PRO</span>
            </a>
            <p class="text-slate-500 text-sm mt-2">{{ __('Admin Panel') }}</p>
        </div>

        {{-- Form --}}
        <form method="POST" action="{{ route('admin.login.submit') }}"
              class="bg-slate-900/60 border border-slate-800 rounded-2xl p-6 space-y-5">
            @csrf

            {{-- Error --}}
            @if($errors->any())
            <div class="px-4 py-3 bg-red-500/10 border border-red-500/20 rounded-xl text-sm text-red-400">
                {{ $errors->first() }}
            </div>
            @endif

            {{-- Email --}}
            <div>
                <label for="email" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Email') }}</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors">
            </div>

            {{-- Password --}}
            <div>
                <label for="password" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Password') }}</label>
                <input type="password" id="password" name="password" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors">
            </div>

            {{-- Remember --}}
            <div class="flex items-center gap-2">
                <input type="checkbox" id="remember" name="remember"
                       class="w-4 h-4 rounded border-slate-700 bg-slate-800 text-red-500 focus:ring-red-500">
                <label for="remember" class="text-sm text-slate-400">{{ __('Remember me') }}</label>
            </div>

            {{-- Submit --}}
            <button type="submit"
                    class="w-full px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-xl transition-colors">
                {{ __('Sign In') }}
            </button>
        </form>
    </div>
</div>

</body>
</html>
