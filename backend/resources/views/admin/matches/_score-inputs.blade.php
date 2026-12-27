{{-- Ikkita son: sayt hisobni home_score/away_score dan oladi, "2-1" matnidan emas. --}}
<label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Score') }}</label>
<div class="flex items-center gap-2">
    <input type="number" name="home_score" min="0" max="255" value="{{ old('home_score', $home) }}" aria-label="{{ __('Home Team') }}"
           class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
    <span class="text-slate-500">–</span>
    <input type="number" name="away_score" min="0" max="255" value="{{ old('away_score', $away) }}" aria-label="{{ __('Away Team') }}"
           class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
</div>
@error('home_score') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
@error('away_score') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
