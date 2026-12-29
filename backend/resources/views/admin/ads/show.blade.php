@extends('layouts.admin')
@section('title', $adNetwork->name)

@section('content')

{{-- Header --}}
<div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">
    <div>
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl
                {{ $adNetwork->is_active ? 'bg-emerald-500/15 text-emerald-400' : 'bg-slate-700 text-slate-400' }}">
                <i class="fa-solid fa-network-wired"></i>
            </span>
            <div>
                <h2 class="text-xl font-bold">{{ $adNetwork->name }}</h2>
                <p class="text-sm text-slate-400">{{ $adNetwork->type_display_name }}</p>
            </div>
            @if($adNetwork->is_active)
            <span class="px-2 py-0.5 text-[10px] font-bold bg-emerald-500/15 text-emerald-400 rounded-full uppercase">Faol</span>
            @else
            <span class="px-2 py-0.5 text-[10px] font-bold bg-slate-700 text-slate-400 rounded-full uppercase">Nofaol</span>
            @endif
            @if($adNetwork->is_fallback)
            <span class="px-2 py-0.5 text-[10px] font-bold bg-amber-500/15 text-amber-400 rounded-full uppercase">Fallback</span>
            @endif
        </div>
    </div>

    <div class="flex items-center gap-2">
        <a href="{{ route('admin.ads.edit', $adNetwork) }}"
           class="px-4 py-2 text-sm bg-blue-600/10 text-blue-400 hover:bg-blue-600/20 rounded-lg transition-colors">
            <i class="fa-solid fa-pen-to-square mr-1"></i> Tahrirlash
        </a>
        <a href="{{ route('admin.ads.create-placement', $adNetwork) }}"
           class="px-4 py-2 text-sm bg-red-600 hover:bg-red-700 text-white rounded-lg transition-colors font-medium">
            <i class="fa-solid fa-plus mr-1"></i> Kod qo'shish
        </a>
    </div>
</div>

{{-- Info Cards --}}
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-4">
        <p class="text-xs text-slate-500 mb-1">Davlatlar</p>
        <div class="flex flex-wrap gap-1">
            @if($adNetwork->country_codes && count($adNetwork->country_codes))
                @foreach($adNetwork->country_codes as $code)
                <span class="px-1.5 py-0.5 bg-blue-500/10 text-blue-400 text-xs rounded font-mono">{{ $code }}</span>
                @endforeach
            @else
                <span class="text-slate-400 text-sm">Barcha davlatlar</span>
            @endif
        </div>
    </div>
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-4">
        <p class="text-xs text-slate-500 mb-1">Slotlar soni</p>
        <p class="text-2xl font-bold text-white">{{ $adNetwork->placements->count() }}</p>
    </div>
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-4">
        <p class="text-xs text-slate-500 mb-1">Prioritet</p>
        <p class="text-2xl font-bold text-white">{{ $adNetwork->priority }}</p>
    </div>
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-4">
        <p class="text-xs text-slate-500 mb-1">Jadval</p>
        @if($adNetwork->starts_at || $adNetwork->ends_at)
        <p class="text-sm text-slate-300">
            {{ $adNetwork->starts_at?->format('d.m.Y') ?? '—' }} → {{ $adNetwork->ends_at?->format('d.m.Y') ?? '♾' }}
        </p>
        @else
        <p class="text-sm text-emerald-400">Doimiy</p>
        @endif
    </div>
</div>

@if($adNetwork->notes)
<div class="bg-slate-900/50 border border-slate-800 rounded-xl p-4 mb-8">
    <p class="text-xs text-slate-500 mb-1">Eslatma</p>
    <p class="text-sm text-slate-300">{{ $adNetwork->notes }}</p>
</div>
@endif

