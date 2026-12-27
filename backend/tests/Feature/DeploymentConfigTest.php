<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

/**
 * PHP testlari yetib bormaydigan sozlamalar: noto'g'ri bo'lsa hech qanday
 * exception chiqmaydi, faqat production jimgina boshqacha ishlaydi.
 */
class DeploymentConfigTest extends TestCase
{
    use RefreshDatabase;

    /** Tashqariga ochiq port Cloudflare va login limitini chetlab o'tish yo'li. */
    public function test_portlar_faqat_localhostda_ochiladi(): void
    {
        preg_match_all('/^\s+- "([\d.:]+:\d+)"/m', File::get(base_path('../docker-compose.yml')), $m);

        $this->assertCount(3, $m[1], 'nginx, postgres, redis portlari kutilgan edi.');
        foreach ($m[1] as $port) {
            $this->assertStringStartsWith('127.0.0.1:', $port);
        }
    }

    /** try_files bo'lmasa robots.txt matni 404 status bilan ketadi. */
    public function test_nginx_robots_txt_ni_laravelga_uzatadi(): void
    {
        $this->assertMatchesRegularExpression(
            '~location = /robots\.txt\s*\{[^}]*try_files \$uri /index\.php~',
            File::get(base_path('../docker/nginx/default.conf')),
        );
    }

    /**
     * Segment ishchini 15 soniyagacha band qiladi: umumiy pool'da bir necha
     * tomoshabin butun saytni to'xtatadi.
     */
    public function test_oqim_proksisi_alohida_fpm_poolga_boradi(): void
    {
        $nginx = File::get(base_path('../docker/nginx/default.conf'));
        $this->assertSame(1, preg_match('~location \^\~ /stream-proxy/ \{([^}]*)\}~', $nginx, $location));
        $this->assertStringContainsString('fastcgi_pass app:9001;', $location[1]);
        // try_files ichki redirect qiladi va so'rov umumiy pool'ga qaytib ketadi.
        $this->assertStringNotContainsString('try_files', $location[1]);

        // Marshrut prefiksi o'zgarsa location jimgina mos kelmay qoladi.
        $this->assertStringStartsWith('/stream-proxy/', route('stream.proxy.manifest', ['stream' => 1], false));
        $this->assertStringStartsWith('/stream-proxy/', route('stream.proxy.segment', ['stream' => 1], false));

        $pools = $this->fpmPools();
        $this->assertSame('9001', $pools['stream']['listen']);
        // Rasmiy image bularni faqat [www] ga beradi.
        $this->assertSame('no', $pools['stream']['clear_env']);
        $this->assertSame('/proc/self/fd/2', $pools['stream']['access.log']);
        $this->assertArrayHasKey('request_terminate_timeout', $pools['stream']);

        foreach (['www' => 'FPM_APP_MAX_CHILDREN', 'stream' => 'FPM_STREAM_MAX_CHILDREN'] as $pool => $env) {
            $this->assertMatchesRegularExpression('/^\$\{'.$env.':-\d+\}$/', $pools[$pool]['pm.max_children']);
        }
    }

    /** Compose repozitoriyani bind mount qiladi — sozlama /usr/local da bo'lmasa yo'qoladi. */
    public function test_dockerfile_php_sozlamalarini_image_ichiga_oladi(): void
    {
        $dockerfile = File::get(base_path('../docker/Dockerfile'));

        $this->assertStringContainsString('COPY docker/php/php.ini /usr/local/etc/php/conf.d/', $dockerfile);
        $this->assertStringContainsString('COPY docker/php/fpm-pools.conf /usr/local/etc/php-fpm.d/zz-sporttv.conf', $dockerfile);
    }

