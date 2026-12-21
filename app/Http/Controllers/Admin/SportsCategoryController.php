<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SportsCategory;
use Illuminate\Http\Request;

class SportsCategoryController extends Controller
{
    public function index()
    {
        $categories = SportsCategory::orderBy('sort_order')->paginate(20);
        return view('admin.sports-categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.sports-categories.create');
    }

    public function store(Request $request)
    {
        $request->merge([
            'is_active' => $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:sports_categories,slug',
            'icon' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'sort_order' => 'integer|min:0',
        ]);

        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }

        SportsCategory::create($validated);

        return redirect()->route('admin.sports-categories.index')
            ->with('success', 'Sports category created successfully.');
    }

    public function edit(SportsCategory $sportsCategory)
    {
        return view('admin.sports-categories.edit', compact('sportsCategory'));
    }

    public function update(Request $request, SportsCategory $sportsCategory)
    {
        $request->merge([
            'is_active' => $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:sports_categories,slug,' . $sportsCategory->id,
            'icon' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'sort_order' => 'integer|min:0',
        ]);

        $sportsCategory->update($validated);

        return redirect()->route('admin.sports-categories.index')
            ->with('success', 'Sports category updated successfully.');
    }

    public function destroy(SportsCategory $sportsCategory)
    {
        $sportsCategory->delete();
        return redirect()->route('admin.sports-categories.index')
            ->with('success', 'Sports category deleted successfully.');
    }
}
