{{-- Import tegmaydigan guruhlar. Belgilansa saqlashda qulf yechiladi. --}}
@php
    $lockLabels = [
        'home_team' => __('Home Team'),
        'away_team' => __('Away Team'),
        'league' => __('League / Tournament'),
        'score' => __('Score'),
        'status' => __('Status'),
        'kickoff' => __('Kickoff Date & Time'),
        'venue' => __('Venue'),
        'sport' => __('Sports Category'),
    ];
@endphp
<div class="bg-amber-500/5 border border-amber-500/30 rounded-2xl p-6">
    <h3 class="text-lg font-semibold mb-2 flex items-center gap-2">
        <i class="fa-solid fa-lock text-amber-400"></i> {{ __('Locked from import') }}
    </h3>
    <p class="text-xs text-slate-400 mb-4">{{ __('These fields were edited by hand, so automatic updates skip them. Tick a field to unlock it; the next import may overwrite it.') }}</p>
    <div class="flex flex-wrap gap-3">
        @foreach($match->locked_fields as $group)
        <label class="flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-800/50 hover:bg-slate-800 cursor-pointer text-sm text-slate-300">
            <input type="checkbox" name="unlock[]" value="{{ $group }}" @checked(in_array($group, (array) old('unlock', []), true))
                   class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
            {{ __('Unlock') }}: {{ $lockLabels[$group] ?? $group }}
        </label>
        @endforeach
    </div>
    @error('unlock.*') <p class="text-red-400 text-xs mt-2">{{ $message }}</p> @enderror
</div>
