@extends('layouts.admin')
@section('title', __('Sports Categories'))

@section('actions')
<a href="{{ route('admin.sports-categories.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors"><i class="fa-solid fa-plus"></i> {{ __('Add Category') }}</a>
@endsection

@section('content')
<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Icon') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Name') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Slug') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Order') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Status') }}</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-slate-400 uppercase">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @forelse($categories as $cat)
            <tr class="hover:bg-slate-800/30">
                <td class="px-6 py-4 text-xl text-red-400"><i class="fa-solid {{ $cat->icon }}"></i></td>
                <td class="px-6 py-4 font-semibold">{{ $cat->name }}</td>
                <td class="px-6 py-4 font-mono text-sm text-slate-400">{{ $cat->slug }}</td>
                <td class="px-6 py-4">{{ $cat->sort_order }}</td>
                <td class="px-6 py-4">
                    <span class="px-2 py-1 rounded text-xs {{ $cat->is_active ? 'bg-emerald-500/20 text-emerald-400' : 'bg-red-500/20 text-red-400' }}">
                        {{ $cat->is_active ? __('Active') : __('Inactive') }}
                    </span>
                </td>
                <td class="px-6 py-4 text-right">
                    <a href="{{ route('admin.sports-categories.edit', $cat) }}" class="text-slate-400 hover:text-white">{{ __('Edit') }}</a>
                    <form action="{{ route('admin.sports-categories.destroy', $cat) }}" method="POST" class="inline ml-3">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-red-400 hover:text-red-300" onclick="return confirm({{ Js::from(__('Delete?')) }})">{{ __('Delete') }}</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="px-6 py-16 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <i class="fa-solid fa-trophy text-4xl text-slate-700"></i>
                        <p class="text-slate-400 font-medium">{{ __('No sports categories yet') }}</p>
                        <a href="{{ route('admin.sports-categories.create') }}" class="text-red-400 hover:text-red-300 text-sm">
                            <i class="fa-solid fa-plus"></i> {{ __('Create your first category') }}
                        </a>
                    </div>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($categories->hasPages())
<div class="mt-4">{{ $categories->links() }}</div>
@endif
@endsection
