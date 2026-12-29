@extends('layouts.admin')
@section('title', __('Channels'))

@section('actions')
<a href="{{ route('admin.channels.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
    <i class="fa-solid fa-plus"></i> {{ __('Add Channel') }}
</a>
@endsection

@section('content')

<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Channel') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Country') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Language') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Sport') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Streams') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Priority') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Status') }}</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-slate-400 uppercase">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @forelse($channels as $channel)
            <tr class="hover:bg-slate-800/30">
                <td class="px-6 py-4">
                    <div class="flex items-center gap-3">
                        @if($channel->logo_url)
                        <img src="{{ $channel->logo_url }}" class="w-8 h-8 rounded-lg object-cover" alt="{{ $channel->name }}" loading="lazy">
                        @else
                        <div class="w-8 h-8 rounded-lg bg-slate-800 flex items-center justify-center">
                            <i class="fa-solid fa-tv text-slate-500 text-xs"></i>
                        </div>
                        @endif
                        <div>
                            <p class="font-semibold">{{ $channel->name }}</p>
                            <p class="text-xs text-slate-500 font-mono">{{ $channel->slug }}</p>
                        </div>
                    </div>
                </td>
                <td class="px-6 py-4 text-slate-400">
                    @if($channel->country_code)
                    <span class="inline-flex items-center gap-1.5">
                        <span class="fi fi-{{ strtolower($channel->country_code) }}"></span>
                        {{ $channel->country_name ?? $channel->country_code }}
                    </span>
                    @else
                    <span class="text-slate-600">—</span>
                    @endif
                </td>
                <td class="px-6 py-4 text-slate-400">{{ $channel->broadcast_language ?? '—' }}</td>
                <td class="px-6 py-4 text-slate-400">{{ $channel->sport?->name ?? '—' }}</td>
                <td class="px-6 py-4">
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs {{ $channel->streams_count > 0 ? 'bg-blue-500/20 text-blue-400' : 'bg-slate-700 text-slate-500' }}">
                        <i class="fa-solid fa-tower-broadcast"></i> {{ $channel->streams_count }}
                    </span>
                </td>
                <td class="px-6 py-4">{{ $channel->priority }}</td>
                <td class="px-6 py-4">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-1 rounded text-xs {{ $channel->is_active ? 'bg-emerald-500/20 text-emerald-400' : 'bg-red-500/20 text-red-400' }}">
                            {{ $channel->is_active ? __('Active') : __('Inactive') }}
                        </span>
                        @if($channel->is_featured)
                        <span class="px-2 py-1 rounded text-xs bg-amber-500/20 text-amber-400">
                            <i class="fa-solid fa-star"></i>
                        </span>
                        @endif
                    </div>
                </td>
                <td class="px-6 py-4 text-right">
                    <div class="flex items-center justify-end gap-2">
                        <a href="{{ route('admin.channels.edit', $channel) }}" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs transition-colors">
                            <i class="fa-solid fa-pen-to-square"></i> {{ __('Edit') }}
                        </a>
                        <form action="{{ route('admin.channels.destroy', $channel) }}" method="POST" class="inline">
                            @csrf @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-500/10 hover:bg-red-500/20 text-red-400 text-xs transition-colors" onclick="return confirm({{ Js::from(__('Delete this channel and all its streams?')) }})">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="px-6 py-16 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <i class="fa-solid fa-tv text-4xl text-slate-700"></i>
                        <p class="text-slate-400 font-medium">{{ __('No channels yet') }}</p>
                        <a href="{{ route('admin.channels.create') }}" class="text-red-400 hover:text-red-300 text-sm">
                            <i class="fa-solid fa-plus"></i> {{ __('Create your first channel') }}
                        </a>
                    </div>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($channels->hasPages())
<div class="mt-4">{{ $channels->links() }}</div>
@endif

@endsection
