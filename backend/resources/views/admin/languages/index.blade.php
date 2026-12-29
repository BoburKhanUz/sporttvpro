@extends('layouts.admin')
@section('title', __('Languages'))

@section('actions')
<a href="{{ route('admin.languages.create') }}" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
    <i class="fa-solid fa-plus"></i> {{ __('Add Language') }}
</a>
@endsection

@section('content')

<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Code') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Name') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Native') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Direction') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Status') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Default') }}</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-slate-400 uppercase">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @forelse($languages as $language)
            <tr class="hover:bg-slate-800/30">
                <td class="px-6 py-4 font-mono font-bold text-red-400">{{ $language->code }}</td>
                <td class="px-6 py-4">{{ $language->name }}</td>
                <td class="px-6 py-4 text-slate-400">{{ $language->native_name }}</td>
                <td class="px-6 py-4">
                    <span class="px-2 py-1 rounded text-xs {{ $language->direction === 'rtl' ? 'bg-amber-500/20 text-amber-400' : 'bg-slate-700 text-slate-300' }}">
                        {{ strtoupper($language->direction) }}
                    </span>
                </td>
                <td class="px-6 py-4">
                    <span class="px-2 py-1 rounded text-xs {{ $language->status ? 'bg-emerald-500/20 text-emerald-400' : 'bg-red-500/20 text-red-400' }}">
                        {{ $language->status ? __('Active') : __('Disabled') }}
                    </span>
                </td>
                <td class="px-6 py-4">
                    @if($language->is_default)
                    <span class="px-2 py-1 bg-blue-500/20 text-blue-400 rounded text-xs">{{ __('Default') }}</span>
                    @endif
                </td>
                <td class="px-6 py-4 text-right">
                    <a href="{{ route('admin.languages.edit', $language) }}" class="text-slate-400 hover:text-white transition-colors">{{ __('Edit') }}</a>
                    @unless($language->is_default)
                    <form action="{{ route('admin.languages.destroy', $language) }}" method="POST" class="inline ml-3">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-red-400 hover:text-red-300 transition-colors"
                                onclick="return confirm({{ Js::from(__('Are you sure?')) }})">{{ __('Delete') }}</button>
                    </form>
                    @endunless
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="px-6 py-16 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <i class="fa-solid fa-globe text-4xl text-slate-700"></i>
                        <p class="text-slate-400 font-medium">{{ __('No languages configured yet') }}</p>
                        <a href="{{ route('admin.languages.create') }}" class="text-red-400 hover:text-red-300 text-sm">
                            <i class="fa-solid fa-plus"></i> {{ __('Add your first language') }}
                        </a>
                    </div>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($languages->hasPages())
<div class="mt-4">{{ $languages->links() }}</div>
@endif

@endsection
