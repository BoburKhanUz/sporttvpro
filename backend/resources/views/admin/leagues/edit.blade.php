@extends('layouts.admin')

@section('title', $league->name)

@section('content')
<div class="max-w-3xl space-y-6">
    <div class="flex items-center gap-3">
        <a href="{{ route('admin.leagues.index') }}" class="text-slate-500 hover:text-white transition-colors">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <h1 class="text-2xl font-bold text-white">{{ $league->name }}</h1>
    </div>

    <form method="POST" action="{{ route('admin.leagues.update', $league->id) }}"
          class="bg-slate-900/60 border border-slate-800 rounded-xl p-6 space-y-5">
        @csrf
        @method('PUT')

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label for="current_season" class="block text-sm font-medium text-slate-300 mb-1.5">Mavsum</label>
                <input type="text" id="current_season" name="current_season" required maxlength="9"
                       value="{{ old('current_season', $league->current_season) }}"
                       class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                              focus:border-red-500 focus:outline-none">
                @if($pending = $league->pendingSeason())
                    <p class="text-xs text-amber-400 mt-1">Manbada yangi mavsum: {{ $pending }}</p>
                @endif
                <p class="text-xs text-slate-500 mt-1">
                    Yangi jadval kelguncha saytda o'tgan mavsum ko'rinib turadi.
                </p>
                @error('current_season') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="sort_order" class="block text-sm font-medium text-slate-300 mb-1.5">Tartib</label>
                <input type="number" id="sort_order" name="sort_order" min="0" required
                       value="{{ old('sort_order', $league->sort_order) }}"
                       class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                              focus:border-red-500 focus:outline-none">
                @error('sort_order') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex flex-wrap gap-6">
            @foreach(['is_active' => 'Faol', 'has_standings' => "Jadvali bor"] as $field => $label)
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="{{ $field }}" value="1"
                           @checked($errors->any() ? old($field) : $league->{$field})
                           class="rounded bg-slate-800 border-slate-700 text-red-600 focus:ring-red-500">
                    <span class="text-sm text-slate-300">{{ $label }}</span>
                </label>
            @endforeach
        </div>

        <div class="flex items-center gap-3 pt-6 border-t border-slate-800">
            <button type="submit"
                    class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">
                Saqlash
            </button>
            <a href="{{ route('admin.leagues.index') }}"
               class="px-4 py-2 text-slate-400 hover:text-white text-sm transition-colors">Bekor qilish</a>
        </div>
    </form>
</div>
@endsection
