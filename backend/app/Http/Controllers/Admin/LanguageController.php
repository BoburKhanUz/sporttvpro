<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Services\LanguageService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    public function __construct(
        protected LanguageService $languageService,
    ) {}

    public function index()
    {
        $languages = Language::orderBy('sort_order')->paginate(20);

        return view('admin.languages.index', compact('languages'));
    }

    public function create()
    {
        return view('admin.languages.create');
    }

    public function store(Request $request)
    {
        $request->merge([
            'code' => strtolower(trim((string) $request->input('code'))),
            'status' => $request->boolean('status'),
            'is_default' => $request->boolean('is_default'),
        ]);

        $validated = $request->validate([
            // Aynan 2 harf: marshrutdagi {locale} faqat [a-z]{2} ni qabul qiladi,
            // uzunroq kodli til saqlanardi-yu, sahifalari 404 berardi.
            'code' => ['required', 'regex:/^[a-z]{2}$/', Rule::unique('languages', 'code')],
            'name' => 'required|string|max:100',
            'native_name' => 'nullable|string|max:100',
            'direction' => 'required|in:ltr,rtl',
            // Nofaol asosiy til bo'lsa sayt o'zini o'ziga cheksiz yo'naltiradi
            'status' => ['boolean', 'accepted_if:is_default,true'],
            'is_default' => 'boolean',
        ]);

        if (! empty($validated['is_default'])) {
            Language::where('is_default', true)->update(['is_default' => false]);
        }

        Language::create($validated);
        $this->languageService->clearCache();

        return redirect()->route('admin.languages.index')
            ->with('success', 'Language created successfully.');
    }

    public function edit(Language $language)
    {
        return view('admin.languages.edit', compact('language'));
    }

    public function update(Request $request, Language $language)
    {
        $request->merge([
            'code' => strtolower(trim((string) $request->input('code'))),
            'status' => $request->boolean('status'),
            'is_default' => $request->boolean('is_default'),
        ]);

        $validated = $request->validate([
            // Aynan 2 harf: marshrutdagi {locale} faqat [a-z]{2} ni qabul qiladi,
            // uzunroq kodli til saqlanardi-yu, sahifalari 404 berardi.
            'code' => ['required', 'regex:/^[a-z]{2}$/', Rule::unique('languages', 'code')->ignore($language)],
            'name' => 'required|string|max:100',
            'native_name' => 'nullable|string|max:100',
            'direction' => 'required|in:ltr,rtl',
            'status' => ['boolean', 'accepted_if:is_default,true'],
            // Belgini olib tashlab bo'lmaydi: asosiy tilsiz qolmaslik uchun boshqa til asosiy qilinadi
            'is_default' => ['boolean', Rule::when($language->is_default, 'accepted')],
        ]);

        if (! empty($validated['is_default'])) {
            Language::where('is_default', true)->where('id', '!=', $language->id)->update(['is_default' => false]);
        }

        $language->update($validated);
        $this->languageService->clearCache();

        return redirect()->route('admin.languages.index')
            ->with('success', 'Language updated successfully.');
    }

    public function destroy(Language $language)
    {
        abort_if($language->is_default, 403, 'Cannot delete the default language.');
        $language->delete();
        $this->languageService->clearCache();

        return redirect()->route('admin.languages.index')
            ->with('success', 'Language deleted successfully.');
    }
}
