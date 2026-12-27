<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Deployda o'ldirilgan vazifaning qulfi yechilmay qoladi. Sukut muddat 24 soat
 * bo'lgani uchun jonli hisob bir sutka hech qanday xatosiz jim turardi.
 */
class ScheduleLockTest extends TestCase
{
    public function test_hech_bir_vazifa_sukutdagi_bir_sutkalik_qulf_bilan_qolmaydi(): void
    {
        $events = $this->events();
        $this->assertGreaterThanOrEqual(16, $events->count(), 'Vazifalar yuklanmadi.');

        foreach ($events as $event) {
            $this->assertTrue($event->withoutOverlapping, $event->command);
            $this->assertLessThanOrEqual(180, $event->expiresAt, "{$event->command}: withoutOverlapping() ga muddat bering.");
        }
    }

    /** Muddat haqiqiy ishdan qisqa bo'lsa ikkinchi nusxa birinchisi ustiga ishga tushadi. */
    public function test_qulf_muddati_eng_yomon_davomiylikdan_uzun(): void
    {
        $espn = config('sports_data.providers.espn');
        $backoff = array_sum(array_map(fn (int $n) => $n ** 2, range(1, $espn['retries'])));
        $worstRequest = ($espn['retries'] + 1) * $espn['timeout'] + $backoff;

        $leagues = count(config('sports_data.espn_codes'));
        $worst = [
            'matches:fetch' => $leagues * $worstRequest,
            'matches:fetch --scores' => $leagues * $worstRequest,
            'standings:sync' => $leagues * $worstRequest,
            'standings:sync --priority' => $leagues * $worstRequest,
            'matches:sync-details' => config('sports_data.details.max_per_run') * $worstRequest,
            'matches:sync-details --live' => config('sports_data.details.max_per_run') * $worstRequest,
        ];

        foreach ($worst as $command => $seconds) {
            $this->assertGreaterThan($seconds, $this->event($command)->expiresAt * 60, $command);
        }
    }

    public function test_oldirilgan_vazifa_qulfi_muddat_otgach_boshaydi(): void
    {
        $event = $this->event('matches:fetch --scores');

        // Vazifa boshlandi va o'ldirildi: qulfni yechadigan schedule:finish yo'q.
        $this->assertTrue($event->mutex->create($event));

        $this->travel(5)->minutes();
        $this->assertFalse($event->filtersPass($this->app), 'Qulf ishlamayapti.');

        $this->travel(1)->hours();
        $this->assertTrue($event->filtersPass($this->app), 'Jonli hisob hali ham jim.');
    }

    /** Scheduler konteyneri ko'tarilganda aynan shu buyruq ishlaydi. */
    public function test_schedule_clear_cache_qolgan_qulflarni_darhol_yechadi(): void
    {
        $events = [$this->event('matches:fetch --scores'), $this->event('stream:health-check')];
        foreach ($events as $event) {
            $this->assertTrue($event->mutex->create($event));
        }

        Artisan::call('schedule:clear-cache');

        foreach ($events as $event) {
            $this->assertTrue($event->filtersPass($this->app), $event->command);
        }
    }

    public function test_scheduler_konteyneri_avval_qulflarni_tozalaydi(): void
    {
        $scheduler = Yaml::parse(File::get(base_path('../docker-compose.yml')))['services']['scheduler'];

        $this->assertMatchesRegularExpression(
            '/schedule:clear-cache && exec php artisan schedule:work/',
            implode(' ', (array) $scheduler['command']),
        );
        // init bo'lmasa PID 1 dagi PHP SIGTERM ni e'tiborsiz qoldiradi.
        $this->assertTrue($scheduler['init'] ?? false);
        $this->assertSame('SIGTERM', $scheduler['stop_signal'] ?? null);
    }

    /** @return Collection<int, Event> */
    private function events(): Collection
    {
        $this->app->make(Kernel::class)->bootstrap();

        return collect($this->app->make(Schedule::class)->events());
    }

    private function event(string $command): Event
    {
        $event = $this->events()->first(fn (Event $e) => str_ends_with((string) $e->command, " {$command}"));
        $this->assertNotNull($event, "{$command} rejalashtirilmagan.");

        return $event;
    }
}
