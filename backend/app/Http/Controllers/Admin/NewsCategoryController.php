<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsCategory;
use Illuminate\Http\Request;

class NewsCategoryController extends Controller
{
    public function index()
    {
        $categories = NewsCategory::orderBy('name')->paginate(20);

        return view('admin.news-categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.news-categories.create');
    }

    public function store(Request $request)
    {
        $request->merge([
            'is_active' => $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:news_categories,slug',
            'is_active' => 'boolean',
        ]);

        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }

        NewsCategory::create($validated);

        return redirect()->route('admin.news-categories.index')
            ->with('success', 'News category created successfully.');
    }

    public function edit(NewsCategory $newsCategory)
    {
        return view('admin.news-categories.edit', compact('newsCategory'));
    }

    public function update(Request $request, NewsCategory $newsCategory)
    {
        $request->merge([
            'is_active' => $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:news_categories,slug,'.$newsCategory->id,
            'is_active' => 'boolean',
        ]);

        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }

        $newsCategory->update($validated);

        return redirect()->route('admin.news-categories.index')
            ->with('success', 'News category updated successfully.');
    }

    public function destroy(NewsCategory $newsCategory)
    {
        $newsCategory->delete();

        return redirect()->route('admin.news-categories.index')
            ->with('success', 'News category deleted successfully.');
    }
}
