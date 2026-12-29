@extends('layouts.admin')
@section('title', __('Edit Language') . ': ' . $language->name)

@section('content')

<form action="{{ route('admin.languages.update', $language) }}" method="POST" class="max-w-2xl">
    @csrf @method('PUT')

    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-5">
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Language Code') }} *</label>
                <input type="text" name="code" value="{{ old('code', $language->code) }}" required maxlength="2"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                @error('code') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Direction') }} *</label>
                <select name="direction" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
                    <option value="ltr" {{ old('direction', $language->direction) === 'ltr' ? 'selected' : '' }}>LTR</option>
                    <option value="rtl" {{ old('direction', $language->direction) === 'rtl' ? 'selected' : '' }}>RTL</option>
                </select>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Name') }} *</label>
                <input type="text" name="name" value="{{ old('name', $language->name) }}" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
                @error('name') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Native Name') }}</label>
                <input type="text" name="native_name" value="{{ old('native_name', $language->native_name) }}"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
            </div>
        </div>

        <div class="flex items-center gap-6">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="hidden" name="status" value="0">
                <input type="checkbox" name="status" value="1" {{ old('status', $language->status) ? 'checked' : '' }}
                       class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                <span class="text-sm text-slate-300">{{ __('Active') }}</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="hidden" name="is_default" value="0">
                <input type="checkbox" name="is_default" value="1" {{ old('is_default', $language->is_default) ? 'checked' : '' }}
                       class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                <span class="text-sm text-slate-300">{{ __('Default Language') }}</span>
            </label>
        </div>
    </div>

    <div class="flex items-center gap-3 mt-6">
        <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-xl transition-colors">
            {{ __('Update Language') }}
        </button>
        <a href="{{ route('admin.languages.index') }}" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-xl transition-colors">
            {{ __('Cancel') }}
        </a>
    </div>
</form>

@endsection
