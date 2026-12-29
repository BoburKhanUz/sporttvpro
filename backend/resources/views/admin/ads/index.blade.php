@extends('layouts.admin')
@section('title', 'Reklama tarmoqlari')

@section('actions')
<div class="flex items-center gap-3">
    <a href="{{ route('admin.ads.slots') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-lg transition-colors border border-slate-700">
        <i class="fa-solid fa-table-cells"></i> Slotlar
    </a>
    <a href="{{ route('admin.ads.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
        <i class="fa-solid fa-plus"></i> Yangi tarmoq
    </a>
</div>
@endsection

@section('content')

{{-- Info banner --}}
<div class="bg-blue-500/10 border border-blue-500/30 rounded-xl px-5 py-4 mb-6">
    <div class="flex items-start gap-3">
        <i class="fa-solid fa-circle-info text-blue-400 mt-0.5"></i>
        <div class="text-sm text-slate-300">
            <p class="font-semibold text-blue-400 mb-1">Reklama boshqaruvi</p>
            <p><strong>Tarmoq</strong> — reklama provayderi (Google AdSense, Yandex RTB va h.k.), qaysi davlatlarda ko'rinishi belgilanadi.</p>
            <p><strong>Slot</strong> — saytdagi joy (header, sidebar, player ostida). Har bir tarmoq ichida slotlarga kod biriktiriladi.</p>
        </div>
    </div>
</div>

@unless($geoHeader)
<div class="bg-amber-500/10 border border-amber-500/30 rounded-xl px-5 py-4 mb-6 text-sm text-slate-300" data-widget="geo-warning">
    <p class="font-semibold text-amber-400 mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Cloudflare davlat sarlavhasi kelmayapti</p>
    <p>Tashrifchi davlati bepul ip-api.com orqali aniqlanadi: daqiqasiga 45 ta yangi tashrifchi, tijoriy saytga ruxsat yo'q.
        Aniqlanmaganlarga faqat "Hammasi" va zaxira reklamasi chiqadi. Kompyuterda (localhost) bu ogohlantirish normal holat.</p>
</div>
@endunless

@if($networks->isEmpty())
<div class="bg-slate-900 border border-slate-800 rounded-2xl py-16 text-center">
    <i class="fa-solid fa-ad text-5xl text-slate-700 mb-4"></i>
    <p class="text-slate-400 font-medium text-lg">Hali reklama tarmog'i yo'q</p>
    <p class="text-slate-500 text-sm mt-1 mb-6">Birinchi reklama tarmog'ini qo'shing (Yandex RTB, Google AdSense va h.k.)</p>
    <a href="{{ route('admin.ads.create') }}" class="inline-flex items-center gap-2 px-6 py-3 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg transition-colors">
        <i class="fa-solid fa-plus"></i> Yangi tarmoq qo'shish
    </a>
