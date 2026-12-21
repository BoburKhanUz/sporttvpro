<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MatchController extends Controller
{
    public function index(Request $request)
    {
        $query = SportMatch::with(['sport:id,name', 'primaryChannel:id,name'])
            ->latest('kickoff_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('sport')) {
            $query->where('sports_category_id', $request->sport);
        }
        if ($request->filled('q')) {
            $q = $request->q;
            $query->where(fn ($s) =>
                $s->where('home_team', 'ilike', "%{$q}%")
                  ->orWhere('away_team',  'ilike', "%{$q}%")
                  ->orWhere('league',     'ilike', "%{$q}%")
            );
        }
        if ($request->filled('no_channel')) {
            $query->whereNull('channel_id');
        }

        $matches = $query->paginate(30)->withQueryString();
        $sports  = SportsCategory::active()->orderBy('sort_order')->get(['id', 'name']);

        return view('admin.matches.index', compact('matches', 'sports'));
    }

    public function create()
    {
        $sports = SportsCategory::active()->orderBy('sort_order')->get();
        $channels = Channel::active()->orderBy('name')->get(['id', 'name']);

        return view('admin.matches.create', compact('sports', 'channels'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $validated = $request->validate([
            'home_team'           => 'required|string|max:255',
            'away_team'           => 'required|string|max:255',
            'kickoff_at'          => 'required|date',
            'status'              => 'required|in:scheduled,live,finished,postponed,cancelled',
            'sports_category_id'  => 'nullable|exists:sports_categories,id',
            'channel_id'          => 'nullable|exists:channels,id',
            'slug'                => 'nullable|string|max:255|unique:matches,slug',
            'league'              => 'nullable|string|max:255',
            'venue'               => 'nullable|string|max:255',
            'score'               => 'nullable|string|max:50',
            'description'         => 'nullable|string',
            'meta_title'          => 'nullable|string|max:255',
            'meta_description'    => 'nullable|string|max:500',
            'is_featured'         => 'boolean',
            'home_team_logo'      => 'nullable|image|max:2048',
            'away_team_logo'      => 'nullable|image|max:2048',
            'broadcast_channels'  => 'nullable|array',
            'broadcast_channels.*' => 'exists:channels,id',
        ]);

        if ($request->hasFile('home_team_logo')) {
            $validated['home_team_logo'] = $request->file('home_team_logo')->store('matches', 'public');
        } else {
            unset($validated['home_team_logo']);
        }
        if ($request->hasFile('away_team_logo')) {
            $validated['away_team_logo'] = $request->file('away_team_logo')->store('matches', 'public');
        } else {
            unset($validated['away_team_logo']);
        }

        $broadcastChannels = $validated['broadcast_channels'] ?? [];
        unset($validated['broadcast_channels']);

        if (empty($validated['slug'])) {
            unset($validated['slug']);
        }

        $match = SportMatch::create($validated);

        if ($broadcastChannels) {
            $match->channels()->sync($broadcastChannels);
        }

        return redirect()->route('admin.matches.index')
            ->with('success', 'Match created successfully.');
    }

    public function edit(SportMatch $match)
    {
        $match->load('channels');
        $sports = SportsCategory::active()->orderBy('sort_order')->get();
        $channels = Channel::active()->orderBy('name')->get(['id', 'name']);

        return view('admin.matches.edit', compact('match', 'sports', 'channels'));
    }

    public function update(Request $request, SportMatch $match)
    {
        $request->merge([
            'is_featured' => $request->boolean('is_featured'),
        ]);

        $validated = $request->validate([
            'home_team'           => 'required|string|max:255',
            'away_team'           => 'required|string|max:255',
            'kickoff_at'          => 'required|date',
            'status'              => 'required|in:scheduled,live,finished,postponed,cancelled',
            'sports_category_id'  => 'nullable|exists:sports_categories,id',
            'channel_id'          => 'nullable|exists:channels,id',
            'slug'                => 'nullable|string|max:255|unique:matches,slug,' . $match->id,
            'league'              => 'nullable|string|max:255',
            'venue'               => 'nullable|string|max:255',
            'score'               => 'nullable|string|max:50',
            'description'         => 'nullable|string',
            'meta_title'          => 'nullable|string|max:255',
            'meta_description'    => 'nullable|string|max:500',
            'is_featured'         => 'boolean',
            'home_team_logo'      => 'nullable|image|max:2048',
            'away_team_logo'      => 'nullable|image|max:2048',
            'broadcast_channels'  => 'nullable|array',
            'broadcast_channels.*' => 'exists:channels,id',
        ]);

        unset($validated['home_team_logo'], $validated['away_team_logo']);

        if ($request->hasFile('home_team_logo')) {
            if ($match->home_team_logo) {
                Storage::disk('public')->delete($match->home_team_logo);
            }
            $validated['home_team_logo'] = $request->file('home_team_logo')->store('matches', 'public');
        }
        if ($request->hasFile('away_team_logo')) {
            if ($match->away_team_logo) {
                Storage::disk('public')->delete($match->away_team_logo);
            }
            $validated['away_team_logo'] = $request->file('away_team_logo')->store('matches', 'public');
        }

        $broadcastChannels = $validated['broadcast_channels'] ?? [];
        unset($validated['broadcast_channels']);

        $match->update($validated);
        $match->channels()->sync($broadcastChannels);

        return redirect()->route('admin.matches.index')
            ->with('success', 'Match updated successfully.');
    }

    public function destroy(SportMatch $match)
    {
        if ($match->home_team_logo) {
            Storage::disk('public')->delete($match->home_team_logo);
        }
        if ($match->away_team_logo) {
            Storage::disk('public')->delete($match->away_team_logo);
        }

        $match->delete();

        return redirect()->route('admin.matches.index')
            ->with('success', 'Match deleted successfully.');
    }
}
