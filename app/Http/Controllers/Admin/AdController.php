<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdNetwork;
use App\Models\AdPlacement;
use App\Models\AdSlot;
use App\Services\AdService;
use Illuminate\Http\Request;

class AdController extends Controller
{
    public function __construct(
        protected AdService $adService,
    ) {}

    /* ══════════════════════════════════════════
     * AD NETWORKS — Main entity
     * ══════════════════════════════════════════ */

    public function index()
    {
        $networks = AdNetwork::withCount('placements')
            ->orderByDesc('priority')
            ->paginate(20);

        return view('admin.ads.index', compact('networks'));
    }

    public function create()
    {
        $networkTypes = AdNetwork::distinct()->pluck('network_name')->filter()->sort()->values();

        return view('admin.ads.create', compact('networkTypes'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'is_fallback' => $request->boolean('is_fallback'),
            'is_active'   => $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'network_name'  => 'required|string|max:100',
            'country_codes' => 'nullable|string|max:500',
            'is_fallback'   => 'boolean',
            'is_active'     => 'boolean',
            'priority'      => 'integer|min:0',
            'starts_at'     => 'nullable|date',
            'ends_at'       => 'nullable|date|after_or_equal:starts_at',
            'rpm_estimate'  => 'nullable|numeric|min:0',
            'notes'         => 'nullable|string',
        ]);

        $validated['country_codes'] = $this->parseCountryCodes($validated['country_codes'] ?? null);

        AdNetwork::create($validated);
        $this->adService->clearCache();

        return redirect()->route('admin.ads.index')
            ->with('success', 'Reklama tarmog\'i yaratildi.');
    }

    public function show(AdNetwork $adNetwork)
    {
        $adNetwork->load(['placements.slot']);
        $availableSlots = AdSlot::active()
            ->whereNotIn('id', $adNetwork->placements->pluck('ad_slot_id'))
            ->orderBy('sort_order')
            ->get();

        return view('admin.ads.show', compact('adNetwork', 'availableSlots'));
    }

    public function edit(AdNetwork $adNetwork)
    {
        $networkTypes = AdNetwork::distinct()->pluck('network_name')->filter()->sort()->values();

        return view('admin.ads.edit', compact('adNetwork', 'networkTypes'));
    }

