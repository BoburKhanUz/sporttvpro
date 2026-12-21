@extends('layouts.admin')
@section('title', __('Add Match'))

@section('content')
<form action="{{ route('admin.matches.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
    @csrf

    {{-- Match Info --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
        <h3 class="text-lg font-semibold mb-5 flex items-center gap-2">
            <i class="fa-solid fa-futbol text-red-400"></i> {{ __('Match Information') }}
        </h3>
        <div class="grid lg:grid-cols-2 gap-5">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Home Team') }} *</label>
                <input type="text" name="home_team" value="{{ old('home_team') }}" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="e.g. Manchester United">
                @error('home_team') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Away Team') }} *</label>
                <input type="text" name="away_team" value="{{ old('away_team') }}" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="e.g. Liverpool">
                @error('away_team') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Home Team Logo') }}</label>
                <input type="file" name="home_team_logo" accept="image/*"
                       class="w-full text-sm text-slate-400 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:bg-slate-800 file:text-slate-300 hover:file:bg-slate-700">
                @error('home_team_logo') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Away Team Logo') }}</label>
                <input type="file" name="away_team_logo" accept="image/*"
                       class="w-full text-sm text-slate-400 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:bg-slate-800 file:text-slate-300 hover:file:bg-slate-700">
                @error('away_team_logo') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('League / Tournament') }}</label>
                <input type="text" name="league" value="{{ old('league') }}"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="e.g. Premier League">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Venue') }}</label>
                <input type="text" name="venue" value="{{ old('venue') }}"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="e.g. Old Trafford">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Sports Category') }}</label>
                <select name="sports_category_id" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
                    <option value="">— {{ __('Select Sport') }} —</option>
                    @foreach($sports as $sport)
                    <option value="{{ $sport->id }}" {{ old('sports_category_id') == $sport->id ? 'selected' : '' }}>{{ $sport->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Primary Channel') }}</label>
                <select name="channel_id" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
                    <option value="">— {{ __('Select Channel') }} —</option>
                    @foreach($channels as $ch)
                    <option value="{{ $ch->id }}" {{ old('channel_id') == $ch->id ? 'selected' : '' }}>{{ $ch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Kickoff Date & Time') }} *</label>
                <input type="datetime-local" name="kickoff_at" value="{{ old('kickoff_at') }}" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                @error('kickoff_at') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Status') }} *</label>
                <select name="status" required class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
                    <option value="scheduled" {{ old('status', 'scheduled') === 'scheduled' ? 'selected' : '' }}>{{ __('Scheduled') }}</option>
                    <option value="live" {{ old('status') === 'live' ? 'selected' : '' }}>{{ __('Live') }}</option>
                    <option value="finished" {{ old('status') === 'finished' ? 'selected' : '' }}>{{ __('Finished') }}</option>
                    <option value="postponed" {{ old('status') === 'postponed' ? 'selected' : '' }}>{{ __('Postponed') }}</option>
                    <option value="cancelled" {{ old('status') === 'cancelled' ? 'selected' : '' }}>{{ __('Cancelled') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Score') }}</label>
                <input type="text" name="score" value="{{ old('score') }}"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="e.g. 2 - 1">
            </div>
            <label class="flex items-center gap-2 cursor-pointer pt-7">
                <input type="hidden" name="is_featured" value="0">
                <input type="checkbox" name="is_featured" value="1" {{ old('is_featured') ? 'checked' : '' }}
                       class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                <span class="text-sm text-slate-300">{{ __('Featured Match') }}</span>
            </label>
            <div class="lg:col-span-2">
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Description') }}</label>
                <textarea name="description" rows="3"
                          class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">{{ old('description') }}</textarea>
            </div>
        </div>
    </div>

    {{-- Broadcast Channels --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
        <h3 class="text-lg font-semibold mb-4 flex items-center gap-2">
            <i class="fa-solid fa-tower-broadcast text-red-400"></i> {{ __('Additional Broadcast Channels') }}
        </h3>
        <p class="text-xs text-slate-500 mb-4">{{ __('Select channels that will also broadcast this match (in addition to the primary channel).') }}</p>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($channels as $ch)
            <label class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl bg-slate-800/50 hover:bg-slate-800 cursor-pointer transition-colors">
                <input type="checkbox" name="broadcast_channels[]" value="{{ $ch->id }}"
                       {{ in_array($ch->id, old('broadcast_channels', [])) ? 'checked' : '' }}
                       class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                <span class="text-sm text-slate-300">{{ $ch->name }}</span>
            </label>
            @endforeach
        </div>
    </div>

    {{-- SEO --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
        <h3 class="text-lg font-semibold mb-5 flex items-center gap-2">
            <i class="fa-solid fa-magnifying-glass text-red-400"></i> {{ __('SEO') }}
        </h3>
        <div class="grid gap-5">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Meta Title') }}</label>
                <input type="text" name="meta_title" value="{{ old('meta_title') }}"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="{{ __('Auto-generated if empty') }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Meta Description') }}</label>
                <textarea name="meta_description" rows="2"
                          class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                          placeholder="{{ __('Auto-generated if empty') }}">{{ old('meta_description') }}</textarea>
            </div>
        </div>
    </div>

    {{-- Actions --}}
    <div class="flex items-center gap-3">
        <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-xl transition-colors">
            <i class="fa-solid fa-check mr-1"></i> {{ __('Create Match') }}
        </button>
        <a href="{{ route('admin.matches.index') }}" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-xl transition-colors">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection
