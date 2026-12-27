<?php

namespace Database\Seeders;

use App\Models\Channel;
use App\Models\News;
use Illuminate\Database\Seeder;

/** Lokal muhitni to'ldiradi. Qayta ishga tushirish xavfsiz: nusxa yasamaydi. */
class DemoDataSeeder extends Seeder
{
    /** Eski namuna maqolalar: o'ylab topilgan natijalar (inglizcha slug). */
    private const FAKE_NEWS = [
        'real-madrid-wins-champions-league',
        'manchester-city-signs-new-striker',
        'lakers-win-nba-championship',
        'djokovic-wins-grand-slam',
    ];

    public function run(): void
    {
        $this->hideOldSamples();

        $this->call([
            FreeSportsChannelsSeeder::class,
            DemoNewsSeeder::class,
        ]);
    }

    /**
     * Ilgarigi "ESPN", "beIN" kanallari sinov roligini ko'rsatardi, yangiliklar
     * esa bo'lmagan voqealar haqida edi. O'chirilmaydi, faqat yashiriladi:
     * admin panelda qayta yoqish mumkin.
     */
    private function hideOldSamples(): void
    {
        Channel::whereHas('streams', fn ($q) => $q->where('url', 'like', 'https://test-streams.mux.dev/%'))
            ->whereDoesntHave('streams', fn ($q) => $q->where('url', 'not like', 'https://test-streams.mux.dev/%'))
            ->get()
            ->each(fn (Channel $channel) => $channel->update(['is_active' => false]));

        News::whereHas('translations', fn ($q) => $q->whereIn('slug', self::FAKE_NEWS))
            ->get()
            ->each(fn (News $news) => $news->update(['status' => 'archived']));
    }
}
