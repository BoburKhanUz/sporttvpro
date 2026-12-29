{{-- Yaratish va tahrirlash formasi uchun umumiy. $initial — tillar bo'yicha matn, $initialTags — teglar. --}}
@php
    // Xatodan keyin yozilgan matn yo'qolmasin: old() bazadagi qiymatdan ustun.
    $values = collect(old('translations', $initial))->keyBy('language_id');
    $tagValues = old('tags_string') === null ? $initialTags : array_values(array_filter(array_map('trim', explode(',', old('tags_string')))));
    $tabs = $languages->values()->map(fn ($lang) => [
        'language_id' => $lang->id,
        'lang_name' => $lang->name.' ('.strtoupper($lang->code).')',
    ] + collect(['title', 'excerpt', 'content', 'meta_title', 'meta_description'])
        ->mapWithKeys(fn ($field) => [$field => (string) data_get($values->get($lang->id), $field, '')])->all());
    // Xato boshqa til tabida bo'lsa, admin uni qidirib yurmasin.
    $firstTab = $languages->values()->search(fn ($lang, $i) => $errors->has("translations.{$i}.*")) ?: 0;
@endphp
@push('scripts')
<script>
function newsForm() {
    return { activeTab: {{ $firstTab }}, translations: {{ Js::from($tabs) }} };
}

function tagInput() {
    return {
        tags: {{ Js::from($tagValues) }},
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
