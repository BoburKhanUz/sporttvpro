<label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('League / Tournament') }}</label>
<select name="league_id" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
    <option value="">—</option>
    @foreach($leagues as $league)
    <option value="{{ $league->id }}" @selected(old('league_id', $selected) == $league->id)>{{ $league->name }}</option>
    @endforeach
</select>
@error('league_id') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
