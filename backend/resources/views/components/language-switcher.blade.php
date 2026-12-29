{{-- Language Switcher --}}
<div x-data="{ open: false }" class="relative">
    <button x-on:click="open = !open"
            x-on:click.away="open = false"
            x-on:keydown.escape.window="open = false"
            type="button" :aria-expanded="open" aria-label="{{ __('Languages') }}: {{ strtoupper(app()->getLocale()) }}"
            class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm font-medium text-slate-300 hover:text-white hover:bg-slate-800 transition-colors">
        <i class="fa-solid fa-globe text-slate-400"></i>
        <span class="uppercase font-bold">{{ app()->getLocale() }}</span>
        <svg class="w-4 h-4 transition-transform" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <div x-show="open"
         x-transition:enter="transition ease-out duration-100"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-75"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         class="absolute right-0 mt-2 w-48 bg-slate-800 border border-slate-700 rounded-xl shadow-xl overflow-hidden z-50">
        @if(isset($enabledLanguages))
            @foreach($enabledLanguages as $lang)
                @php
                    // Build the URL for this language — only replace locale on localized routes
                    $currentPath = request()->path();
                    $segments = explode('/', $currentPath);
                    $firstSegment = $segments[0] ?? '';
                    $isLocalized = preg_match('/^[a-z]{2}$/', $firstSegment)
                        && !in_array($firstSegment, ['admin', 'api']);
                    if (isset($languageUrls[$lang->code])) {
                        // Yo'li tilga bog'liq sahifa (yangilik): faqat locale'ni
                        // almashtirish begona slug yoki 404 beradi.
                        $langUrl = $languageUrls[$lang->code];
                    } elseif ($isLocalized) {
                        $segments[0] = $lang->code;
                        $langUrl = '/' . implode('/', $segments);
                    } else {
                        $langUrl = route('home', ['locale' => $lang->code]);
                    }
                @endphp
                <a href="{{ $langUrl }}"
                   class="flex items-center justify-between px-4 py-3 text-sm transition-colors
                          {{ app()->getLocale() === $lang->code
                              ? 'bg-red-600/20 text-red-400 font-semibold'
                              : 'text-slate-300 hover:bg-slate-700 hover:text-white' }}"
                   lang="{{ $lang->code }}" dir="{{ $lang->direction }}">
                    <span>{{ $lang->native_name ?? $lang->name }}</span>
                    <span class="text-xs uppercase text-slate-500">{{ $lang->code }}</span>
                </a>
            @endforeach
        @endif
    </div>
</div>
