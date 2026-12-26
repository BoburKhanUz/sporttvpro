{{-- Jamoa FK orqali tanlanadi: qo'lda yozilgan nom saytda ko'rinmasdi. --}}
<label class="block text-sm font-medium text-slate-300 mb-1.5">{{ $label }} *</label>
<select name="{{ $name }}" required class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
    <option value="">—</option>
    @foreach($teamGroups as $sportName => $teams)
    <optgroup label="{{ $sportName }}">
        @foreach($teams as $team)
        <option value="{{ $team->id }}" @selected(old($name, $selected) == $team->id)>{{ $team->name }}</option>
        @endforeach
    </optgroup>
    @endforeach
</select>
@error($name) <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
