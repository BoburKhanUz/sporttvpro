@extends('layouts.admin')

@section('title', 'Ligalar')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">Ligalar</h1>
        <p class="text-sm text-slate-400 mt-1">
            Yangi mavsum boshlanganda shu yerda almashtiring. O'tgan mavsum jadvali saqlanib qoladi.
        </p>
    </div>

    @if(session('success'))
        <div class="px-4 py-3 bg-emerald-500/10 border border-emerald-500/30 rounded-lg text-emerald-300 text-sm">
            {{ session('success') }}
        </div>
    @endif

    <div class="bg-slate-900/60 border border-slate-800 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-800/60 text-slate-400 text-xs uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3 text-left">Liga</th>
                        <th class="px-4 py-3 text-left">Mavsum</th>
                        <th class="px-4 py-3 text-left">Manba</th>
                        <th class="px-4 py-3 text-left">Jadval yangilangan</th>
                        <th class="px-4 py-3 text-center">Holat</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse($leagues as $league)
                        @php $pending = $league->pendingSeason(); @endphp
                        <tr>
                            <td class="px-4 py-3">
                                <p class="text-white font-medium">{{ $league->name }}</p>
                                <p class="text-[11px] text-slate-500">{{ $league->sport?->name }}</p>
                            </td>
                            <td class="px-4 py-3 text-slate-300">
                                {{ $league->current_season ?? '—' }}
                                @if($pending)
                                    <p class="text-[11px] text-amber-400">Manbada yangi mavsum: {{ $pending }}</p>
                                @elseif($league->seasonLooksOutdated())
                                    <p class="text-[11px] text-amber-400">Yangi mavsum boshlangan bo'lsa, almashtiring</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $league->provider }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">
                                {{ $league->standings_max_synced_at
                                    ? \Illuminate\Support\Carbon::parse($league->standings_max_synced_at)->diffForHumans()
                                    : 'hech qachon' }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded
                                             {{ $league->is_active ? 'bg-emerald-500/20 text-emerald-400' : 'bg-slate-700/50 text-slate-400' }}">
                                    {{ $league->is_active ? 'Faol' : "O'chiq" }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.leagues.edit', $league->id) }}"
                                   class="text-slate-500 hover:text-white transition-colors" title="Tahrirlash">
                                    <i class="fa-solid fa-pen"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">Liga topilmadi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
