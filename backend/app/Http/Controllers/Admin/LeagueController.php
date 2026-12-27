<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\League;
use Illuminate\Http\Request;

/**
 * Ligalar: mavsumni almashtirish va ko'rinishni boshqarish.
 *
 * NEGA KERAK: mavsum faqat LeaguesSeeder da yozilgan edi, ya'ni yangi mavsumga
 * o'tish uchun deploy kerak bo'lardi. O'zbekiston Superligasi esa har bahorda
 * yangi mavsum boshlaydi.
 *
 * `provider` va `provider_code` ATAYIN tahrirlanmaydi: bitta noto'g'ri harf
 * jadvalni jimgina o'ldiradi. Liga qo'shish/o'chirish ham seeder ishi.
 */
class LeagueController extends Controller
{
    public function index()
    {
        $leagues = League::query()
            ->with('sport:id,name')
            ->withMax('standings', 'synced_at')
            ->orderBy('sort_order')
            ->get();

        return view('admin.leagues.index', compact('leagues'));
    }

    public function edit(League $league)
    {
        return view('admin.leagues.edit', compact('league'));
    }

    public function update(Request $request, League $league)
    {
        $request->merge([
            'current_season' => trim((string) $request->input('current_season')),
            'is_active' => $request->boolean('is_active'),
            'has_standings' => $request->boolean('has_standings'),
        ]);

        $validated = $request->validate([
            'current_season' => ['required', 'string', $this->seasonRule($league)],
            'is_active' => 'boolean',
            'has_standings' => 'boolean',
            'sort_order' => 'required|integer|min:0',
        ]);

        // Mass update() emas: model hodisasi SitemapCacheObserver orqali
        // jadval va bosh sahifa keshini tozalaydi.
        $league->update($validated);

        return redirect()->route('admin.leagues.index')
            ->with('success', "Liga yangilandi: {$league->name}");
    }

    /**
     * Mavsum formati ligadagi bilan bir xil qolishi shart.
     *
     * O'yinlar va jadval qatorlari shu satr bo'yicha topiladi: "2027" deb
     * yozilgan mavsumda "2027-2028" qatorlari hech qachon ko'rinmasdi.
     */
    private function seasonRule(League $league): \Closure
    {
        $split = str_contains((string) $league->current_season, '-');
        $unknown = blank($league->current_season);

        return function (string $attribute, mixed $value, \Closure $fail) use ($split, $unknown): void {
            $isYear = preg_match('/^20\d{2}$/', (string) $value) === 1;
            $isSplit = preg_match('/^(20\d{2})-(20\d{2})$/', (string) $value, $m) === 1
                && (int) $m[2] === (int) $m[1] + 1;

            if ($unknown ? ($isYear || $isSplit) : ($split ? $isSplit : $isYear)) {
                return;
            }

            $fail($split || $unknown
                ? "Mavsum 2027-2028 ko'rinishida yozilsin."
                : "Mavsum bitta yil bo'lsin, masalan 2027.");
        };
    }
}
