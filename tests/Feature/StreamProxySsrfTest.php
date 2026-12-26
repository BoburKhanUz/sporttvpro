<?php

namespace Tests\Feature;

use App\Http\Controllers\StreamProxyController;
use App\Models\Channel;
use App\Models\Stream;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Test uchun DNS'i soxtalashtirilgan controller.
 *
 * Haqiqiy dns_get_record() ga chiqmaymiz: testlar tarmoqdan mustaqil bo'lishi
 * kerak. Bu bizga "host ICHKI IP ga resolve bo'ladi" (DNS rebinding) holatini
 * ham sinash imkonini beradi — uni real DNS bilan sinab bo'lmaydi.
 */
class FakeDnsStreamProxyController extends StreamProxyController
{
    /** @var array<string, array<int, string>> host => IP ro'yxati */
    public static array $dnsMap = [];

    /** @var array<int, string> Xaritada yo'q hostlar uchun (tashqi, xavfsiz IP) */
    public static array $defaultIps = ['93.184.216.34'];

    /**
     * FAQAT xom DNS qidiruvini almashtiramiz — resolveHostIps() ni EMAS.
     *
     * Shunday qilib yozuvlardan IP ajratish mantig'i ('ip' va 'ipv6' maydonlari)
     * har bir testda HAQIQATAN bajariladi. resolveHostIps() ni butunlay ustidan
     * yozsak, u mantiq hech qachon ishlamaydi va undagi regressiya sezilmay ketadi.
     *
     * Eslatma: DNS_A/DNS_AAAA konstantalarining o'zi faqat real DNS'li testda
     * (test_asl_dns_metodi_...) tekshiriladi — faqe qilingan testlar buni
     * printsipial ravishda ushlay olmaydi.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function queryDnsRecords(string $host): array
    {
        $ips = self::$dnsMap[$host] ?? self::$defaultIps;

        return array_map(
            fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
                ? ['type' => 'AAAA', 'ipv6' => $ip]
                : ['type' => 'A', 'ip' => $ip],
            $ips
        );
    }
}

class StreamProxySsrfTest extends TestCase
{
    use RefreshDatabase;

    /** Oqim (stream) hosti — DNS xaritasida tashqi IP ga ishora qiladi. */
    private const CDN = 'cdn.sporttv-test.example';

    private Stream $stream;

    protected function setUp(): void
    {
        parent::setUp();

        // DNS'ni soxtalashtirilgan versiya bilan almashtiramiz
        FakeDnsStreamProxyController::$dnsMap = [
            self::CDN => ['93.184.216.34'],
        ];
        $this->app->bind(StreamProxyController::class, FakeDnsStreamProxyController::class);

        // Hech qanday so'rov haqiqiy tarmoqqa chiqmasligi kafolatlanadi
        Http::preventStrayRequests();

        $channel = Channel::create([
            'slug' => 'test-kanal',
            'name' => 'Test Kanal',
            'is_active' => true,
        ]);

        $this->stream = Stream::create([
            'channel_id' => $channel->id,
            'label' => 'Asosiy',
            'url' => 'https://'.self::CDN.'/live/stream.m3u8',
            'is_active' => true,
        ]);
    }

    private function manifestUrl(): string
    {
        return route('stream.proxy.manifest', ['stream' => $this->stream->id]);
    }

    private function segmentProxyPrefix(): string
    {
        return route('stream.proxy.segment', ['stream' => $this->stream->id]).'?url=';
    }

    /* ─────────────────────────── (1) Oddiy holat ─────────────────────────── */

