@extends('layouts.admin')
@section('title', __('Streams'))

@section('actions')
<a href="{{ route('admin.streams.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
    <i class="fa-solid fa-plus"></i> {{ __('Add Stream') }}
</a>
@endsection

@section('content')
<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Channel') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Label') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Quality') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Priority') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Status') }}</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-slate-400 uppercase">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @forelse($streams as $stream)
            <tr class="hover:bg-slate-800/30">
                <td class="px-6 py-4">{{ $stream->channel?->name ?? '—' }}</td>
                <td class="px-6 py-4">
                    <p class="font-semibold">{{ $stream->label }}</p>
                    <p class="text-xs text-slate-500 font-mono truncate max-w-md">{{ $stream->url }}</p>
                </td>
                <td class="px-6 py-4 text-slate-400">{{ $stream->quality ?: '—' }}</td>
                <td class="px-6 py-4">{{ $stream->priority }}</td>
                <td class="px-6 py-4">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-1 rounded text-xs {{ $stream->is_active ? 'bg-emerald-500/20 text-emerald-400' : 'bg-red-500/20 text-red-400' }}">
                            {{ $stream->is_active ? __('Active') : __('Inactive') }}
                        </span>
                        @if($stream->is_primary)
                        <span class="px-2 py-1 rounded text-xs bg-blue-500/20 text-blue-400">{{ __('Primary') }}</span>
                        @endif
                    </div>
                </td>
                <td class="px-6 py-4 text-right">
                    <div class="flex items-center justify-end gap-2">
                        <a href="{{ route('admin.streams.edit', $stream) }}" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs transition-colors">
                            <i class="fa-solid fa-pen-to-square"></i> {{ __('Edit') }}
                        </a>
                        <form action="{{ route('admin.streams.destroy', $stream) }}" method="POST" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-500/10 hover:bg-red-500/20 text-red-400 text-xs transition-colors" onclick="return confirm({{ Js::from(__('Delete this stream?')) }})">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="px-6 py-16 text-center text-slate-400">{{ __('No streams yet.') }}</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($streams->hasPages())
<div class="mt-4">{{ $streams->links() }}</div>
@endif
@endsection