</div>
@else
<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Tarmoq</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Davlatlar</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Slotlar</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Prioritet</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Jadval</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">Holat</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-slate-400 uppercase">Amallar</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @foreach($networks as $network)
            <tr class="hover:bg-slate-800/30 {{ !$network->is_active ? 'opacity-50' : '' }}">
                <td class="px-6 py-4">
                    <a href="{{ route('admin.ads.show', $network) }}" class="font-semibold text-white hover:text-red-400 transition-colors">
                        {{ $network->name }}
                    </a>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <span class="px-1.5 py-0.5 rounded bg-slate-800 text-slate-400">{{ $network->type_display_name }}</span>
                    </p>
                </td>
                <td class="px-6 py-4">
                    @if($network->is_fallback)
                        <span class="px-2 py-1 rounded text-xs bg-amber-500/20 text-amber-400">
                            <i class="fa-solid fa-shield-halved mr-1"></i> Fallback
                        </span>
                    @elseif(empty($network->country_codes))
                        <span class="px-2 py-1 rounded text-xs bg-blue-500/20 text-blue-400">
                            <i class="fa-solid fa-earth-americas mr-1"></i> Hammasi
                        </span>
                    @else
                        <div class="flex flex-wrap gap-1">
                            @foreach($network->country_codes as $cc)
                            <span class="px-1.5 py-0.5 rounded text-xs bg-slate-800 text-slate-300 font-mono">{{ $cc }}</span>
                            @endforeach
                        </div>
                    @endif
                </td>
                <td class="px-6 py-4">
                    <span class="px-2 py-1 rounded text-xs bg-purple-500/20 text-purple-400 font-semibold">
                        {{ $network->placements_count }} slot
                    </span>
                </td>
                <td class="px-6 py-4">
                    <span class="font-mono text-slate-300">{{ $network->priority }}</span>
                </td>
                <td class="px-6 py-4 text-xs text-slate-400">
                    @if($network->starts_at || $network->ends_at)
                        {{ $network->starts_at?->format('d.m.Y') ?? '∞' }} → {{ $network->ends_at?->format('d.m.Y') ?? '∞' }}
                    @else
                        <span class="text-slate-600">Doimo</span>
                    @endif
                    @if($network->ends_at?->isPast())
                        <p class="text-red-400">Muddati tugagan</p>
                    @elseif($network->starts_at?->isFuture())
                        <p class="text-amber-400">Hali boshlanmagan</p>
                    @endif
                </td>
                <td class="px-6 py-4">
                    <form action="{{ route('admin.ads.toggle', $network) }}" method="POST" class="inline">
                        @csrf @method('PATCH')
                        <button type="submit" class="px-2 py-1 rounded text-xs transition-colors {{ $network->is_active ? 'bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30' : 'bg-red-500/20 text-red-400 hover:bg-red-500/30' }}">
                            {{ $network->is_active ? 'Faol' : 'O\'chiq' }}
                        </button>
                    </form>
                </td>
                <td class="px-6 py-4 text-right">
                    <div class="flex items-center justify-end gap-2">
                        <a href="{{ route('admin.ads.show', $network) }}" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs transition-colors" title="Ko'rish">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                        <a href="{{ route('admin.ads.edit', $network) }}" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs transition-colors" title="Tahrirlash">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </a>
                        <form action="{{ route('admin.ads.destroy', $network) }}" method="POST" class="inline">
                            @csrf @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-500/10 hover:bg-red-500/20 text-red-400 text-xs transition-colors" onclick="return confirm('Bu tarmoqni o\'chirmoqchimisiz?')">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="mt-4">
    {{ $networks->links() }}
</div>

{{-- Saytda ishlaydigan qoidaning o'zi hisoblaydi (AdService::pick) --}}
<div class="mt-8 bg-slate-900 border border-slate-800 rounded-2xl overflow-x-auto" data-widget="ad-coverage">
    <div class="px-6 py-4 border-b border-slate-800">
        <h3 class="font-semibold">Hozir qaysi davlatda nima chiqadi</h3>
        <p class="text-xs text-slate-400 mt-1">
            <span class="text-emerald-400">Yashil</span> — shu davlat uchun, <span class="text-blue-400">ko'k</span> — hamma davlat uchun,
            <span class="text-amber-400">sariq</span> — zaxira, <span class="text-slate-500">—</span> reklama yo'q
        </p>
    </div>
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400">Davlat</th>
                @foreach($slots as $slot)
                <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 whitespace-nowrap">{{ $slot->name }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @foreach($rows as $country => $cells)
            <tr>
                <td class="px-6 py-3 font-mono whitespace-nowrap">{{ $country === '*' ? 'Boshqa davlatlar' : $country }}</td>
                @foreach($cells as $cell)
                <td class="px-4 py-3 whitespace-nowrap {{ ['country' => 'text-emerald-400', 'global' => 'text-blue-400', 'fallback' => 'text-amber-400'][$cell['tier'] ?? ''] ?? 'text-slate-600' }}">{{ $cell ? $cell['network']->name : '—' }}</td>
                @endforeach
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif

@endsection
