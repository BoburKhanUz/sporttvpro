@extends('layouts.admin')

@section('title', 'RSS manbalar')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-white">RSS manbalar</h1>
            <p class="text-sm text-slate-400 mt-1">
                Yangilik lentalarini shu yerdan boshqariladi — deploy kerak emas.
            </p>
        </div>

        <a href="{{ route('admin.news-sources.create') }}"
           class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">
            <i class="fa-solid fa-plus mr-1"></i> Yangi manba
        </a>
    </div>

    {{-- Filtrlar. Nosog'lom manbalar birinchi o'rinda: admin panelga
         kirishdan maqsad ko'pincha "nima ishlamayapti" ni ko'rish. --}}
    <div class="flex flex-wrap gap-2 text-sm">
        @php
            $tabs = [
                null => 'Hammasi',
                'unhealthy' => "Nosog'lom ({$unhealthyCount})",
                'disabled' => "O'chirilgan ({$disabledCount})",
            ];
        @endphp

        @foreach($tabs as $key => $label)
            <a href="{{ route('admin.news-sources.index', $key ? ['filter' => $key] : []) }}"
               class="px-3 py-1.5 rounded-lg border transition-colors
                      {{ $filter === $key
                         ? 'bg-slate-700 border-slate-600 text-white'
                         : 'border-slate-700/50 text-slate-400 hover:text-white' }}">
                {{ $label }}
            </a>
        @endforeach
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
                        <th class="px-4 py-3 text-left">Manba</th>
                        <th class="px-4 py-3 text-left">Kategoriya</th>
                        <th class="px-4 py-3 text-center">Holat</th>
                        <th class="px-4 py-3 text-left">Oxirgi tekshiruv</th>
                        <th class="px-4 py-3 text-left">Oxirgi maqola</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-800">
                    @forelse($sources as $source)
                        <tr class="{{ ! $source->is_healthy ? 'bg-red-500/[0.04]' : '' }}">
                            <td class="px-4 py-3">
                                <p class="text-white font-medium">{{ $source->name }}</p>
                                <p class="text-[11px] text-slate-500 truncate max-w-md" title="{{ $source->rss }}">
                                    {{ $source->rss }}
                                </p>
                                @if($source->last_error)
                                    <p class="text-[11px] text-red-400 mt-0.5">{{ $source->last_error }}</p>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-slate-400 text-xs">
                                {{ $source->sportsCategory?->name ?? '—' }}
                                @if($source->newsCategory)
                                    <span class="text-slate-600">/ {{ $source->newsCategory->name }}</span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-center">
                                @if(! $source->enabled)
                                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded bg-slate-700/50 text-slate-400">
                                        O'chiq
                                    </span>
                                @elseif(! $source->is_healthy)
                                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded bg-red-600/20 text-red-400"
                                          title="{{ $source->fail_count }} marta ketma-ket yiqildi">
                                        {{ $source->fail_count }}× xato
                                    </span>
                                @elseif($source->fail_count > 0)
                                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded bg-amber-500/20 text-amber-400">
                                        {{ $source->fail_count }}× xato
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded bg-emerald-500/20 text-emerald-400">
                                        OK
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-xs text-slate-500">
                                {{ $source->last_checked_at?->diffForHumans() ?? 'hech qachon' }}
                            </td>

                            {{-- Jim nosozlik belgisi: lenta 200 qaytaradi, lekin
                                 oylab yangi maqola bermaydi. HTTP status buni
                                 ko'rsatmaydi — birinchi tekshiruvda 12 yildan
                                 beri yangilanmagan uchta lenta topilgan. --}}
                            <td class="px-4 py-3 text-xs">
                                @if($source->last_item_at === null)
                                    <span class="text-slate-600">—</span>
                                @else
                                    <span class="{{ $source->stale_days > 30 ? 'text-amber-400' : 'text-slate-500' }}">
                                        {{ $source->last_item_at->diffForHumans() }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-2">
                                    @if($source->fail_count > 0)
                                        <form method="POST"
                                              action="{{ route('admin.news-sources.reset-health', $source) }}">
                                            @csrf
                                            <button type="submit"
                                                    class="text-slate-500 hover:text-emerald-400 transition-colors"
                                                    title="Nosozlik hisobini tozalash">
                                                <i class="fa-solid fa-arrow-rotate-left"></i>
                                            </button>
                                        </form>
                                    @endif

                                    <a href="{{ route('admin.news-sources.edit', $source) }}"
                                       class="text-slate-500 hover:text-white transition-colors" title="Tahrirlash">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>

                                    <form method="POST"
                                          action="{{ route('admin.news-sources.destroy', $source) }}"
                                          onsubmit="return confirm({{ Js::from($source->name." — o'chirilsinmi?") }})">
                                        @csrf @method('DELETE')
                                        <button type="submit"
                                                class="text-slate-500 hover:text-red-400 transition-colors" title="O'chirish">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">
                                Manba topilmadi.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{ $sources->links() }}
</div>
@endsection
