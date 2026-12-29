<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Stream;
use Illuminate\Http\Request;

class StreamController extends Controller
{
    public function index()
    {
        $streams = Stream::with('channel:id,name,slug')
            ->orderBy('channel_id')
            ->orderBy('priority')
            ->paginate(30);

        return view('admin.streams.index', compact('streams'));
    }

    public function create()
    {
        $channels = Channel::active()->orderBy('name')->get(['id', 'name']);

        return view('admin.streams.create', compact('channels'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'is_primary' => $request->boolean('is_primary'),
            'is_active' => $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'channel_id' => 'required|exists:channels,id',
            'label' => 'required|string|max:100',
            'url' => 'required|url|max:2048',
            'quality' => 'nullable|string|max:20',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
            'priority' => 'integer|min:0',
        ]);

        // If primary, unset others for same channel
        if (! empty($validated['is_primary'])) {
            Stream::where('channel_id', $validated['channel_id'])
                ->update(['is_primary' => false]);
        }

        Stream::create($validated);

        return redirect()->route('admin.streams.index')
            ->with('success', 'Stream created successfully.');
    }

    public function edit(Stream $stream)
    {
        // Nofaol kanallar ham: ro'yxatda bo'lmasa brauzer birinchisini tanlab, saqlashda oqim begona kanalga o'tardi
        $channels = Channel::orderBy('name')->get(['id', 'name']);

        return view('admin.streams.edit', compact('stream', 'channels'));
    }

    public function update(Request $request, Stream $stream)
    {
        $request->merge([
            'is_primary' => $request->boolean('is_primary'),
            'is_active' => $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'channel_id' => 'required|exists:channels,id',
            'label' => 'required|string|max:100',
            'url' => 'required|url|max:2048',
            'quality' => 'nullable|string|max:20',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
            'priority' => 'integer|min:0',
        ]);

        if (! empty($validated['is_primary'])) {
            Stream::where('channel_id', $validated['channel_id'])
                ->where('id', '!=', $stream->id)
                ->update(['is_primary' => false]);
        }

        $stream->update($validated);

        return redirect()->route('admin.streams.index')
            ->with('success', 'Stream updated successfully.');
    }

    public function destroy(Stream $stream)
    {
        $stream->delete();

        return redirect()->route('admin.streams.index')
            ->with('success', 'Stream deleted successfully.');
    }
}
