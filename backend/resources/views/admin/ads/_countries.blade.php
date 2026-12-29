{{-- Davlat tanlash. Matn maydoni asosiy (skriptsiz ham ishlaydi), nomlar va guruhlar — yordamchi. --}}
@php
    $groups = [
        'Markaziy Osiyo' => 'UZ KZ KG TJ TM',
        'MDH' => 'RU BY KZ KG TJ TM UZ AM AZ MD',
        'Arab davlatlari' => 'SA AE QA KW BH OM EG IQ JO LB SY YE PS LY TN DZ MA SD',
        'Ispan tilli' => 'ES MX AR CO CL PE VE EC BO PY UY CR PA DO GT HN SV NI CU PR',
        'Ingliz tilli' => 'US GB CA AU NZ IE',
    ];
@endphp
<div x-data="{
        text: {{ Js::from((string) $value) }},
        get codes() { return [...new Set(this.text.toUpperCase().split(/[\s,;]+/).filter(Boolean))] },
        label(code) { try { const n = new Intl.DisplayNames([{{ Js::from(app()->getLocale()) }}, 'en'], { type: 'region' }).of(code); return n === code ? '?' : n } catch { return '?' } },
        add(list) { this.text = [...new Set([...this.codes, ...list.split(' ')])].join(', ') },
        remove(code) { this.text = this.codes.filter(c => c !== code).join(', ') },
     }">
    <label for="country_codes" class="block text-sm font-medium text-slate-300 mb-1.5">Davlat kodlari</label>
    <input type="text" id="country_codes" name="country_codes" value="{{ $value }}" x-model="text"
           class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent"
           placeholder="UZ, RU, KZ">
    <div class="flex flex-wrap gap-1.5 mt-2">
        @foreach($groups as $name => $codes)
        <button type="button" x-on:click="add('{{ $codes }}')" class="px-2 py-1 rounded bg-slate-700 hover:bg-slate-600 text-xs text-slate-300">+ {{ $name }}</button>
        @endforeach
        <button type="button" x-on:click="text = ''" x-show="codes.length" x-cloak class="px-2 py-1 rounded text-xs text-red-400 hover:text-red-300">Tozalash</button>
    </div>
    <div class="flex flex-wrap gap-1.5 mt-3" x-show="codes.length" x-cloak>
        <template x-for="code in codes" :key="code">
            <button type="button" x-on:click="remove(code)" title="Olib tashlash" class="px-2 py-1 rounded text-xs"
                    :class="label(code) === '?' ? 'bg-red-500/20 text-red-300' : 'bg-blue-500/15 text-blue-300'">
                <b class="font-mono" x-text="code"></b> <span x-text="label(code) === '?' ? 'bunday kod yo\'q' : label(code)"></span> ×
            </button>
        </template>
    </div>
    <p class="text-xs mt-2 text-amber-400" x-show="!codes.length" x-cloak>Bo'sh: reklama hamma davlatda chiqadi.</p>
    @error('country_codes') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
</div>
