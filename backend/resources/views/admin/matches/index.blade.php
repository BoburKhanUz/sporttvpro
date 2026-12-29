@extends('layouts.admin')
@section('title', __('Matches'))

@section('actions')
<a href="{{ route('admin.matches.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
    <i class="fa-solid fa-plus"></i> Add Match
</a>
@endsection

@section('content')

{{-- Filters --}}
<form method="GET" class="flex flex-wrap gap-2 mb-5">
    <input type="text" name="q" value="{{ request('q') }}"
           placeholder="Jamoa yoki liga..."
           class="px-3 py-1.5 bg-slate-800 border border-slate-700 rounded-lg text-sm text-white placeholder-slate-500 focus:outline-none focus:border-red-500 w-48">

    <select name="status" class="px-3 py-1.5 bg-slate-800 border border-slate-700 rounded-lg text-sm text-white focus:outline-none focus:border-red-500">
        <option value="">Barcha statuslar</option>
        <option value="scheduled" @selected(request('status')==='scheduled')>Scheduled</option>
        <option value="live"      @selected(request('status')==='live')>Live</option>
        <option value="finished"  @selected(request('status')==='finished')>Finished</option>
        <option value="postponed" @selected(request('status')==='postponed')>Postponed</option>
        <option value="cancelled" @selected(request('status')==='cancelled')>Cancelled</option>
    </select>

    <select name="sport" class="px-3 py-1.5 bg-slate-800 border border-slate-700 rounded-lg text-sm text-white focus:outline-none focus:border-red-500">
        <option value="">Barcha sportlar</option>
        @foreach($sports as $sport)
        <option value="{{ $sport->id }}" @selected(request('sport')==$sport->id)>{{ $sport->name }}</option>
        @endforeach
    </select>

    <label class="flex items-center gap-1.5 px-3 py-1.5 bg-slate-800 border border-slate-700 rounded-lg text-sm text-slate-400 cursor-pointer">
        <input type="checkbox" name="no_channel" value="1" @checked(request('no_channel')) class="accent-red-500"> Kanal yo'q
    </label>

    <button type="submit" class="px-3 py-1.5 bg-slate-700 hover:bg-slate-600 text-white text-sm rounded-lg transition-colors">Filter</button>

    @if(request()->hasAny(['q','status','sport','no_channel']))
    <a href="{{ route('admin.matches.index') }}" class="px-3 py-1.5 text-slate-500 hover:text-white text-sm">× Tozalash</a>
    @endif
</form>

{{-- Stats --}}
@php
    $noChannel = \App\Models\SportMatch::whereNull('channel_id')->count();
    $autoCount = \App\Models\SportMatch::whereNotNull('external_id')->count();
    $liveCount = \App\Models\SportMatch::where('status','live')->count();
@endphp
<div class="flex flex-wrap gap-2 mb-4 text-xs text-slate-500">
    <span>Jami: <b class="text-slate-300">{{ $matches->total() }}</b></span>
    <span>·</span>
    <span>Auto: <b class="text-cyan-400">{{ $autoCount }}</b></span>
    @if($liveCount)
    <span>·</span>
    <span class="text-red-400 font-semibold">● Live: {{ $liveCount }}</span>
    @endif
    @if($noChannel)
    <span>·</span>
    <span class="text-amber-400">Kanalsiz: <b>{{ $noChannel }}</b></span>
    @endif
</div>

{{-- Table --}}
<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Match</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Sport / Liga</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Vaqt</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Kanal</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Status</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-slate-400 uppercase">Amallar</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @forelse($matches as $match)
            <tr class="hover:bg-slate-800/30">
                <td class="px-6 py-4">
                    <div class="flex items-center gap-3">
                        {{-- kichik logolar --}}
                        <div class="flex items-center gap-0.5 flex-shrink-0">
                            @if($match->home_team_logo_url)
                                <img src="{{ $match->home_team_logo_url }}" class="w-5 h-5 object-contain" alt="">
                            @else
                                <i class="fa-solid fa-shield-halved text-slate-700 text-xs"></i>
                            @endif
                            <span class="text-slate-700 text-[10px] mx-0.5">—</span>
                            @if($match->away_team_logo_url)
                                <img src="{{ $match->away_team_logo_url }}" class="w-5 h-5 object-contain" alt="">
                            @else
                                <i class="fa-solid fa-shield-halved text-slate-700 text-xs"></i>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <p class="font-semibold text-white truncate max-w-xs">
                                {{ $match->displayHomeTeam() }} vs {{ $match->displayAwayTeam() }}
                            </p>
                            <p class="text-xs text-slate-500">
                                #{{ $match->id }}
                                @if($match->external_id)
                                    <span class="text-cyan-500/70">· auto</span>
                                @endif
                                @if($match->locked_fields)
                                    <i class="fa-solid fa-lock text-amber-400 ml-1" data-import-locks
                                       title="{{ __('Locked from import') }}: {{ implode(', ', $match->locked_fields) }}"></i>
                                @endif
                                @if($match->is_featured)
                                    <i class="fa-solid fa-star text-amber-400 ml-1"></i>
                                @endif
                                @if($match->score_display)
                                    <span class="text-red-400 font-mono font-bold ml-1">{{ $match->score_display }}</span>
                                @endif
                            </p>
                        </div>
                    </div>
                </td>

                <td class="px-6 py-4">
                    <p class="text-slate-300">{{ $match->sport?->name ?? '—' }}</p>
                    <p class="text-xs text-slate-600 truncate max-w-[160px]">{{ $match->displayLeague() }}</p>
                </td>

                <td class="px-6 py-4 whitespace-nowrap text-slate-400 text-xs">
                    {{ $match->kickoff_at->format('d.m.Y H:i') }}
                </td>

                <td class="px-6 py-4">
                    @if($match->primaryChannel)
                        <span class="text-slate-300">{{ $match->primaryChannel->name }}</span>
                    @else
                        <span class="text-amber-500/80 text-xs italic">Yo'q</span>
                    @endif
                </td>

                <td class="px-6 py-4">
                    @php $badge = $match->status_badge; @endphp
                    <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                </td>

                <td class="px-6 py-4 text-right">
                    <a href="{{ route('admin.matches.edit', $match) }}" class="text-slate-400 hover:text-white">Edit</a>
                    <form action="{{ route('admin.matches.destroy', $match) }}" method="POST" class="inline ml-3">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-red-400 hover:text-red-300"
                                onclick="return confirm('O\'chirish?')">Delete</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="px-6 py-16 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <i class="fa-solid fa-futbol text-4xl text-slate-700"></i>
                        <p class="text-slate-400 font-medium">Hech qanday match topilmadi</p>
                        @if(request()->hasAny(['q','status','sport','no_channel']))
                            <a href="{{ route('admin.matches.index') }}" class="text-red-400 text-sm">Filtrni tozalash</a>
                        @else
                            <p class="text-slate-600 text-sm"><code class="bg-slate-800 px-2 py-0.5 rounded">php artisan matches:fetch</code></p>
                        @endif
                    </div>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($matches->hasPages())
<div class="mt-4">{{ $matches->links() }}</div>
@endif

@endsection
