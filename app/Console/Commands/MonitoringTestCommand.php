<?php

namespace App\Console\Commands;

use App\Services\Monitoring\AlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Monitoring sozlamalarini tekshiradi — Telegram va heartbeat URL'lari.
 *
 * Deployment'dan keyin BIRINCHI ishga tushiriladigan buyruq: agar Telegram
 * noto'g'ri sozlangan bo'lsa, buni ishlab chiqarishda nosozlik yuz berganda
 * emas, HOZIR bilish kerak. Aks holda "monitoring bor" degan yolg'on
 * ishonch paydo bo'ladi.
 */
class MonitoringTestCommand extends Command
{
    protected $signature = 'monitoring:test
                            {--heartbeats : Heartbeat URL\'lariga ham ping yuboradi}';

    protected $description = 'Telegram va heartbeat sozlamalarini tekshiradi (sinov xabari yuboradi)';

    public function handle(AlertService $alerts): int
    {
        $this->info('Monitoring sozlamalari tekshirilmoqda...');
        $this->newLine();

        $problems = 0;

        /* ── Telegram ── */

        $enabled = (bool) config('monitoring.telegram.enabled');
        $token = (string) config('monitoring.telegram.token');
        $chatId = (string) config('monitoring.telegram.chat_id');

        $this->line('<options=bold>Telegram</>');
        $this->line('  yoqilgan : '.($enabled ? '<fg=green>ha</>' : '<fg=yellow>yo\'q</>'));
        $this->line('  token    : '.($token !== '' ? '<fg=green>bor</> ('.strlen($token).' belgi)' : '<fg=red>BO\'SH</>'));
        $this->line('  chat_id  : '.($chatId !== '' ? "<fg=green>{$chatId}</>" : '<fg=red>BO\'SH</>'));

        if (! $enabled) {
            $this->warn('  → Telegram o\'chirilgan. .env ga ALERT_TELEGRAM_ENABLED=true qo\'ying.');
            $problems++;
        } elseif ($token === '' || $chatId === '') {
            $this->error('  → Token yoki chat_id bo\'sh — xabar yuborilmaydi.');
            $problems++;
        } else {
            // Throttle sinov xabarini to'smasligi uchun kalitni tozalaymiz
            Cache::forget(config('monitoring.throttle.cache_prefix', 'alert:sent:').'monitoring.test');

            $sent = $alerts->send(
                key: 'monitoring.test',
                title: 'Sinov xabari',
                body: 'Agar buni ko\'rsangiz — monitoring ishlayapti. '
                    .'Bu xabar `php artisan monitoring:test` tomonidan yuborildi.',
                level: AlertService::LEVEL_INFO,
            );

            if ($sent) {
                $this->info('  ✔ Sinov xabari yuborildi — Telegram\'ni tekshiring.');
            } else {
                $this->error('  ✖ Yuborilmadi. storage/logs/laravel.log ni ko\'ring.');
                $problems++;
            }
        }

        /* ── Heartbeat ── */

        $this->newLine();
        $this->line('<options=bold>Dead-man switch (heartbeat)</>');

        $beats = (array) config('monitoring.heartbeats', []);
        $configured = array_filter($beats, fn ($url) => filled($url));

        $this->line('  sozlangan: <fg=green>'.count($configured).'</> / '.count($beats));

        if ($configured === []) {
            $this->warn('  → Birorta ham heartbeat URL yo\'q. Cron BUTUNLAY o\'lsa hech kim bilmaydi');
            $this->warn('    (onFailure() bu holatni ushlay olmaydi — vazifa umuman ishlamaydi).');
            $this->warn('    healthchecks.io da bepul tekshiruv yarating va HEARTBEAT_* ga yozing.');
            $problems++;
        }

        foreach ($beats as $name => $url) {
            if (blank($url)) {
                $this->line("  <fg=gray>—</> {$name}: sozlanmagan");

                continue;
            }

            if (! $this->option('heartbeats')) {
                $this->line("  <fg=green>✔</> {$name}: sozlangan");

                continue;
            }

            try {
                $ok = Http::timeout(5)->get($url)->successful();
                $this->line(($ok ? '  <fg=green>✔</> ' : '  <fg=red>✖</> ')."{$name}: ping ".($ok ? 'qabul qilindi' : 'rad etildi'));

                if (! $ok) {
                    $problems++;
                }
            } catch (Throwable $e) {
                $this->line("  <fg=red>✖</> {$name}: {$e->getMessage()}");
                $problems++;
            }
        }

        /* ── Log kanali ── */

        $this->newLine();
        $this->line('<options=bold>Log</>');
        $stack = explode(',', (string) config('logging.channels.stack.channels')[0] ?? 'single');
        $this->line('  LOG_STACK: '.implode(', ', (array) config('logging.channels.stack.channels')));
        $this->line('  LOG_LEVEL: '.config('logging.channels.single.level', '?'));

        /* ── Xulosa ── */

        $this->newLine();

        if ($problems === 0) {
            $this->info('✅ Monitoring to\'liq sozlangan.');

            return self::SUCCESS;
        }

        $this->warn("⚠️  {$problems} ta muammo topildi — yuqoriga qarang.");

        return self::FAILURE;
    }
}
