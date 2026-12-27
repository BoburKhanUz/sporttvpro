@extends('layouts.admin')
@section('title', 'Kod qo\'shish — ' . $adNetwork->name)

@section('content')

<div class="mb-6">
    <a href="{{ route('admin.ads.show', $adNetwork) }}" class="text-sm text-slate-400 hover:text-white transition-colors">
        <i class="fa-solid fa-arrow-left mr-1"></i> {{ $adNetwork->name }}
    </a>
</div>

<form action="{{ route('admin.ads.store-placement', $adNetwork) }}" method="POST" class="max-w-3xl">
    @csrf

    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-5">
        <h3 class="font-bold text-lg border-b border-slate-800 pb-3">
            <i class="fa-solid fa-code text-red-400 mr-2"></i> Reklama kodi qo'shish
        </h3>

        <div class="bg-blue-500/5 border border-blue-500/20 rounded-xl p-4">
            <p class="text-sm text-blue-300">
                <i class="fa-solid fa-circle-info mr-1"></i>
                <strong>{{ $adNetwork->name }}</strong> ({{ $adNetwork->type_display_name }}) tarmoqiga yangi reklama kodi qo'shilmoqda.
                @if($adNetwork->country_codes && count($adNetwork->country_codes))
                    Ushbu tarmoq <strong>{{ implode(', ', $adNetwork->country_codes) }}</strong> davlatlari uchun.
                @else
                    Ushbu tarmoq barcha davlatlar uchun.
                @endif
            </p>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">Slot (pozitsiya) <span class="text-red-400">*</span></label>
            <select name="ad_slot_id" required
                    class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                <option value="">— Slotni tanlang —</option>
                @foreach($slots as $slot)
                <option value="{{ $slot->id }}"
                        {{ (old('ad_slot_id') == $slot->id || request('slot') == $slot->id) ? 'selected' : '' }}
                        {{ $usedSlotIds->contains($slot->id) ? 'disabled' : '' }}>
                    {{ $slot->name }} ({{ $slot->key }})
                    {{ $usedSlotIds->contains($slot->id) ? ' — allaqachon mavjud' : '' }}
                </option>
                @endforeach
            </select>
            @error('ad_slot_id') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">Reklama kodi (HTML/JS) <span class="text-red-400">*</span></label>
            <textarea name="ad_code" rows="10" required
                      class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm font-mono focus:ring-2 focus:ring-red-500 focus:border-transparent"
                      placeholder="<script>...</script> yoki <ins>...</ins>">{{ old('ad_code') }}</textarea>
            <p class="text-xs text-slate-500 mt-1">Reklama tarmoqidan olgan kodingizni to'liq joylashtiring</p>
            @error('ad_code') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
        </div>

        <label class="relative inline-flex items-center gap-3 cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="sr-only peer" {{ old('is_active', '1') ? 'checked' : '' }}>
            <div class="w-11 h-6 bg-slate-700 rounded-full peer-checked:bg-emerald-600 peer-focus:ring-2 peer-focus:ring-emerald-500 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
            <span class="text-sm text-slate-300">Faol holat</span>
        </label>
    </div>

    <div class="flex items-center gap-3 mt-6">
        <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
            <i class="fa-solid fa-plus mr-1"></i> Qo'shish
        </button>
        <a href="{{ route('admin.ads.show', $adNetwork) }}" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-lg transition-colors">
            Bekor qilish
        </a>
    </div>
</form>

@endsection