    public function update(Request $request, AdNetwork $adNetwork)
    {
        $request->merge([
            'is_fallback' => $request->boolean('is_fallback'),
            'is_active'   => $request->boolean('is_active'),
        ]);

        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'network_name'  => 'required|string|max:100',
            'country_codes' => 'nullable|string|max:500',
            'is_fallback'   => 'boolean',
            'is_active'     => 'boolean',
            'priority'      => 'integer|min:0',
            'starts_at'     => 'nullable|date',
            'ends_at'       => 'nullable|date|after_or_equal:starts_at',
            'rpm_estimate'  => 'nullable|numeric|min:0',
            'notes'         => 'nullable|string',
        ]);

        $validated['country_codes'] = $this->parseCountryCodes($validated['country_codes'] ?? null);

        $adNetwork->update($validated);
        $this->adService->clearCache();

        return redirect()->route('admin.ads.show', $adNetwork)
            ->with('success', 'Reklama tarmog\'i yangilandi.');
    }

    public function destroy(AdNetwork $adNetwork)
    {
        $adNetwork->delete();
        $this->adService->clearCache();

        return redirect()->route('admin.ads.index')
            ->with('success', 'Reklama tarmog\'i o\'chirildi.');
    }

    public function toggle(AdNetwork $adNetwork)
    {
        $adNetwork->update(['is_active' => ! $adNetwork->is_active]);
        $this->adService->clearCache();

        return back()->with('success', 'Holat o\'zgartirildi.');
    }

    /* ══════════════════════════════════════════
     * PLACEMENTS — Ad code per slot (nested)
     * ══════════════════════════════════════════ */

    public function createPlacement(AdNetwork $adNetwork)
    {
        $usedSlotIds = $adNetwork->placements()->pluck('ad_slot_id');
        $slots = AdSlot::active()->orderBy('sort_order')->get();

        if ($slots->isEmpty()) {
            return redirect()->route('admin.ads.show', $adNetwork)
                ->with('error', 'Slotlar yo\'q. Avval slot yarating.');
        }

        return view('admin.ads.create-placement', compact('adNetwork', 'slots', 'usedSlotIds'));
    }

    public function storePlacement(Request $request, AdNetwork $adNetwork)
    {
        $validated = $request->validate([
            'ad_slot_id' => 'required|exists:ad_slots,id',
            'ad_code'    => 'required|string',
            'is_active'  => 'boolean',
        ]);

        $adNetwork->placements()->create($validated);
        $this->adService->clearCache();

        return redirect()->route('admin.ads.show', $adNetwork)
            ->with('success', 'Reklama kodi qo\'shildi.');
    }

    public function editPlacement(AdNetwork $adNetwork, AdPlacement $placement)
    {
        $placement->load('slot');

        return view('admin.ads.edit-placement', compact('adNetwork', 'placement'));
    }

    public function updatePlacement(Request $request, AdNetwork $adNetwork, AdPlacement $placement)
    {
        $validated = $request->validate([
            'ad_code'   => 'required|string',
            'is_active' => 'boolean',
        ]);

        $placement->update($validated);
        $this->adService->clearCache();

        return redirect()->route('admin.ads.show', $adNetwork)
            ->with('success', 'Reklama kodi yangilandi.');
    }

    public function destroyPlacement(AdNetwork $adNetwork, AdPlacement $placement)
    {
        $placement->delete();
        $this->adService->clearCache();

        return redirect()->route('admin.ads.show', $adNetwork)
            ->with('success', 'Reklama kodi o\'chirildi.');
    }

    /* ══════════════════════════════════════════
     * AD SLOTS — Manage positions
     * ══════════════════════════════════════════ */

    public function slots()
    {
        $slots = AdSlot::withCount('placements')->orderBy('sort_order')->get();
        $predefined = AdSlot::SLOTS;

        return view('admin.ads.slots', compact('slots', 'predefined'));
    }

    public function storeSlot(Request $request)
    {
        $validated = $request->validate([
            'key'         => 'required|string|max:100|unique:ad_slots,key|regex:/^[a-z0-9_]+$/',
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string',
            'type'        => 'required|in:banner,native,video,popup,interstitial',
        ]);

        AdSlot::create($validated);

        return redirect()->route('admin.ads.slots')
            ->with('success', 'Slot yaratildi.');
    }

    public function destroySlot(AdSlot $adSlot)
    {
        $adSlot->delete();
        $this->adService->clearCache();

        return redirect()->route('admin.ads.slots')
            ->with('success', 'Slot o\'chirildi.');
    }

    /* ══════════════════════════════════════════
     * PREVIEW — Test which ad shows
     * ══════════════════════════════════════════ */

    public function preview(Request $request, AdNetwork $adNetwork)
    {
        $slotKey = $request->input('slot');
        $country = strtoupper($request->input('country', 'UZ'));

        if (! $slotKey) {
            return response()->json(['error' => 'Slot key required'], 422);
        }

        $result = $this->adService->previewAdForSlot($slotKey, $country);

        if (! $result) {
            return response()->json([
                'match'   => false,
                'country' => $country,
                'slot'    => $slotKey,
            ]);
        }

        return response()->json([
            'match'            => true,
            'country'          => $country,
            'slot'             => $slotKey,
            'tier'             => $result['tier'],
            'network_name'     => $result['network']->name,
            'network_type'     => $result['network']->type_display_name,
            'ad_code_preview'  => mb_substr($result['ad_code'], 0, 200),
        ]);
    }

    /* ── Helpers ── */

    protected function parseCountryCodes(?string $input): ?array
    {
        if (empty($input)) {
            return null;
        }

        $codes = array_map(
            fn ($c) => strtoupper(trim($c)),
            explode(',', $input)
        );

        $codes = array_filter($codes, fn ($c) => strlen($c) === 2);

        return ! empty($codes) ? array_values($codes) : null;
    }
}
