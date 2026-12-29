@extends('layouts.admin')
@section('title', __('Add Sports Category'))

@section('content')
<form action="{{ route('admin.sports-categories.store') }}" method="POST" class="max-w-2xl" x-data="{ catName: '{{ old('name', '') }}' }">
    @csrf
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-5">
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Name') }} *</label>
                <input type="text" name="name" value="{{ old('name') }}" required x-model="catName" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
                @error('name') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Slug') }} <span class="text-xs text-slate-500">({{ __('auto') }})</span></label>
                <input type="text" name="slug" :value="catName.toLowerCase().replace(/[^\w\s-]/g,'').replace(/[\s_]+/g,'-').replace(/^-+|-+$/g,'')"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm font-mono focus:ring-2 focus:ring-red-500" placeholder="auto-generated">
                @error('slug') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Icon (FA class, e.g. fa-futbol)') }}</label>
                <input type="text" name="icon" value="{{ old('icon') }}" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500" placeholder="fa-futbol">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Sort Order') }}</label>
                <input type="number" name="sort_order" value="{{ old('sort_order', 0) }}" min="0" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
            </div>
        </div>
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
            <span class="text-sm text-slate-300">{{ __('Active') }}</span>
        </label>
    </div>
    <div class="flex items-center gap-3 mt-6">
        <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-xl transition-colors"><i class="fa-solid fa-check mr-1"></i> {{ __('Create Category') }}</button>
        <a href="{{ route('admin.sports-categories.index') }}" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-xl transition-colors">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection
