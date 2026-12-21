@extends('layouts.admin')
@section('title', __('Edit Stream'))

@section('content')
<form action="{{ route('admin.streams.update', $stream) }}" method="POST" class="space-y-6">
    @csrf
    @method('PUT')

    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 grid lg:grid-cols-2 gap-5">
        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Channel') }} *</label>
            <select name="channel_id" required class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm">
                @foreach($channels as $channel)
                <option value="{{ $channel->id }}" {{ old('channel_id', $stream->channel_id) == $channel->id ? 'selected' : '' }}>{{ $channel->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Label') }} *</label>
            <input type="text" name="label" value="{{ old('label', $stream->label) }}" required class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm">
        </div>
        <div class="lg:col-span-2">
            <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Stream URL') }} *</label>
            <input type="url" name="url" value="{{ old('url', $stream->url) }}" required class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm font-mono">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Quality') }}</label>
            <input type="text" name="quality" value="{{ old('quality', $stream->quality) }}" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Priority') }}</label>
            <input type="number" name="priority" min="0" value="{{ old('priority', $stream->priority) }}" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm">
        </div>
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="hidden" name="is_primary" value="0">
            <input type="checkbox" name="is_primary" value="1" {{ old('is_primary', $stream->is_primary) ? 'checked' : '' }} class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500">
            <span class="text-sm text-slate-300">{{ __('Primary Stream') }}</span>
        </label>
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $stream->is_active) ? 'checked' : '' }} class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500">
            <span class="text-sm text-slate-300">{{ __('Active') }}</span>
        </label>
    </div>

    <div class="flex items-center gap-3">
        <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-xl transition-colors">
            <i class="fa-solid fa-check mr-1"></i> {{ __('Save Changes') }}
        </button>
        <a href="{{ route('admin.streams.index') }}" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-xl transition-colors">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection
