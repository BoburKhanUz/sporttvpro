<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Services\LanguageService;
use Illuminate\Http\Request;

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
            'status'     => $request->boolean('status'),
            'is_default' => $request->boolean('is_default'),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'native_name' => 'nullable|string|max:100',
            'direction' => 'required|in:ltr,rtl',
            'status' => 'boolean',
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
            'status'     => $request->boolean('status'),
            'is_default' => $request->boolean('is_default'),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'native_name' => 'nullable|string|max:100',
            'direction' => 'required|in:ltr,rtl',
            'status' => 'boolean',
            'is_default' => 'boolean',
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
