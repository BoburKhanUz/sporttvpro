<?php

namespace Database\Seeders;

use App\Models\Channel;
use App\Models\SportsCategory;
use Illuminate\Database\Seeder;

/**
 * Egasi o'zi bepul efirga uzatadigan sport kanallari.
 *
 * Ochiq IPTV ro'yxatlarida pullik kanallarning (DAZN, beIN, Eurosport)
 * o'g'irlangan nusxalari ham bor. Ular ATAYLAB olinmagan: huquq egasi butun
 * saytni yoptirishi mumkin. Shu ro'yxatga qo'shishdan oldin kanal egasining
 * o'z saytida bepul efir borligini tekshiring.
 *
 * Bepul efir — boshqa saytga joylashga yozma ruxsat DEGANI EMAS. Shu sababli
 * bu seeder production'da avtomatik yurmaydi (DatabaseSeeder).
 *
 * `is_direct`: har birida manifest ham, segment ham CORS bilan ochilishi
 * tekshirilgan (2026-12-27), video serverimizdan o'tmaydi.
 */
class FreeSportsChannelsSeeder extends Seeder
{
    private const WURL = '.wurl.com/master/f36d25e7e52f1ba8d7e56eb859c636563214f541/';

    /** [slug, nom, sport, til, davlat kodi, davlat, logo, oqimlar] */
    private function channels(): array
    {
        return [
            ['fifa-plus', 'FIFA+', 'football', 'English', 'CH', 'Switzerland', 'images/channels/fifa-plus.webp', [
                'https://a62dad94'.self::WURL.'UmFrdXRlblRWLWV1X0ZJRkFQbHVzRW5nbGlzaF9ITFM/playlist.m3u8',
                'https://d2w9q46ikgrcwx.cloudfront.net/v1/sysdata_s_p_a_fifa_7/samsungheadend_us/latest/main/hls/playlist.m3u8',
            ]],
            ['real-madrid-tv', 'Real Madrid TV', 'football', 'English', 'ES', 'Spain', 'images/channels/real-madrid-tv.webp', [
                'https://rmtv.akamaized.net/hls/live/2043154/rmtv-en-web/master.m3u8',
            ]],
            ['sportitalia', 'Sportitalia', 'football', 'Italian', 'IT', 'Italy', 'images/channels/sportitalia.webp', [
                'https://sportsitalia-samsungitaly.amagi.tv/playlist.m3u8',
            ]],
            ['cbc-sport', 'CBC Sport', 'football', 'Azerbaijani', 'AZ', 'Azerbaijan', 'images/channels/cbc-sport.webp', [
                'https://cbcsports-live.lg.mncdn.com/cbcsports_live/cbcsports/playlist.m3u8',
            ]],
            ['tennis-channel', 'Tennis Channel', 'tennis', 'English', 'US', 'United States', 'images/channels/tennis-channel.webp', [
                'https://cdn-ue1-prod.tsv2.amagi.tv/linear/amg01444-tennischannelth-tennischannelnl-samsungnl/playlist.m3u8',
                'https://cdn-uw2-prod.tsv2.amagi.tv/linear/amg01444-tennischannelth-tennischnlintl-lggb/playlist.m3u8',
            ]],
            ['red-bull-tv', 'Red Bull TV', 'motorsport', 'English', 'AT', 'Austria', 'images/channels/red-bull-tv.webp', [
                'https://769a97d9'.self::WURL.'UmFrdXRlblRWLWV1X1JlZEJ1bGxUVl9ITFM/playlist.m3u8',
                'https://3ea22335'.self::WURL.'UmFrdXRlblRWLWdiX1JlZEJ1bGxUVl9ITFM/playlist.m3u8',
            ]],
            ['rally-tv', 'Rally TV', 'motorsport', 'English', 'AT', 'Austria', 'images/channels/rally-tv.webp', [
                'https://rally-tv-live.akamaized.net/hls/live/2117704/RallyTV-Pri/master.m3u8',
            ]],
            ['racer-network', 'RACER Network', 'motorsport', 'English', 'US', 'United States', 'images/channels/racer-network.webp', [
                'https://amg00378-mavtv-amg00378c3-sportstribal-emea-1325.playouts.now.amagi.tv/mavtv-smn-xm/playlist.m3u8',
                'https://amg00378-amg00378c4-freelivesports-emea-5637.playouts.now.amagi.tv/playlist.m3u8',
            ]],
            ['floracing', 'FloRacing', 'motorsport', 'English', 'US', 'United States', 'images/channels/floracing.webp', [
                'https://amg02278-amg02278c1-flosports-worldwide-7592.playouts.now.amagi.tv/playlist.m3u8',
            ]],
            ['monster-jam', 'Monster Jam', 'motorsport', 'English', 'US', 'United States', 'images/channels/monster-jam.webp', [
                'https://4b9627c7'.self::WURL.'UmFrdXRlblRWLWV1X01vbnN0ZXJKYW1fSExT/playlist.m3u8',
            ]],
            ['flohockey', 'FloHockey', 'hockey', 'English', 'US', 'United States', 'images/channels/flohockey.webp', [
                'https://amg02278-amg02278c2-flosports-worldwide-9916.playouts.now.amagi.tv/playlist.m3u8',
            ]],
            ['pfl-mma', 'PFL MMA', 'boxing', 'English', 'US', 'United States', 'images/channels/pfl-mma.webp', [
                'https://a883593c'.self::WURL.'UmFrdXRlblRWLWV1X1BGTE1NQV9ITFM/playlist.m3u8',
            ]],
            ['glory-kickboxing', 'GLORY Kickboxing', 'boxing', 'English', 'NL', 'Netherlands', 'images/channels/glory-kickboxing.webp', [
                'https://6f972d29'.self::WURL.'UmFrdXRlblRWLWV1X0dsb3J5S2lja2JveGluZ19ITFM/playlist.m3u8',
            ]],
            ['swerve-combat', 'Swerve Combat', 'boxing', 'English', 'US', 'United States', 'images/channels/swerve-combat.webp', [
                'https://linear-253.frequency.stream/dist/xumo/253/hls/master/playlist.m3u8',
            ]],
            ['cricket-gold', 'Cricket Gold', 'cricket', 'English', 'AU', 'Australia', 'images/channels/cricket-gold.webp', [
                'https://streams2.sofast.tv/scheduler/scheduleMaster/418.m3u8',
                'https://d382r3rgbxdixq.cloudfront.net/scheduler/scheduleMaster/418.m3u8',
            ]],
            ['slopes-tv', 'Slopes TV', 'winter-sports', 'English', 'US', 'United States', 'images/channels/slopes-tv.webp', [
                'https://stream-us-east-1.getpublica.com/playlist.m3u8?network_id=2241',
            ]],
            ['eurovision-sport', 'Eurovision Sport', 'athletics', 'English', 'CH', 'Switzerland', 'images/channels/eurovision-sport.webp', [
                'https://amg26268-amg26268c34-amgplt0018.playout.now3.amagi.tv/ts-us-e2-n1/playlist/amg26268-amg26268c34-amgplt0018/playlist.m3u8',
            ]],
            ['strongman', 'Strongman Champions League', 'athletics', 'English', 'GB', 'United Kingdom', 'images/channels/strongman.webp', [
                'https://rightsboosterltd-scl-1-eu.rakuten.wurl.tv/playlist.m3u8',
                'https://rightsboosterltd-scl-2-eu.rakuten.wurl.tv/playlist.m3u8',
            ]],
            ['fuel-tv', 'FUEL TV', null, 'English', 'PT', 'Portugal', 'images/channels/fuel-tv.webp', [
                'https://amg01074-fueltv-fueltvemeaen-rakuten-b6j62.amagi.tv/hls/amagi_hls_data_rakutenAA-fueltvemeaen/CDN/master.m3u8',
            ]],
            ['trace-sport-stars', 'Trace Sport Stars', null, 'English', 'FR', 'France', 'images/channels/trace-sport-stars.webp', [
                'https://amg01131-tracetv-amg01131c2-stirr-us-4392.playouts.now.amagi.tv/playlist.m3u8',
            ]],
            ['world-of-freesports', 'World of Freesports', null, 'English', 'DE', 'Germany', 'images/channels/world-of-freesports.webp', [
                'https://mainstreammedia-worldoffreesportsintl-rakuten.amagi.tv/playlist.m3u8',
            ]],
        ];
    }

    public function run(): void
    {
        $sports = SportsCategory::pluck('id', 'slug');
        $sports['boxing'] ??= $sports['boxing-mma'] ?? null; // eski bazalarda slug boshqacha
        $priority = 100;

        foreach ($this->channels() as [$slug, $name, $sport, $language, $code, $country, $logo, $urls]) {
            // Mavjud kanal qayta yozilmaydi: admin panelda o'chirilgan yoki
            // tahrirlangan bo'lishi mumkin.
            $channel = Channel::firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'sports_category_id' => $sport ? ($sports[$sport] ?? null) : null,
                'broadcast_language' => $language,
                'country_code' => $code,
                'country_name' => $country,
                'logo_path' => $logo,
                'is_active' => true,
                'priority' => $priority--,
            ]);

            if (! $channel->wasRecentlyCreated) {
                continue;
            }

            foreach ($urls as $i => $url) {
                $channel->streams()->create([
                    'label' => $i === 0 ? 'HD' : 'HD '.($i + 1),
                    'url' => $url,
                    'is_primary' => $i === 0,
                    'is_active' => true,
                    'is_direct' => true,
                    'priority' => $i,
                ]);
            }
        }
    }
}
