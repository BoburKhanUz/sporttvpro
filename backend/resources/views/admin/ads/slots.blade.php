@extends('layouts.admin')
@section('title', 'Reklama slotlari')

@section('content')

<div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">
    <div>
        <h2 class="text-xl font-bold">Reklama slotlari</h2>
        <p class="text-sm text-slate-400 mt-1">Saytdagi reklama pozitsiyalari</p>
    </div>
    <a href="{{ route('admin.ads.index') }}" class="text-sm text-slate-400 hover:text-white transition-colors">
        <i class="fa-solid fa-arrow-left mr-1"></i> Tarmoqlarga qaytish
    </a>
</div>

<div class="bg-blue-500/5 border border-blue-500/20 rounded-xl p-4 mb-6">
    <p class="text-sm text-blue-300">
        <i class="fa-solid fa-circle-info mr-1"></i>
        Slotlar — saytdagi reklama o'rinlari. Har bir tarmoq ichida shu slotlarga reklama kodlari bog'lanadi.
        Standart slotlar saytda tayyor turibdi. Yangi slot sahifada o'zidan-o'zi chiqmaydi: dasturchi shablonga uning kalitini qo'yishi kerak.
    </p>
</div>

@if(session('success'))
<div class="bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 rounded-xl px-4 py-3 text-sm mb-6">
    <i class="fa-solid fa-check-circle mr-1"></i> {{ session('success') }}
</div>
@endif

<div class="grid grid-cols-[minmax(0,1fr)] md:grid-cols-3 gap-6">
    {{-- Existing Slots --}}
    <div class="md:col-span-2">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-800">
                <h3 class="font-semibold">
                    <i class="fa-solid fa-list text-blue-400 mr-2"></i> Barcha slotlar ({{ $slots->count() }})
                </h3>
            </div>

            <div class="divide-y divide-slate-800">
                @foreach($slots as $slot)
                <div class="px-6 py-4 flex items-center justify-between hover:bg-slate-800/30 transition-colors">
                    <div class="flex items-center gap-4 min-w-0">
                        <div class="w-10 h-10 flex items-center justify-center rounded-lg
                            {{ $slot->is_active ? 'bg-emerald-500/10 text-emerald-400' : 'bg-slate-700 text-slate-500' }}">
                            @switch($slot->key)
                                @case('header_banner')   <i class="fa-solid fa-heading"></i> @break
                                @case('footer_banner')   <i class="fa-solid fa-shoe-prints"></i> @break
                                @case('sidebar_ad')      <i class="fa-solid fa-table-columns"></i> @break
                                @case('player_below')    <i class="fa-solid fa-play"></i> @break
                                @case('in_article')      <i class="fa-solid fa-newspaper"></i> @break
                                @case('home_mid')        <i class="fa-solid fa-house"></i> @break
                                @default                 <i class="fa-solid fa-rectangle-ad"></i>
                            @endswitch
                        </div>
                        <div>
                            <p class="text-sm font-medium text-white">{{ $slot->name }}</p>
                            <div class="flex items-center gap-2 mt-0.5">
                                <span class="text-xs text-slate-500 font-mono">{{ $slot->key }}</span>
                                @if($slot->type)
                                <span class="px-1.5 py-0.5 text-[10px] bg-slate-700 text-slate-400 rounded">{{ $slot->type }}</span>
                                @endif
                                @if($slot->max_width || $slot->max_height)
                                <span class="text-[10px] text-slate-500">{{ $slot->max_width ?? '∞' }}×{{ $slot->max_height ?? '∞' }}px</span>
                                @endif
                            </div>
                            @if($slot->description)
                            <p class="text-xs text-slate-500 mt-0.5">{{ $slot->description }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-3">
                        <span class="text-xs text-slate-500">{{ $slot->placements_count ?? $slot->placements->count() }} tarmoq</span>
                        @if(!in_array($slot->key, array_keys(\App\Models\AdSlot::SLOTS)))
                        <form action="{{ route('admin.ads.destroy-slot', $slot) }}" method="POST"
                              onsubmit="return confirm('Ushbu slotni o\'chirishni tasdiqlaysizmi?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="p-2 text-slate-400 hover:text-red-400 transition-colors" title="O'chirish">
                                <i class="fa-solid fa-trash text-xs"></i>
                            </button>
                        </form>
                        @else
                        <span class="text-[10px] text-slate-600">Standart</span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Add Slot Form --}}
    <div>
        <form action="{{ route('admin.ads.store-slot') }}" method="POST">
            @csrf
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4">
                <h3 class="font-semibold border-b border-slate-800 pb-3">
                    <i class="fa-solid fa-plus text-emerald-400 mr-2"></i> Yangi slot
                </h3>

                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-1.5">Kalit <span class="text-red-400">*</span></label>
                    <input type="text" name="key" value="{{ old('key') }}" required
                           class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm font-mono focus:ring-2 focus:ring-red-500 focus:border-transparent"
                           placeholder="my_custom_slot" pattern="[a-z0-9_]+" title="Faqat kichik harf, raqam va pastki chiziq">
                    @error('key') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-1.5">Nomi <span class="text-red-400">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required
                           class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                           placeholder="My Custom Slot">
                    @error('name') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-1.5">Tavsif</label>
                    <input type="text" name="description" value="{{ old('description') }}"
                           class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                           placeholder="Bu slot qayerda ko'rinadi">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-1.5">Turi</label>
                    <select name="type"
                            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                        <option value="banner">Banner</option>
                        <option value="native">Native</option>
                        <option value="video">Video</option>
                        <option value="popup">Popup</option>
                        <option value="interstitial">Interstitial</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-slate-300 mb-1.5">Max. eni (px)</label>
                        <input type="number" name="max_width" value="{{ old('max_width') }}" min="0"
                               class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-300 mb-1.5">Max. bo'yi (px)</label>
                        <input type="number" name="max_height" value="{{ old('max_height') }}" min="0"
                               class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                    </div>
                </div>

                <button type="submit" class="w-full px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
                    <i class="fa-solid fa-plus mr-1"></i> Qo'shish
                </button>
            </div>
        </form>
    </div>
</div>

@endsection
