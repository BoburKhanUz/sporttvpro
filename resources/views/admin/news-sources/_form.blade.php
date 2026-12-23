{{--
    RSS manba formasi — create va edit uchun umumiy.

    SALOMATLIK USTUNLARI BU YERDA YO'Q (`fail_count`, `last_checked_at`,
    `last_item_at`). Ularni faqat `news:check-sources` yozadi — qo'lda
    o'zgartirish mumkin bo'lsa, ko'rsatkichga ishonib bo'lmasdi.
    Nosozlik hisobini tozalash uchun ro'yxatdagi alohida tugma bor.
--}}

@php
    $source = $newsSource ?? null;
@endphp

<div class="space-y-5">
    <div>
        <label class="block text-sm font-medium text-slate-300 mb-1.5">Nomi</label>
        <input type="text" name="name" required
               value="{{ old('name', $source->name ?? '') }}"
               placeholder="BBC Sport – Football"
               class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                      focus:border-red-500 focus:outline-none">
        @error('name') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-300 mb-1.5">RSS URL</label>
        <input type="url" name="rss" required
               value="{{ old('rss', $source->rss ?? '') }}"
               placeholder="https://example.com/feed.xml"
               class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                      focus:border-red-500 focus:outline-none font-mono text-sm">
        {{-- UNIQUE: config'da aynan shu xato bor edi — ikkita manba bir xil
             URL ga ishora qilardi, ya'ni bir lenta ikki marta so'ralib,
             ikkinchi sportning maqolalari umuman kelmasdi. --}}
        <p class="text-xs text-slate-500 mt-1">
            Takrorlanmasligi shart: bir xil URL ikki marta qo'shilsa, lenta ikki marta so'raladi.
        </p>
        @error('rss') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
    </div>

    <div class="grid sm:grid-cols-3 gap-4">
        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">Til</label>
            <input type="text" name="language" required maxlength="2"
                   value="{{ old('language', $source->language ?? 'en') }}"
                   class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                          focus:border-red-500 focus:outline-none">
            @error('language') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">Sport kategoriyasi</label>
            <select name="sports_category_id"
                    class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                           focus:border-red-500 focus:outline-none">
                <option value="">—</option>
                @foreach($sportsCategories as $category)
                    <option value="{{ $category->id }}"
                        @selected(old('sports_category_id', $source->sports_category_id ?? null) == $category->id)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">Yangilik kategoriyasi</label>
            <select name="news_category_id"
                    class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                           focus:border-red-500 focus:outline-none">
                <option value="">— (matndan aniqlanadi)</option>
                @foreach($newsCategories as $category)
                    <option value="{{ $category->id }}"
                        @selected(old('news_category_id', $source->news_category_id ?? null) == $category->id)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-300 mb-1.5">Doimiy teglar</label>
        <input type="text" name="default_tags"
               value="{{ old('default_tags', implode(', ', $source->default_tags ?? [])) }}"
               placeholder="premier-league, england"
               class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                      focus:border-red-500 focus:outline-none">
        <p class="text-xs text-slate-500 mt-1">
            Vergul bilan ajrating. Shu manbaning HAR BIR maqolasiga qo'shiladi
            (kalit so'z orqali aniqlanadiganlardan tashqari).
        </p>
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1.5">Tartib</label>
            <input type="number" name="sort_order" min="0"
                   value="{{ old('sort_order', $source->sort_order ?? 0) }}"
                   class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white
                          focus:border-red-500 focus:outline-none">
        </div>

        <div class="flex items-end">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="enabled" value="1"
                       @checked(old('enabled', $source->enabled ?? true))
                       class="rounded bg-slate-800 border-slate-700 text-red-600 focus:ring-red-500">
                <span class="text-sm text-slate-300">Yoqilgan</span>
            </label>
        </div>
    </div>
</div>