    public function test_togri_manifest_proksilanadi_va_segment_urllari_qayta_yoziladi(): void
    {
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response(
                "#EXTM3U\n".
                "#EXT-X-VERSION:3\n".
                "#EXT-X-TARGETDURATION:10\n".
                "#EXTINF:10.0,\n".
                "seg1.ts\n".
                "#EXTINF:10.0,\n".
                'https://'.self::CDN."/live/seg2.ts\n",
                200,
                ['Content-Type' => 'application/vnd.apple.mpegurl']
            ),
        ]);

        $response = $this->get($this->manifestUrl());

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.apple.mpegurl');

        $body = $response->getContent();

        // Nisbiy segment absolyutga aylantirilib, proksi orqali o'tkaziladi
        $this->assertStringContainsString(
            $this->segmentProxyPrefix().urlencode('https://'.self::CDN.'/live/seg1.ts'),
            $body,
            'Nisbiy segment URL proksiga qayta yozilmadi'
        );

        // Absolyut segment ham proksilanadi
        $this->assertStringContainsString(
            $this->segmentProxyPrefix().urlencode('https://'.self::CDN.'/live/seg2.ts'),
            $body,
            'Absolyut segment URL proksiga qayta yozilmadi'
        );

        // Xom (proksilanmagan) segment URL'i chiqib ketmasligi kerak
        $this->assertStringNotContainsString("\nseg1.ts", $body);

        // Tag'lar saqlanadi
        $this->assertStringContainsString('#EXTM3U', $body);
        $this->assertStringContainsString('#EXT-X-TARGETDURATION:10', $body);
    }

    /* ───────── (2) KRITIK: redirect orqali ichki manzilga o'tish ───────── */

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function ichkiManzillar(): array
    {
        return [
            'cloud metadata' => ['http://169.254.169.254/latest/meta-data/iam/security-credentials/', '169.254.169.254'],
            'loopback' => ['http://127.0.0.1/admin/secret', '127.0.0.1'],
            'private 10/8' => ['http://10.0.0.1/internal', '10.0.0.1'],
            'private 192.168/16' => ['http://192.168.1.1/router', '192.168.1.1'],
            'ipv6 loopback' => ['http://[::1]/admin', '[::1]'],
            'all interfaces' => ['http://0.0.0.0/x', '0.0.0.0'],
        ];
    }

    #[DataProvider('ichkiManzillar')]
    public function test_redirect_orqali_ichki_manzilga_otish_bloklanadi(string $internalUrl, string $needle): void
    {
        Log::spy();

        $secret = 'SSRF-SIZIB-CHIQQAN-MAXFIY-TOKEN';

        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('', 302, ['Location' => $internalUrl]),
            // Bu javob HECH QACHON olinmasligi kerak
            '*' => Http::response($secret, 200, ['Content-Type' => 'application/x-mpegurl']),
        ]);

        $response = $this->get($this->manifestUrl());

        // Rad etilgan — proksi hech narsa qaytarmaydi
        $response->assertForbidden();
        $this->assertStringNotContainsString($secret, (string) $response->getContent());
        $this->assertStringNotContainsString($needle, (string) $response->getContent());

        // Birinchi so'rov HAQIQATAN yuborilgan (ya'ni test shunchaki 404 emas)
        Http::assertSent(fn ($request) => $request->url() === 'https://'.self::CDN.'/live/stream.m3u8');

        // Eng muhimi: ichki manzilga so'rov UMUMAN yuborilmagan
        Http::assertNotSent(fn ($request) => str_contains($request->url(), trim($needle, '[]')));
        $this->assertSame(1, Http::recorded()->count(), 'Redirect ergashtirilib yuborilgan');

        // Nima uchun rad etilgani — aynan SSRF qo'riqchisi ishlagan
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => str_contains((string) $message, 'ichki/ruxsatsiz URL rad etildi')
                && ($context['url'] ?? '') === $internalUrl)
            ->atLeast()->once();
    }

    /* ──────── (3) Redirect zanjiri: oxirgi qadam ham tekshiriladi ──────── */

    public function test_redirect_zanjirining_oxirgi_qadami_ham_tekshiriladi(): void
    {
        Log::spy();

        $secret = 'ZANJIR-OXIRIDAGI-MAXFIY-TOKEN';

        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('', 302, [
                'Location' => 'https://'.self::CDN.'/hop2.m3u8',
            ]),
            'https://'.self::CDN.'/hop2.m3u8' => Http::response('', 302, [
                'Location' => 'http://169.254.169.254/latest/meta-data/',
            ]),
            '*' => Http::response($secret, 200, ['Content-Type' => 'application/x-mpegurl']),
        ]);

        $response = $this->get($this->manifestUrl());

        $response->assertForbidden();
        $this->assertStringNotContainsString($secret, (string) $response->getContent());

        // Zanjir haqiqatan ikkinchi qadamgacha kuzatilgan (faqat birinchi Location emas)
        Http::assertSent(fn ($request) => $request->url() === 'https://'.self::CDN.'/hop2.m3u8');

        // Uchinchi qadam — ichki manzil — bloklangan
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '169.254.169.254'));
        $this->assertSame(2, Http::recorded()->count(), 'Faqat 2 ta tashqi so\'rov bo\'lishi kerak');

        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => str_contains((string) $message, 'ichki/ruxsatsiz URL rad etildi')
                && ($context['hop'] ?? null) === 2)
            ->atLeast()->once();
    }

    public function test_redirect_limiti_oshsa_bloklanadi(): void
    {
        Log::spy();

        // Har bir qadam keyingisiga yo'naltiradi — hech qachon tugamaydi
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('', 302, ['Location' => 'https://'.self::CDN.'/r1']),
            'https://'.self::CDN.'/r1' => Http::response('', 302, ['Location' => 'https://'.self::CDN.'/r2']),
            'https://'.self::CDN.'/r2' => Http::response('', 302, ['Location' => 'https://'.self::CDN.'/r3']),
            'https://'.self::CDN.'/r3' => Http::response('', 302, ['Location' => 'https://'.self::CDN.'/r4']),
            '*' => Http::response('KECH-QOLGAN-JAVOB', 200, ['Content-Type' => 'application/x-mpegurl']),
        ]);

        $response = $this->get($this->manifestUrl());

        $response->assertForbidden();
        Http::assertNotSent(fn ($request) => $request->url() === 'https://'.self::CDN.'/r4');

        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => str_contains((string) $message, 'redirect limiti oshib ketdi'))
            ->atLeast()->once();
    }

    public function test_http_bolmagan_sxemaga_redirect_rad_etiladi(): void
    {
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('', 302, [
                'Location' => 'file:///etc/passwd',
            ]),
        ]);

        $response = $this->get($this->manifestUrl());

        $response->assertForbidden();
        $this->assertStringNotContainsString('root:', (string) $response->getContent());
    }

    /* ─────────────── (4) Nisbiy Location absolyutga aylanadi ─────────────── */

    public function test_nisbiy_location_absolyutga_aylantiriladi(): void
    {
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('', 302, [
                'Location' => '/boshqa/yol.m3u8',
            ]),
            'https://'.self::CDN.'/boshqa/yol.m3u8' => Http::response(
                "#EXTM3U\n#EXTINF:10.0,\nseg1.ts\n",
                200,
                ['Content-Type' => 'application/x-mpegurl']
            ),
        ]);

        $response = $this->get($this->manifestUrl());

        $response->assertOk();

        // Nisbiy Location to'g'ri absolyutlashtirilgan
        Http::assertSent(fn ($request) => $request->url() === 'https://'.self::CDN.'/boshqa/yol.m3u8');

        // Va segmentlar OXIRGI URL asosida hal qilinadi (/live emas, /boshqa)
        $this->assertStringContainsString(
            $this->segmentProxyPrefix().urlencode('https://'.self::CDN.'/boshqa/seg1.ts'),
            (string) $response->getContent(),
            'Segment bazaviy URL oxirgi redirect manzilidan olinmagan'
        );
    }

    public function test_katalogga_nisbiy_location_ham_ishlaydi(): void
    {
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('', 302, [
                'Location' => 'index-2.m3u8',
            ]),
            'https://'.self::CDN.'/live/index-2.m3u8' => Http::response(
                "#EXTM3U\n#EXTINF:10.0,\nseg1.ts\n",
                200,
                ['Content-Type' => 'application/x-mpegurl']
            ),
        ]);

        $this->get($this->manifestUrl())->assertOk();

        Http::assertSent(fn ($request) => $request->url() === 'https://'.self::CDN.'/live/index-2.m3u8');
    }

    /* ───────────────── (5) Content-Type oq ro'yxati ───────────────── */

    public function test_text_html_content_type_502_qaytaradi(): void
    {
        $payload = '<script>alert(document.domain)</script>';

        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response(
                $payload,
                200,
                ['Content-Type' => 'text/html; charset=utf-8']
            ),
        ]);

        $response = $this->get($this->manifestUrl());

        $response->assertStatus(502);
        // Hujumchining HTML'i BIZNING originimizdan tarqatilmaydi
        $this->assertStringNotContainsString($payload, (string) $response->getContent());
    }

    public function test_segment_uchun_ham_content_type_tekshiriladi(): void
    {
        $segmentUrl = 'https://'.self::CDN.'/live/seg1.ts';

        Http::fake([
            $segmentUrl => Http::response('<html>yomon</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $response = $this->get(
            route('stream.proxy.segment', ['stream' => $this->stream->id]).'?url='.urlencode($segmentUrl)
        );

        $response->assertStatus(502);
        $this->assertStringNotContainsString('<html>', (string) $response->getContent());
    }

    /* ─────────── (6) Literal ichki IP to'g'ridan-to'g'ri so'ralsa ─────────── */

    /**
     * @return array<string, array<int, string>>
     */
    public static function literalIchkiHostlar(): array
    {
        return [
            'metadata' => ['http://169.254.169.254/latest/meta-data/'],
            'loopback' => ['http://127.0.0.1:8000/admin'],
            'private 10/8' => ['http://10.0.0.1/x.m3u8'],
            'private 192.168/16' => ['http://192.168.1.1/x.m3u8'],
            'private 172.16/12' => ['http://172.16.0.5/x.m3u8'],
            'ipv6 loopback' => ['http://[::1]/x.m3u8'],
            'all interfaces' => ['http://0.0.0.0/x.m3u8'],
            'localhost nomi' => ['http://localhost/x.m3u8'],
            'internal suffiks' => ['http://db.internal/x.m3u8'],
            'gcp metadata nomi' => ['http://metadata.google.internal/computeMetadata/v1/'],
        ];
    }

    #[DataProvider('literalIchkiHostlar')]
    public function test_literal_ichki_manzil_manifest_uchun_rad_etiladi(string $url): void
    {
        Http::fake(['*' => Http::response('MAXFIY', 200, ['Content-Type' => 'application/x-mpegurl'])]);

        $this->stream->forceFill(['url' => $url])->save();

        $response = $this->get($this->manifestUrl());

        $response->assertForbidden();
        Http::assertNothingSent();
    }

    #[DataProvider('literalIchkiHostlar')]
    public function test_literal_ichki_manzil_segment_uchun_rad_etiladi(string $url): void
    {
        Http::fake(['*' => Http::response('MAXFIY', 200, ['Content-Type' => 'video/mp2t'])]);

        $response = $this->get(
            route('stream.proxy.segment', ['stream' => $this->stream->id]).'?url='.urlencode($url)
        );

        $this->assertContains(
            $response->getStatusCode(),
            [400, 403],
            'Ichki segment URL rad etilmadi'
        );
        $this->assertStringNotContainsString('MAXFIY', (string) $response->getContent());
        Http::assertNothingSent();
    }

    /* ───────── Qo'shimcha: DNS rebinding — host ichki IP ga resolve ───────── */

    public function test_tashqi_host_ichki_ipga_resolve_bolsa_rad_etiladi(): void
    {
        Log::spy();

        FakeDnsStreamProxyController::$dnsMap['rebind.example'] = ['169.254.169.254'];

        Http::fake(['*' => Http::response('MAXFIY', 200, ['Content-Type' => 'application/x-mpegurl'])]);

        $this->stream->forceFill(['url' => 'https://rebind.example/live/stream.m3u8'])->save();

        $this->get($this->manifestUrl())->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_aaaa_yozuvi_ichki_bolsa_ham_rad_etiladi(): void
    {
        // A yozuvi tashqi, lekin AAAA ichki — gethostbyname() buni ko'rmas edi
        FakeDnsStreamProxyController::$dnsMap['dual.example'] = ['93.184.216.34', 'fd00::1'];

        Http::fake(['*' => Http::response('MAXFIY', 200, ['Content-Type' => 'application/x-mpegurl'])]);

        $this->stream->forceFill(['url' => 'https://dual.example/live/stream.m3u8'])->save();

        $this->get($this->manifestUrl())->assertForbidden();
        Http::assertNothingSent();
    }

    /**
     * Yuqoridagi testlar DNS'i soxtalashtirilgan subclass bilan ishlaydi, shuning
     * uchun ULAR ishlab chiqarishdagi dns_get_record chaqiruvini tekshirmaydi.
     * Bu test ASL controller metodini chaqirib, AAAA yozuvlari ham olinayotganini
     * tasdiqlaydi (aks holda IPv6 orqali SSRF chetlab o'tiladi).
     * Bu yagona test real DNS'ga muhtoj — DNS bo'lmasa o'tkazib yuboriladi.
     */
    public function test_asl_dns_metodi_a_va_aaaa_yozuvlarini_ham_oladi(): void
    {
        $probe = @dns_get_record('one.one.one.one', DNS_AAAA);
        if (empty($probe)) {
            $this->markTestSkipped('DNS mavjud emas — AAAA tekshiruvi o\'tkazib yuborildi');
        }

        $controller = new StreamProxyController;
        $ips = (new \ReflectionMethod($controller, 'resolveHostIps'))->invoke($controller, 'one.one.one.one');

        $this->assertNotEmpty($ips, 'resolveHostIps() hech narsa qaytarmadi');

        $ipv6 = array_filter(
            $ips,
            fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
        );

        $this->assertNotEmpty(
            $ipv6,
            'AAAA (IPv6) yozuvlari olinmayapti — AAAA orqali SSRF chetlab o\'tilishi mumkin'
        );
    }

    public function test_dns_yozuvi_topilmasa_rad_etiladi(): void
    {
        FakeDnsStreamProxyController::$dnsMap['nxdomain.example'] = [];

        Http::fake(['*' => Http::response('MAXFIY', 200, ['Content-Type' => 'application/x-mpegurl'])]);

        $this->stream->forceFill(['url' => 'https://nxdomain.example/live/stream.m3u8'])->save();

        $this->get($this->manifestUrl())->assertForbidden();
        Http::assertNothingSent();
    }

    /* ───────── Qo'shimcha: segment domen mosligi va hajm chegarasi ───────── */

    public function test_boshqa_domendagi_segment_rad_etiladi(): void
    {
        Http::fake(['*' => Http::response('MAXFIY', 200, ['Content-Type' => 'video/mp2t'])]);

        $response = $this->get(
            route('stream.proxy.segment', ['stream' => $this->stream->id])
            .'?url='.urlencode('https://hujumchi.example/seg1.ts')
        );

        $response->assertForbidden();
        $this->assertStringContainsString('Domain mismatch', (string) $response->getContent());
        Http::assertNothingSent();
    }

    public function test_juda_katta_javob_rad_etiladi(): void
    {
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('#EXTM3U', 200, [
                'Content-Type' => 'application/x-mpegurl',
                'Content-Length' => (string) (64 * 1024 * 1024),
            ]),
        ]);

        $response = $this->get($this->manifestUrl());

        $response->assertStatus(502);
        $this->assertStringContainsString('too large', (string) $response->getContent());
    }

    /* ───────── Manzillarni yechish: port, ildiz yo'li, redirect hosti ───────── */

    /** @return array{0: list<string>, 1: string} proksi URL'lari va manifest matni */
    private function proxiedUrls(string $streamUrl, string $manifest): array
    {
        Http::fake([$streamUrl => Http::response($manifest, 200, ['Content-Type' => 'application/x-mpegurl'])]);
        $this->stream->forceFill(['url' => $streamUrl])->save();

        $body = (string) $this->get($this->manifestUrl())->assertOk()->getContent();
        preg_match_all('~https?://[^\s"]*/segment\?[^\s"]+~', $body, $m);

        $urls = array_map(function (string $url): string {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            return $query['url'];
        }, $m[0]);

        return [$urls, $body];
    }

    public function test_port_va_ildiz_yoli_saqlanadi(): void
    {
        [$urls, $body] = $this->proxiedUrls('http://'.self::CDN.':8080/live/a/index.m3u8', implode("\n", [
            '#EXTM3U',
            '#EXT-X-KEY:METHOD=AES-128,URI="/keys/k.key"',
            '#EXT-X-SESSION-KEY:METHOD=SAMPLE-AES,URI="data:text/plain;base64,AAAA"',
            'seg1.ts?t=1&x=2',
            '/root/seg2.ts',
            '//'.self::CDN.':8080/seg3.ts',
        ]));

        $base = 'http://'.self::CDN.':8080';
        $this->assertSame([
            $base.'/keys/k.key',
            $base.'/live/a/seg1.ts?t=1&x=2',
            $base.'/root/seg2.ts',
            $base.'/seg3.ts',
        ], $urls);

        // data: kaliti tarmoq manzili emas — o'zgarishsiz qoladi
        $this->assertStringContainsString('URI="data:text/plain;base64,AAAA"', $body);
    }

    /** Redirect'dan keyingi hostdagi segment VA ichki pleylist ham ishlaydi. */
    public function test_redirect_hostidagi_segmentlar_ochiladi(): void
    {
        $edge = 'https://edge.sporttv-test.example';
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('', 302, ['Location' => $edge.'/x/master.m3u8']),
            $edge.'/x/master.m3u8' => Http::response("#EXTM3U\nsub/low.m3u8", 200, ['Content-Type' => 'application/x-mpegurl']),
            $edge.'/x/sub/low.m3u8' => Http::response("#EXTM3U\nseg1.ts", 200, ['Content-Type' => 'application/x-mpegurl']),
            $edge.'/x/sub/seg1.ts' => Http::response('SEGMENT', 200, ['Content-Type' => 'video/mp2t']),
        ]);

        $lastLine = fn (string $body): string => last(explode("\n", $body));

        $sub = $lastLine((string) $this->get($this->manifestUrl())->assertOk()->getContent());
        $segment = $lastLine((string) $this->get($sub)->assertOk()->getContent());

        $this->assertSame('SEGMENT', $this->get($segment)->assertOk()->getContent());

        // Imzo aynan shu URL va shu oqim uchun — boshqasiga ko'chirib bo'lmaydi
        $this->get(str_replace('seg1.ts', 'boshqa.ts', $segment))->assertForbidden();
        $this->get(preg_replace('/&sig=.*/', '', $segment))->assertForbidden();
        $this->get($segment.'0')->assertForbidden();

        $other = Stream::create([
            'channel_id' => $this->stream->channel_id, 'label' => 'B',
            'url' => 'https://boshqa.example/a.m3u8', 'is_active' => true,
        ]);
        $this->get(str_replace("/{$this->stream->id}/segment", "/{$other->id}/segment", $segment))->assertForbidden();
    }

    /** Imzo domen siyosatini kengaytirib yubormasin: manifestdagi begona host yopiq. */
    public function test_manifestdagi_begona_host_imzolanmaydi(): void
    {
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response(
                "#EXTM3U\nhttps://begona.example/seg.ts", 200, ['Content-Type' => 'application/x-mpegurl']
            ),
            '*' => Http::response('MAXFIY', 200, ['Content-Type' => 'video/mp2t']),
        ]);

        $line = last(explode("\n", (string) $this->get($this->manifestUrl())->getContent()));

        $this->assertStringContainsString('begona.example', $line);
        $this->get($line)->assertForbidden();
    }

    /** Imzoli bo'lsa ham SSRF tekshiruvi ishlaydi (DNS keyin ichki IP ga o'tsa). */
    public function test_imzoli_segment_ham_ichki_ip_ga_otmaydi(): void
    {
        $edge = 'https://edge.sporttv-test.example';
        Http::fake([
            'https://'.self::CDN.'/live/stream.m3u8' => Http::response('', 302, ['Location' => $edge.'/m.m3u8']),
            $edge.'/m.m3u8' => Http::response("#EXTM3U\nseg1.ts", 200, ['Content-Type' => 'application/x-mpegurl']),
            '*' => Http::response('MAXFIY', 200, ['Content-Type' => 'video/mp2t']),
        ]);
        $segment = last(explode("\n", (string) $this->get($this->manifestUrl())->getContent()));

        FakeDnsStreamProxyController::$dnsMap['edge.sporttv-test.example'] = ['10.0.0.5'];

        $this->get($segment)->assertForbidden();
    }
}
