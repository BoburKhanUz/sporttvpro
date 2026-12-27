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
            ['bein-sports-xtra', 'beIN SPORTS XTRA', 'football', 'English', 'US', 'United States', 'images/channels/bein-sports-xtra.webp', [
                'https://bein-xtra-bein.amagi.tv/playlist.m3u8',
                'https://d9ssxzmclhfo4.cloudfront.net/bein_sports.m3u8',
            ]],
            ['tvr-sport', 'TVR Sport', 'football', 'Romanian', 'RO', 'Romania', 'images/channels/tvr-sport.webp', [
                'https://tvr-sport.lg.mncdn.com/tvrsport/smil:tvrsport.smil/playlist.m3u8',
            ]],
            ['jordan-sport', 'Jordan Sport', 'football', 'Arabic', 'JO', 'Jordan', 'images/channels/jordan-sport.webp', [
                'https://jrtv-live.ercdn.net/jordansporthd/jordansporthd.m3u8',
            ]],
            ['fifa-plus-women', 'FIFA+ Women', 'football', 'English', 'CH', 'Switzerland', 'images/channels/fifa-plus-women.webp', [
                'https://cffda8ff'.self::WURL.'U2Ftc3VuZy1nYl9GSUZBUGx1c3dvbWVuX0hMUw/playlist.m3u8',
            ]],
            ['solocalcio', 'Solocalcio', 'football', 'Italian', 'IT', 'Italy', 'images/channels/solocalcio.webp', [
                'https://italiansport-solocalcio-samsung.amagi.tv/playlist.m3u8',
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
            ['nfl-channel', 'NFL Channel', 'american-football', 'English', 'US', 'United States', 'images/channels/nfl-channel.webp', [
                'https://pb-we3ltka9xobj6.akamaized.net/master.m3u8',
            ]],
            ['mlb-channel', 'MLB Channel', 'baseball', 'English', 'US', 'United States', 'images/channels/mlb-channel.webp', [
                'https://pb-2y9ox4r1fy550.akamaized.net/playlist.m3u8',
            ]],
            ['pga-tour', 'PGA TOUR', 'golf', 'English', 'US', 'United States', 'images/channels/pga-tour.webp', [
                'https://pb-783hpus5r91wv.akamaized.net/playlist.m3u8',
                'https://d11k1mnrgfposz.cloudfront.net/playlist.m3u8',
            ]],
            ['acc-digital-network', 'ACC Digital Network', 'basketball', 'English', 'US', 'United States', 'images/channels/acc-digital-network.webp', [
                'https://raycom-accdn-firetv.amagi.tv/playlist.m3u8',
                'https://d53csymoczzde.cloudfront.net/ACC_Digital_Network.m3u8',
            ]],
            ['nhra-tv', 'NHRA TV', 'motorsport', 'English', 'US', 'United States', 'images/channels/nhra-tv.webp', [
                'https://d265y4sk8257lt.cloudfront.net/nh.m3u8',
            ]],
            ['racer-select', 'RACER Select', 'motorsport', 'English', 'US', 'United States', 'images/channels/racer-select.webp', [
                'https://amg00378-amg00378c4-freelivesports-emea-5637.playouts.now.amagi.tv/playlist.m3u8',
                'https://d85qrcmltdfp8.cloudfront.net/MAVTV_Select.m3u8',
            ]],
            ['xfc-tv', 'XFC TV', 'boxing', 'English', 'US', 'United States', 'images/channels/xfc-tv.webp', [
                'https://stream-us-east-1.getpublica.com/playlist.m3u8?network_id=2247',
            ]],
            ['billiard-tv', 'Billiard TV', null, 'English', 'US', 'United States', 'images/channels/billiard-tv.webp', [
                'https://pb-wm04vonaerv0k.akamaized.net/billi.m3u8',
            ]],
            ['stadium', 'Stadium', null, 'English', 'US', 'United States', 'images/channels/stadium.webp', [
                'https://wurl120sports.global.transmit.live/hls/679a907dce42a042c23ace37/v1/stadium_gracenote/samsung_us/latest/main/hls/playlist.m3u8',
            ]],
            ['unbeaten', 'Unbeaten', null, 'English', 'US', 'United States', 'images/channels/unbeaten.webp', [
                'https://d1t5afz6qed3xk.cloudfront.net/Unbeaten.m3u8',
            ]],
            ['ufc', 'UFC', 'boxing', 'English', 'US', 'United States', 'images/channels/ufc.webp', [
                'https://linear-893.frequency.stream/dist/xumo/893/hls/master/playlist.m3u8',
                'https://pb-ljudrmfw5j68n.akamaized.net/playlist.m3u8',
            ]],
            ['mma-tv', 'MMA-TV', 'boxing', 'Russian', 'RU', 'Russia', 'images/channels/mma-tv.webp', [
                'https://streams2.sofast.tv/vglive-sk-462904/playlist.m3u8',
            ]],
            ['top-rank-classics', 'Top Rank Classics', 'boxing', 'English', 'US', 'United States', 'images/channels/top-rank-classics.webp', [
                'https://amg02359-amg02359c1-vizio-us-9209.playouts.now.amagi.tv/playlist.m3u8',
            ]],
            ['hbo-boxing', 'HBO Boxing', 'boxing', 'English', 'US', 'United States', 'images/channels/hbo-boxing.webp', [
                'https://amg00136-amg00136c41-amgplt0022.playout.now3.amagi.tv/ts-us-w2-n2/playlist/amg00136-amg00136c41-amgplt0022/playlist.m3u8',
            ]],
            ['fight-tv', 'Fight TV', 'boxing', 'English', 'US', 'United States', 'images/channels/fight-tv.webp', [
                'https://streams2.sofast.tv/v1/master/611d79b11b77e2f571934fd80ca1413453772ac7/70e45fc8-1f6c-4492-ac26-9868f70f4e02/manifest.m3u8',
            ]],
            ['channel-fight', 'Channel Fight', 'boxing', 'English', 'US', 'United States', 'images/channels/channel-fight.webp', [
                'https://d15wqvt0xm15k4.cloudfront.net/scheduler/scheduleMaster/266.m3u8',
            ]],
            ['grappling-network', 'The Grappling Network', 'wrestling', 'English', 'US', 'United States', 'images/channels/grappling-network.webp', [
                'https://d1vwakhda3vp6p.cloudfront.net/scheduler/scheduleMaster/236.m3u8',
            ]],
            ['tna-wrestling', 'TNA Wrestling', 'wrestling', 'English', 'US', 'United States', 'images/channels/tna-wrestling.webp', [
                'https://dpltey7dr5q2g.cloudfront.net/TNA_Wrestling.m3u8',
            ]],
            ['wwe-superstar-central', 'WWE Superstar Central', 'wrestling', 'English', 'US', 'United States', 'images/channels/wwe-superstar-central.webp', [
                'https://dpv6ceilvhyrw.cloudfront.net/playlist.m3u8',
            ]],
            ['wwe-nxt', 'WWE NXT', 'wrestling', 'English', 'US', 'United States', 'images/channels/wwe-nxt.webp', [
                'https://amg00347-amg00347c2-amgplt0022.playout.now3.amagi.tv/ts-us-e2-n2/playlist/amg00347-amg00347c2-amgplt0022/playlist.m3u8',
            ]],
            ['f1-channel', 'F1 Channel', 'formula-1', 'English', 'GB', 'United Kingdom', 'images/channels/f1-channel.webp', [
                'https://amg12058-c15studio-amg12058c1-lg-us-5787.playouts.now.amagi.tv/playlist.m3u8',
            ]],
            ['motogp-channel', 'MotoGP Channel', 'motorsport', 'English', 'ES', 'Spain', 'images/channels/motogp-channel.webp', [
                'https://d1kqz1q7knpsue.cloudfront.net/MotoGP.m3u8',
            ]],
            ['nascar-channel', 'NASCAR Channel', 'motorsport', 'English', 'US', 'United States', 'images/channels/nascar-channel.webp', [
                'https://dzz957bqk62e8.cloudfront.net/NASCAR.m3u8',
            ]],
            ['speed-sport-1', 'Speed Sport 1', 'motorsport', 'English', 'US', 'United States', 'images/channels/speed-sport-1.webp', [
                'https://linear-599.frequency.stream/dist/stirr/599/hls/master/playlist.m3u8',
            ]],
            ['tennis-plus', 'Tennis+', 'tennis', 'English', 'US', 'United States', 'images/channels/tennis-plus.webp', [
                'https://amg01935-amg01935c1-amgplt0165.playout.now3.amagi.tv/playlist.m3u8',
            ]],
            ['golfpass', 'GolfPass', 'golf', 'English', 'US', 'United States', 'images/channels/golfpass.webp', [
                'https://d2icntm6fhxrry.cloudfront.net/master.m3u8',
            ]],
            ['pbr-ridepass', 'PBR RidePass', null, 'English', 'US', 'United States', 'images/channels/pbr-ridepass.webp', [
                'https://amg17573-pbr-amg17573c1-vizio-us-6909.playouts.now.amagi.tv/playlist.m3u8',
            ]],
            ['esports-edge', 'Esports Edge', 'esports', 'English', 'US', 'United States', 'images/channels/esports-edge.webp', [
                'https://linear-1005.frequency.stream/mt/vizio/1005/hls/master/playlist.m3u8',
            ]],
            ['tyc-sports', 'TyC Sports', 'football', 'Spanish', 'AR', 'Argentina', 'images/channels/tyc-sports.webp', [
                'https://amg26268-amg26268c14-freelivesports-emea-10267.playouts.now.amagi.tv/ts-us-e2-n2/playlist/amg26268-sportsstudio-tycsports-freelivesportsemea/playlist.m3u8',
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
