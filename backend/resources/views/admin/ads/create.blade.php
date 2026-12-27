@extends('layouts.admin')
@section('title', 'Yangi reklama tarmog\'i')

@section('content')

<form action="{{ route('admin.ads.store') }}" method="POST" class="max-w-3xl">
    @csrf

    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-5">
        <h3 class="font-bold text-lg border-b border-slate-800 pb-3">
            <i class="fa-solid fa-plus text-red-400 mr-2"></i> Yangi reklama tarmog'i
        </h3>

        <div class="grid grid-cols-2 gap-5">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">Nomi <span class="text-red-400">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required
                       class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="Yandex RTB — UZ/RU">
                @error('name') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>

            <div x-data="{ addNew: false }">
                <label class="block text-sm font-medium text-slate-300 mb-1.5">Tarmoq turi <span class="text-red-400">*</span></label>
                <div x-show="!addNew">
                    <select name="network_name" x-bind:disabled="addNew"
                            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                        @if($networkTypes->isEmpty())
                        <option value="" disabled selected>Hali turlar yo'q</option>
                        @else
                        <option value="">— Tanlang —</option>
                        @foreach($networkTypes as $type)
                        <option value="{{ $type }}" {{ old('network_name') === $type ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                        @endif
                    </select>
                </div>
                <div x-show="addNew" x-cloak>
                    <input type="text" name="network_name" x-bind:disabled="!addNew"
                           class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                           placeholder="Yangi tur nomini kiriting">
                </div>
                <button type="button" x-on:click="addNew = !addNew" class="text-xs text-blue-400 hover:text-blue-300 mt-1.5">
                    <span x-show="!addNew"><i class="fa-solid fa-plus mr-0.5"></i> Yangi tur qo'shish</span>
                    <span x-show="addNew"><i class="fa-solid fa-list mr-0.5"></i> Mavjudlardan tanlash</span>
                </button>
                @error('network_name') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Geo targeting --}}
        <div class="bg-slate-800/50 border border-slate-700/50 rounded-xl p-5 space-y-4">
            <h4 class="text-sm font-semibold text-slate-300 flex items-center gap-2">
                <i class="fa-solid fa-earth-americas text-blue-400"></i> Geo-targeting (davlatlar)
            </h4>

            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">Davlat kodlari</label>
                <input type="text" name="country_codes" value="{{ old('country_codes') }}"
                       class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="UZ, RU, KZ (vergul bilan ajrating, yoki bo'sh qoldiring = barcha davlatlar)">
                <p class="text-xs text-slate-500 mt-1">ISO 3166-1 alpha-2 kodlar. Bo'sh = barcha davlatlarda ko'rinadi.</p>
                @error('country_codes') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>

            <label class="relative inline-flex items-center gap-3 cursor-pointer">
                <input type="hidden" name="is_fallback" value="0">
                <input type="checkbox" name="is_fallback" value="1" class="sr-only peer" {{ old('is_fallback') ? 'checked' : '' }}>
                <div class="w-11 h-6 bg-slate-700 rounded-full peer-checked:bg-amber-600 peer-focus:ring-2 peer-focus:ring-amber-500 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
                <div>
                    <span class="text-sm text-slate-300">Fallback tarmoq</span>
                    <p class="text-xs text-slate-500">Hech qaysi davlat mos kelmasa shu ko'rsatiladi</p>
                </div>
            </label>
        </div>

        {{-- Settings --}}
        <div class="grid grid-cols-3 gap-5">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">Prioritet</label>
                <input type="number" name="priority" value="{{ old('priority', 0) }}" min="0"
                       class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                <p class="text-xs text-slate-500 mt-1">Kattaroq = ustunroq</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">Boshlanish</label>
                <input type="datetime-local" name="starts_at" value="{{ old('starts_at') }}"
                       class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">Tugash</label>
                <input type="datetime-local" name="ends_at" value="{{ old('ends_at') }}"
                       class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
            </div>
        </div>

        <div class="grid grid-cols-2 gap-5">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">RPM ($)</label>
                <input type="number" name="rpm_estimate" value="{{ old('rpm_estimate') }}" min="0" step="0.01"
                       class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                       placeholder="1.50">
                <p class="text-xs text-slate-500 mt-1">Ixtiyoriy — ma'lumotnoma uchun</p>
            </div>
            <div class="flex items-end">
                <label class="relative inline-flex items-center gap-3 cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="sr-only peer" {{ old('is_active', '1') == '1' ? 'checked' : '' }}>
                    <div class="w-11 h-6 bg-slate-700 rounded-full peer-checked:bg-emerald-600 peer-focus:ring-2 peer-focus:ring-emerald-500 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
                    <span class="text-sm text-slate-300">Faol</span>
                </label>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">Eslatma</label>
            <textarea name="notes" rows="2"
                      class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
                      placeholder="Ixtiyoriy izoh...">{{ old('notes') }}</textarea>
        </div>
    </div>

    <div class="flex items-center gap-3 mt-6">
        <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
            <i class="fa-solid fa-check mr-1"></i> Yaratish
        </button>
        <a href="{{ route('admin.ads.index') }}" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-lg transition-colors">
            Bekor qilish
        </a>
    </div>
</form>

@endsection
