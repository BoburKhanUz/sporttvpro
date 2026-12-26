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
        preg_match_all('/^\s+- "([\d.:]+:\d+)"/m', File::get(base_path('docker-compose.yml')), $m);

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
            File::get(base_path('docker/nginx/default.conf')),
        );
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
