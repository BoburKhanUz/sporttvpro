@extends('layouts.admin')
@section('title', __('Edit') . ': ' . ($news->translations->first()?->title ?? 'News #' . $news->id))

@section('content')
@php
    $existingTranslations = $news->translations->map(fn($t) => [
        'language_id' => (string) $t->language_id,
        'title' => $t->title,
        'slug' => $t->slug,
        'slugManual' => true,
        'excerpt' => $t->excerpt ?? '',
        'content' => $t->content,
        'meta_title' => $t->meta_title ?? '',
        'meta_description' => $t->meta_description ?? '',
    ])->toArray();
    $selectedTagIds = $news->tags->pluck('id')->toArray();
@endphp

<form action="{{ route('admin.news.update', $news) }}" method="POST" enctype="multipart/form-data"
      x-data="newsEditForm()" @submit.prevent="submitForm($el)">
    @csrf @method('PUT')

    <div class="grid lg:grid-cols-3 gap-6">
        {{-- Left Column: Main Content --}}
        <div class="lg:col-span-2 space-y-6">

            {{-- Translation Tabs --}}
            <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
                {{-- Tab Headers --}}
                <div class="flex items-center border-b border-slate-800 overflow-x-auto">
                    <template x-for="(tr, i) in translations" :key="i">
                        <button type="button"
                                @click="activeTab = i"
                                :class="activeTab === i
                                    ? 'border-b-2 border-red-500 text-white bg-slate-800/50'
                                    : 'text-slate-500 hover:text-slate-300 hover:bg-slate-800/30'"
                                class="flex items-center gap-2 px-5 py-3 text-sm font-medium transition-all whitespace-nowrap">
                            <span class="w-2 h-2 rounded-full" :class="tr.title ? 'bg-emerald-500' : 'bg-slate-600'"></span>
                            <span x-text="tr.lang_name"></span>
                        </button>
                    </template>
                </div>

                {{-- Tab Content --}}
                <template x-for="(tr, i) in translations" :key="'tab-' + i">
                    <div x-show="activeTab === i" class="p-6 space-y-5">
                        <input type="hidden" :name="'translations[' + i + '][language_id]'" :value="tr.language_id">

                        {{-- Title --}}
                        <div>
                            <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Title') }} *</label>
                            <input type="text" :name="'translations[' + i + '][title]'"
                                   x-model="tr.title"
                                   required placeholder="{{ __('Enter article title...') }}"
                                   class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl focus:border-red-500 focus:ring-1 focus:ring-red-500 transition-colors text-lg font-semibold">
                            <p class="text-xs text-slate-500 mt-1" x-show="tr.title">
                                <span x-text="tr.title.length"></span>/255 {{ __('characters') }}
                            </p>
                        </div>

                        {{-- Excerpt --}}
                        <div>
                            <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Excerpt') }}</label>
                            <textarea :name="'translations[' + i + '][excerpt]'" x-model="tr.excerpt" rows="3"
                                      placeholder="{{ __('Short summary of the article...') }}"
                                      class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:border-red-500 focus:ring-1 focus:ring-red-500 transition-colors resize-none"></textarea>
                        </div>

                        {{-- Content (CKEditor) --}}
                        <div>
                            <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Content') }} *</label>
                            <input type="hidden" :name="'translations[' + i + '][content]'" :value="tr.content">
                            <div x-init="$nextTick(() => initEditor($el, tr, 'edit', i))" class="ck-dark"></div>
                        </div>

                        {{-- SEO Meta (Collapsible) --}}
                        <details class="group" open>
                            <summary class="flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-400 hover:text-slate-200 transition-colors py-2">
                                <i class="fa-solid fa-magnifying-glass text-red-400"></i>
                                {{ __('SEO Settings') }}
                                <i class="fa-solid fa-chevron-down text-xs transition-transform group-open:rotate-180"></i>
                            </summary>
                            <div class="grid sm:grid-cols-2 gap-4 mt-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Meta Title') }}</label>
                                    <input type="text" :name="'translations[' + i + '][meta_title]'" x-model="tr.meta_title"
                                           class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm focus:border-red-500 transition-colors">
                                    <p class="text-xs mt-1" :class="(tr.meta_title?.length || 0) > 60 ? 'text-amber-400' : 'text-slate-600'">
                                        <span x-text="tr.meta_title?.length || 0"></span>/60
                                    </p>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Meta Description') }}</label>
                                    <input type="text" :name="'translations[' + i + '][meta_description]'" x-model="tr.meta_description"
                                           class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm focus:border-red-500 transition-colors">
                                    <p class="text-xs mt-1" :class="(tr.meta_description?.length || 0) > 160 ? 'text-amber-400' : 'text-slate-600'">
                                        <span x-text="tr.meta_description?.length || 0"></span>/160
                                    </p>
                                </div>
                            </div>
                        </details>
                    </div>
                </template>
            </div>
        </div>

        {{-- Right Sidebar --}}
        <div class="space-y-6">
            {{-- Publish Card --}}
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5 space-y-4">
                <h3 class="font-semibold text-sm uppercase tracking-wide text-slate-400">
                    <i class="fa-solid fa-paper-plane mr-1.5"></i> {{ __('Publish') }}
                </h3>

                {{-- Info bar --}}
                <div class="flex items-center gap-3 text-xs text-slate-500 bg-slate-800/50 rounded-lg px-3 py-2">
                    <span><i class="fa-regular fa-clock mr-1"></i> {{ __('Created') }}: {{ $news->created_at->format('M d, Y') }}</span>
                    @if($news->updated_at->gt($news->created_at))
                    <span>· {{ __('Updated') }}: {{ $news->updated_at->diffForHumans() }}</span>
                    @endif
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Status') }} *</label>
                    <select name="status" required class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:border-red-500 transition-colors">
                        @foreach(['draft' => '📝 Draft', 'ready' => '✅ Ready', 'published' => '🚀 Published', 'archived' => '📦 Archived'] as $val => $label)
                        <option value="{{ $val }}" {{ old('status', $news->status) === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Publish Date') }} (UTC)</label>
                    <input type="datetime-local" name="published_at" value="{{ old('published_at', $news->published_at?->format('Y-m-d\TH:i')) }}"
                           class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:border-red-500 transition-colors">
                </div>

                <label class="flex items-center gap-2.5 cursor-pointer p-2.5 bg-slate-800/50 rounded-xl hover:bg-slate-800 transition-colors">
                    <input type="hidden" name="is_featured" value="0">
                    <input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $news->is_featured) ? 'checked' : '' }}
                           class="w-4 h-4 rounded bg-slate-700 border-slate-600 text-red-500 focus:ring-red-500">
                    <div>
                        <span class="text-sm text-slate-200 font-medium">{{ __('Featured') }}</span>
                        <p class="text-xs text-slate-500">{{ __('Show on homepage') }}</p>
                    </div>
                </label>

                <div class="flex gap-2 pt-2">
                    <button type="submit" class="flex-1 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors">
                        <i class="fa-solid fa-check mr-1"></i> {{ __('Update') }}
                    </button>
                    <a href="{{ route('admin.news.index') }}" class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-xl transition-colors">
                        {{ __('Cancel') }}
                    </a>
                </div>
            </div>

            {{-- Category & Sport --}}
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5 space-y-4">
                <h3 class="font-semibold text-sm uppercase tracking-wide text-slate-400">
                    <i class="fa-solid fa-folder mr-1.5"></i> {{ __('Classification') }}
                </h3>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('News Category') }}</label>
                    <select name="news_category_id" class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:border-red-500 transition-colors">
                        <option value="">— {{ __('None') }} —</option>
                        @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ old('news_category_id', $news->news_category_id) == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Sport') }}</label>
                    <select name="sports_category_id" class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:border-red-500 transition-colors">
                        <option value="">— {{ __('None') }} —</option>
                        @foreach($sports as $sport)
                        <option value="{{ $sport->id }}" {{ old('sports_category_id', $news->sports_category_id) == $sport->id ? 'selected' : '' }}>{{ $sport->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Image --}}
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5 space-y-4"
                 x-data="{ preview: {{ $news->image_path ? '\'' . asset('storage/' . $news->image_path) . '\'' : 'null' }}, changed: false }">
                <h3 class="font-semibold text-sm uppercase tracking-wide text-slate-400">
                    <i class="fa-solid fa-image mr-1.5"></i> {{ __('Featured Image') }}
                </h3>
                <div>
                    <template x-if="preview">
                        <div class="relative mb-3">
                            <img :src="preview" class="w-full aspect-video rounded-xl object-cover border border-slate-700">
                            <button type="button" @click="preview = null; changed = true; $refs.imgInput.value = ''"
                                    class="absolute top-2 right-2 w-7 h-7 bg-black/70 hover:bg-red-600 rounded-lg flex items-center justify-center transition-colors">
                                <i class="fa-solid fa-xmark text-xs text-white"></i>
                            </button>
                        </div>
                    </template>
                    <label class="flex flex-col items-center justify-center p-6 border-2 border-dashed border-slate-700 rounded-xl cursor-pointer hover:border-red-500/50 hover:bg-red-500/5 transition-all"
                           x-show="!preview">
                        <i class="fa-solid fa-cloud-arrow-up text-2xl text-slate-600 mb-2"></i>
                        <span class="text-sm text-slate-500">{{ __('Click to upload') }}</span>
                        <span class="text-xs text-slate-600 mt-1">PNG, JPG, WebP ({{ __('max') }} 5MB)</span>
                        <input type="file" name="image" accept="image/*" class="hidden" x-ref="imgInput"
                               @change="preview = URL.createObjectURL($event.target.files[0]); changed = true">
                    </label>
                </div>
                @error('image') <p class="text-red-400 text-xs">{{ $message }}</p> @enderror
            </div>

            {{-- Tags --}}
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5" x-data="tagInput()">
                <h3 class="font-semibold text-sm uppercase tracking-wide text-slate-400 mb-3">
                    <i class="fa-solid fa-tags mr-1.5"></i> {{ __('Tags') }}
                </h3>
                <div class="flex flex-wrap gap-1.5 mb-2" x-show="tags.length">
                    <template x-for="(tag, i) in tags" :key="i">
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-red-600/20 border border-red-500/50 text-red-400 text-xs font-medium rounded-lg">
                            <span x-text="tag"></span>
                            <button type="button" @click="tags.splice(i, 1)" class="hover:text-white"><i class="fa-solid fa-xmark text-[10px]"></i></button>
                        </span>
                    </template>
                </div>
                <input type="text" x-ref="tagField" @keydown.enter.prevent="addTag()" @keydown.comma.prevent="addTag()"
                       placeholder="{{ __('Type tag and press Enter or comma...') }}"
                       class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:border-red-500 transition-colors">
                <input type="hidden" name="tags_string" :value="tags.join(',')">
                <p class="text-xs text-slate-600 mt-1.5">{{ __('Separate tags with Enter or comma') }}</p>
            </div>

            {{-- Source --}}
            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5 space-y-4">
                <h3 class="font-semibold text-sm uppercase tracking-wide text-slate-400">
                    <i class="fa-solid fa-link mr-1.5"></i> {{ __('Source') }}
                </h3>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Source Name') }}</label>
                    <input type="text" name="source_name" value="{{ old('source_name', $news->source_name) }}"
                           placeholder="ESPN, BBC Sport..." class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:border-red-500 transition-colors">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Source URL') }}</label>
                    <input type="url" name="source_url" value="{{ old('source_url', $news->source_url) }}"
                           placeholder="https://..." class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:border-red-500 transition-colors">
                </div>
            </div>

            {{-- Danger Zone --}}
            <div class="bg-red-950/30 border border-red-900/50 rounded-2xl p-5">
                <h3 class="font-semibold text-sm uppercase tracking-wide text-red-400 mb-3">
                    <i class="fa-solid fa-triangle-exclamation mr-1.5"></i> {{ __('Danger Zone') }}
                </h3>
                <form action="{{ route('admin.news.destroy', $news) }}" method="POST"
                      onsubmit="return confirm('{{ __('Are you sure you want to delete this article?') }}')">
                    @csrf @method('DELETE')
                    <button type="submit" class="px-4 py-2 bg-red-600/20 hover:bg-red-600 text-red-400 hover:text-white text-sm font-medium rounded-xl border border-red-800 transition-all">
                        <i class="fa-solid fa-trash mr-1"></i> {{ __('Delete Article') }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</form>

@push('scripts')
<script>
const ALL_LANGUAGES = [
    @foreach($languages as $lang)
    { id: '{{ $lang->id }}', name: '{{ $lang->name }} ({{ strtoupper($lang->code) }})' },
    @endforeach
];
const EXISTING = {!! json_encode($existingTranslations ?: []) !!};

function newsEditForm() {
    return {
        activeTab: 0,
        translations: ALL_LANGUAGES.map(lang => {
            const existing = EXISTING.find(t => String(t.language_id) === String(lang.id));
            return {
                language_id: lang.id, lang_name: lang.name,
                title: existing?.title || '',
                excerpt: existing?.excerpt || '', content: existing?.content || '',
                meta_title: existing?.meta_title || '', meta_description: existing?.meta_description || ''
            };
        }),

        submitForm(el) {
            el.submit();
        }
    }
}

function tagInput() {
    return {
        tags: {!! json_encode($news->tags->pluck('name')->toArray()) !!},
        addTag() {
            const val = this.$refs.tagField.value.trim().replace(/,$/,'').trim();
            if (val && !this.tags.includes(val)) this.tags.push(val);
            this.$refs.tagField.value = '';
        }
    }
}

function initEditor(el, tr, prefix, index) {
    const div = document.createElement('div');
    div.innerHTML = tr.content || '';
    el.appendChild(div);
    ClassicEditor.create(div, {
        toolbar: ['heading', '|', 'bold', 'italic', '|', 'link', 'blockQuote', 'insertTable', '|', 'bulletedList', 'numberedList', '|', 'mediaEmbed', '|', 'undo', 'redo'],
        simpleUpload: {
            uploadUrl: '/admin/upload-image',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }
        }
    }).then(editor => {
        editor.model.document.on('change:data', () => { tr.content = editor.getData(); });
    }).catch(err => console.error(err));
}
</script>
@endpush
@endsection