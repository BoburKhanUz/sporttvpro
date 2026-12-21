<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\SportsCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChannelController extends Controller
{
    public function index()
    {
        $channels = Channel::with('sport:id,name')
            ->withCount('streams')
            ->orderByDesc('priority')
            ->paginate(20);

        return view('admin.channels.index', compact('channels'));
    }

    public function create()
    {
        $sports = SportsCategory::active()->orderBy('sort_order')->get();
        return view('admin.channels.create', compact('sports'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'is_active'   => $request->boolean('is_active'),
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $validated = $request->validate([
            'name'                => 'required|string|max:255',
            'slug'                => 'nullable|string|max:255|unique:channels,slug',
            'sports_category_id'  => 'nullable|exists:sports_categories,id',
            'description'         => 'nullable|string',
            'country_code'        => 'nullable|string|max:5',
            'country_name'        => 'nullable|string|max:100',
            'broadcast_language'  => 'nullable|string|max:50',
            'logo'                => 'nullable|image|max:2048',
            'is_active'           => 'boolean',
            'is_featured'         => 'boolean',
            'priority'            => 'integer|min:0',
            'streams'             => 'nullable|array',
            'streams.*.label'     => 'required|string|max:100',
            'streams.*.url'       => 'required|string|max:2048',
            'streams.*.quality'   => 'nullable|string|max:20',
            'streams.*.is_primary' => 'boolean',
            'streams.*.is_active' => 'boolean',
            'streams.*.priority'  => 'integer|min:0',
        ]);

        DB::transaction(function () use ($validated, $request) {
            if ($request->hasFile('logo')) {
                $validated['logo_path'] = $request->file('logo')->store('channels', 'public');
            }

            $streamsData = $validated['streams'] ?? [];
            unset($validated['logo'], $validated['streams']);

            if (empty($validated['slug'])) {
                unset($validated['slug']);
            }

            $channel = Channel::create($validated);

            foreach ($streamsData as $s) {
                $channel->streams()->create([
                    'label'      => $s['label'],
                    'url'        => $s['url'],
                    'quality'    => $s['quality'] ?? null,
                    'is_primary' => !empty($s['is_primary']),
                    'is_active'  => !empty($s['is_active']),
                    'priority'   => (int) ($s['priority'] ?? 0),
                ]);
            }
        });

        return redirect()->route('admin.channels.index')
            ->with('success', 'Channel created successfully.');
    }

    public function edit(Channel $channel)
    {
        $channel->load('streams');
        $sports = SportsCategory::active()->orderBy('sort_order')->get();

        $streamsJson = $channel->streams->map(function ($s) {
            return [
                'id' => $s->id,
                'label' => $s->label,
                'url' => $s->url,
                'quality' => $s->quality,
                'is_primary' => $s->is_primary,
                'is_active' => $s->is_active,
                'priority' => $s->priority,
            ];
        })->values();

        return view('admin.channels.edit', compact('channel', 'sports', 'streamsJson'));
    }

    public function update(Request $request, Channel $channel)
    {
        $request->merge([
            'is_active'   => $request->boolean('is_active'),
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $validated = $request->validate([
            'name'                => 'required|string|max:255',
            'slug'                => 'nullable|string|max:255|unique:channels,slug,' . $channel->id,
            'sports_category_id'  => 'nullable|exists:sports_categories,id',
            'description'         => 'nullable|string',
            'country_code'        => 'nullable|string|max:5',
            'country_name'        => 'nullable|string|max:100',
            'broadcast_language'  => 'nullable|string|max:50',
            'logo'                => 'nullable|image|max:2048',
            'is_active'           => 'boolean',
            'is_featured'         => 'boolean',
            'priority'            => 'integer|min:0',
            'streams'             => 'nullable|array',
            'streams.*.id'        => 'nullable|integer',
            'streams.*.label'     => 'required|string|max:100',
            'streams.*.url'       => 'required|string|max:2048',
            'streams.*.quality'   => 'nullable|string|max:20',
            'streams.*.is_primary' => 'boolean',
            'streams.*.is_active' => 'boolean',
            'streams.*.priority'  => 'integer|min:0',
        ]);

        DB::transaction(function () use ($validated, $request, $channel) {
            if ($request->hasFile('logo')) {
                if ($channel->logo_path) {
                    Storage::disk('public')->delete($channel->logo_path);
                }
                $validated['logo_path'] = $request->file('logo')->store('channels', 'public');
            }

            $streamsData = collect($validated['streams'] ?? []);
            unset($validated['logo'], $validated['streams']);

            if (empty($validated['slug'])) {
                unset($validated['slug']);
            }

            $channel->update($validated);

            // Sync streams
            $keepIds = $streamsData->pluck('id')->filter()->all();
            $channel->streams()->whereNotIn('id', $keepIds)->delete();

            foreach ($streamsData as $s) {
                $payload = [
                    'label'      => $s['label'],
                    'url'        => $s['url'],
                    'quality'    => $s['quality'] ?? null,
                    'is_primary' => !empty($s['is_primary']),
                    'is_active'  => !empty($s['is_active']),
                    'priority'   => (int) ($s['priority'] ?? 0),
                ];

                if (!empty($s['id'])) {
                    $channel->streams()->where('id', $s['id'])->update($payload);
                } else {
                    $channel->streams()->create($payload);
                }
            }
        });

        return redirect()->route('admin.channels.index')
            ->with('success', 'Channel updated successfully.');
    }

    public function destroy(Channel $channel)
    {
        if ($channel->logo_path) {
            Storage::disk('public')->delete($channel->logo_path);
        }
        $channel->delete();

        return redirect()->route('admin.channels.index')
            ->with('success', 'Channel deleted successfully.');
    }
}