    /** Build konteksti repo ildizi: `**` siz `.env` naqshi backend/.env ni ushlamaydi va sirlar image'ga tushadi. */
    public function test_backend_env_image_ga_tushmaydi(): void
    {
        $this->assertStringContainsString('COPY backend/ .', File::get(base_path('../docker/Dockerfile')));

        $ignored = file(base_path('../.dockerignore'), FILE_IGNORE_NEW_LINES);
        $this->assertContains('**/.env', $ignored);
        $this->assertContains('**/.env.*', $ignored);
    }

    public function test_php_yuklash_chegaralari_validatsiya_va_nginx_bilan_mos(): void
    {
        $ini = parse_ini_file(base_path('../docker/php/php.ini'), false, INI_SCANNER_RAW);

        $largest = 0;
        foreach (File::allFiles(app_path('Http/Controllers/Admin')) as $file) {
            preg_match_all("/image\|max:(\d+)/", $file->getContents(), $m);
            $largest = max($largest, ...array_map('intval', $m[1]), ...[0]);
        }

        $this->assertGreaterThanOrEqual(5120, $largest, 'Qoidalar topilmadi — regex eskirgan.');
        $this->assertGreaterThan($largest * 1024, ini_parse_quantity($ini['upload_max_filesize']));
        $this->assertGreaterThan(ini_parse_quantity($ini['upload_max_filesize']), ini_parse_quantity($ini['post_max_size']));

        preg_match('/client_max_body_size (\w+);/', File::get(base_path('../docker/nginx/default.conf')), $nginx);
        $this->assertSame($nginx[1], $ini['post_max_size']);
    }

    /** @return array<string, array<string, string>> */
    private function fpmPools(): array
    {
        return parse_ini_file(base_path('../docker/php/fpm-pools.conf'), true, INI_SCANNER_RAW);
    }

    public function test_retry_after_eng_uzun_jobdan_katta(): void
    {
        $timeouts = [];
        foreach (File::files(app_path('Jobs')) as $file) {
            $class = 'App\\Jobs\\'.$file->getFilenameWithoutExtension();
            $timeouts[$class] = (new ReflectionClass($class))->getDefaultProperties()['timeout'] ?? 60;
        }

        $this->assertNotEmpty($timeouts);
        foreach (['database', 'redis', 'beanstalkd'] as $connection) {
            $this->assertGreaterThan(max($timeouts), config("queue.connections.{$connection}.retry_after"), $connection);
        }
    }

    /** Deploy tarjima job'ini o'rtada o'ldirsa Claude so'roviga to'langan pul kuyadi. */
    public function test_queue_konteyneri_eng_uzun_jobni_kutadi(): void
    {
        $this->assertSame(1, preg_match(
            '/^  queue:.*?^    stop_grace_period: (\d+)s$/ms', File::get(base_path('../docker-compose.yml')), $m,
        ));

        foreach (File::files(app_path('Jobs')) as $file) {
            $timeout = (new ReflectionClass('App\\Jobs\\'.$file->getFilenameWithoutExtension()))
                ->getDefaultProperties()['timeout'] ?? 0;
            $this->assertGreaterThan($timeout, (int) $m[1], $file->getFilename());
        }
    }

    /**
     * Validatsiyadagi jadval nomi xatosi faqat o'sha maydon YUBORILGANDA
     * 500 beradi (`unique:sport_matches`), shuning uchun hammasi statik tekshiriladi.
     */
    public function test_validatsiya_qoidalaridagi_jadval_va_ustunlar_mavjud(): void
    {
        $checked = 0;
        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all("/\b(?:unique|exists):([a-z_]+),([a-z_]+)|Rule::(?:unique|exists)\('([a-z_]+)', '([a-z_]+)'\)/", $file->getContents(), $m, PREG_SET_ORDER);

            foreach ($m as $rule) {
                [$table, $column] = array_values(array_filter(array_slice($rule, 1)));
                $this->assertTrue(Schema::hasColumn($table, $column), "{$file->getFilename()}: {$table}.{$column} yo'q.");
                $checked++;
            }
        }

        $this->assertGreaterThan(30, $checked, 'Qoidalar topilmadi — regex eskirgan.');
    }
}