{{-- Placements --}}
<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-800 flex items-center justify-between">
        <h3 class="font-semibold">
            <i class="fa-solid fa-code text-red-400 mr-2"></i> Reklama kodlari ({{ $adNetwork->placements->count() }})
        </h3>
        <a href="{{ route('admin.ads.create-placement', $adNetwork) }}"
           class="text-sm text-red-400 hover:text-red-300 transition-colors">
            <i class="fa-solid fa-plus mr-1"></i> Yangi kod
        </a>
    </div>

    @if($adNetwork->placements->count())
    <div class="divide-y divide-slate-800">
        @foreach($adNetwork->placements as $placement)
        <div class="px-6 py-4 flex items-center justify-between hover:bg-slate-800/30 transition-colors">
            <div class="flex items-center gap-4 flex-1 min-w-0">
                <div class="flex-shrink-0 w-10 h-10 flex items-center justify-center rounded-lg
                    {{ $placement->is_active ? 'bg-emerald-500/10 text-emerald-400' : 'bg-slate-700 text-slate-500' }}">
                    @switch($placement->slot->key ?? '')
                        @case('header_banner')   <i class="fa-solid fa-heading"></i> @break
                        @case('footer_banner')   <i class="fa-solid fa-shoe-prints"></i> @break
                        @case('sidebar_ad')      <i class="fa-solid fa-table-columns"></i> @break
                        @case('player_below')    <i class="fa-solid fa-play"></i> @break
                        @case('in_article')      <i class="fa-solid fa-newspaper"></i> @break
                        @case('home_mid')        <i class="fa-solid fa-house"></i> @break
                        @default                 <i class="fa-solid fa-rectangle-ad"></i>
                    @endswitch
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-white">{{ $placement->slot->name ?? $placement->slot->key ?? '—' }}</p>
                    <p class="text-xs text-slate-500 font-mono truncate max-w-md">
                        {{ Str::limit(strip_tags($placement->ad_code), 80) }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0 ml-4">
                @if($placement->is_active)
                <span class="px-2 py-0.5 text-[10px] font-bold bg-emerald-500/15 text-emerald-400 rounded-full">FAOL</span>
                @else
                <span class="px-2 py-0.5 text-[10px] font-bold bg-slate-700 text-slate-400 rounded-full">NOFAOL</span>
                @endif

                <a href="{{ route('admin.ads.edit-placement', [$adNetwork, $placement]) }}"
                   class="p-2 text-slate-400 hover:text-blue-400 transition-colors" title="Tahrirlash">
                    <i class="fa-solid fa-pen-to-square"></i>
                </a>

                <form action="{{ route('admin.ads.destroy-placement', [$adNetwork, $placement]) }}" method="POST"
                      onsubmit="return confirm('Ushbu kodni o\'chirishni tasdiqlaysizmi?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="p-2 text-slate-400 hover:text-red-400 transition-colors" title="O'chirish">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
    @else
    <div class="px-6 py-12 text-center">
        <div class="w-16 h-16 mx-auto mb-4 flex items-center justify-center bg-slate-800 rounded-full">
            <i class="fa-solid fa-code text-3xl text-slate-600"></i>
        </div>
        <p class="text-slate-400 mb-1">Hali reklama kodlari qo'shilmagan</p>
        <p class="text-xs text-slate-500 mb-4">Har bir slot uchun reklama kodini qo'shing</p>
        <a href="{{ route('admin.ads.create-placement', $adNetwork) }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
            <i class="fa-solid fa-plus"></i> Birinchi kodni qo'shish
        </a>
    </div>
    @endif
</div>

{{-- Preview --}}
<div class="mt-8 bg-slate-900 border border-slate-800 rounded-2xl p-6">
    <h3 class="font-semibold mb-4">
        <i class="fa-solid fa-eye text-purple-400 mr-2"></i> Ko'rib chiqish
    </h3>
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
        @foreach(\App\Models\AdSlot::where('is_active', true)->orderBy('sort_order')->get() as $slot)
        @php
            $placement = $adNetwork->placements->where('ad_slot_id', $slot->id)->first();
        @endphp
        <div class="bg-slate-800 border {{ $placement ? 'border-emerald-500/30' : 'border-slate-700' }} rounded-xl p-4">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-medium text-slate-400">{{ $slot->name }}</span>
                @if($placement)
                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                @else
                <span class="w-2 h-2 rounded-full bg-slate-600"></span>
                @endif
            </div>
            <p class="text-[10px] text-slate-500 font-mono">{{ $slot->key }}</p>
            @if($placement)
            <p class="text-xs text-emerald-400 mt-1">✓ Kod mavjud</p>
            @else
            <a href="{{ route('admin.ads.create-placement', $adNetwork) }}?slot={{ $slot->id }}"
               class="text-xs text-red-400 hover:text-red-300 mt-1 inline-block">+ Kod qo'shish</a>
            @endif
        </div>
        @endforeach
    </div>
</div>

{{-- Danger Zone --}}
<div class="mt-8 bg-red-950/20 border border-red-900/30 rounded-2xl p-6">
    <h3 class="font-semibold text-red-400 mb-4">
        <i class="fa-solid fa-triangle-exclamation mr-2"></i> Xavfli zona
    </h3>
    <div class="flex items-center justify-between">
        <div>
            <p class="text-sm text-slate-300">Tarmoqni o'chirish</p>
            <p class="text-xs text-slate-500">Barcha reklama kodlari ham o'chiriladi</p>
        </div>
        <form action="{{ route('admin.ads.destroy', $adNetwork) }}" method="POST"
              onsubmit="return confirm({{ Js::from($adNetwork->name." tarmog'ini o'chirishni tasdiqlaysizmi?") }})">
            @csrf @method('DELETE')
            <button type="submit" class="px-4 py-2 bg-red-600/10 text-red-400 hover:bg-red-600/20 text-sm rounded-lg transition-colors">
                <i class="fa-solid fa-trash mr-1"></i> O'chirish
            </button>
        </form>
    </div>
</div>

@endsection
