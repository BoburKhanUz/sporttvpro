@extends('layouts.admin')
@section('title', 'Kodni tahrirlash — ' . $adNetwork->name)

@section('content')

<div class="mb-6">
    <a href="{{ route('admin.ads.show', $adNetwork) }}" class="text-sm text-slate-400 hover:text-white transition-colors">
        <i class="fa-solid fa-arrow-left mr-1"></i> {{ $adNetwork->name }}
    </a>
</div>

<form action="{{ route('admin.ads.update-placement', [$adNetwork, $placement]) }}" method="POST" class="max-w-3xl">
    @csrf @method('PUT')

    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-5">
        <h3 class="font-bold text-lg border-b border-slate-800 pb-3">
            <i class="fa-solid fa-pen-to-square text-blue-400 mr-2"></i> Reklama kodini tahrirlash
        </h3>

        <div class="bg-slate-800/50 border border-slate-700/50 rounded-xl p-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 flex items-center justify-center rounded-lg bg-slate-700 text-slate-400">
                    @switch($placement->slot->key ?? '')
                        @case('header_banner')   <i class="fa-solid fa-heading"></i> @break
                        @case('footer_banner')   <i class="fa-solid fa-shoe-prints"></i> @break
                        @case('sidebar_ad')      <i class="fa-solid fa-table-columns"></i> @break
                        @case('player_below')    <i class="fa-solid fa-play"></i> @break
                        @case('in_article')      <i class="fa-solid fa-newspaper"></i> @break
                        @case('home_mid')        <i class="fa-solid fa-house"></i> @break
                        @default                 <i class="fa-solid fa-rectangle-ad"></i>
                    @endswitch
                </div>
                <div>
                    <p class="text-sm font-medium text-white">{{ $placement->slot->name ?? '—' }}</p>
                    <p class="text-xs text-slate-500 font-mono">{{ $placement->slot->key ?? '—' }}</p>
                </div>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">Reklama kodi (HTML/JS) <span class="text-red-400">*</span></label>
            <textarea name="ad_code" rows="12" required
                      class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm font-mono focus:ring-2 focus:ring-red-500 focus:border-transparent">{{ old('ad_code', $placement->ad_code) }}</textarea>
            @error('ad_code') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
        </div>

        <label class="relative inline-flex items-center gap-3 cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="sr-only peer" {{ old('is_active', $placement->is_active) ? 'checked' : '' }}>
            <div class="w-11 h-6 bg-slate-700 rounded-full peer-checked:bg-emerald-600 peer-focus:ring-2 peer-focus:ring-emerald-500 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
            <span class="text-sm text-slate-300">Faol holat</span>
        </label>
    </div>

    <div class="flex items-center gap-3 mt-6">
        <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
            <i class="fa-solid fa-check mr-1"></i> Saqlash
        </button>
        <a href="{{ route('admin.ads.show', $adNetwork) }}" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-lg transition-colors">
            Bekor qilish
        </a>
    </div>
</form>

@endsection
