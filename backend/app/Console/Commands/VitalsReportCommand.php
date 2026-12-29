<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VitalsReportCommand extends Command
{
    protected $signature = 'vitals:report {--days=28 : Oxirgi necha kun}';

    protected $description = 'Haqiqiy tashrifchilardagi tezlik (p75): LCP, INP, CLS';

    /** Google chegaralari: [yaxshi, yomon]. */
    private const LIMITS = ['LCP' => [2500, 4000], 'INP' => [200, 500], 'CLS' => [0.1, 0.25], 'FCP' => [1800, 3000], 'TTFB' => [800, 1800]];

    public function handle(): int
    {
        $since = now()->subDays((int) $this->option('days'));
        $rows = [];

        $groups = DB::table('web_vitals')->where('created_at', '>=', $since)
            ->selectRaw('page, device, metric, COUNT(*) AS n')
            ->groupBy('page', 'device', 'metric')->orderBy('page')->orderBy('device')->orderBy('metric')->get();

        foreach ($groups as $group) {
            $p75 = (float) DB::table('web_vitals')->where('created_at', '>=', $since)
                ->where(['page' => $group->page, 'device' => $group->device, 'metric' => $group->metric])
                ->orderBy('value')->offset((int) ceil($group->n * 0.75) - 1)->limit(1)->value('value');

            [$good, $poor] = self::LIMITS[$group->metric];
            $rows[] = [
                $group->page, $group->device, $group->metric,
                $group->metric === 'CLS' ? number_format($p75, 3) : round($p75).' ms',
                $p75 <= $good ? 'yaxshi' : ($p75 <= $poor ? 'yaxshilash kerak' : 'yomon'),
                $group->n,
            ];
        }

        if ($rows === []) {
            $this->info("Hali o'lchov yo'q.");

            return self::SUCCESS;
        }

        $this->table(['Sahifa', 'Qurilma', "Ko'rsatkich", 'p75', 'Baho', "O'lchovlar"], $rows);

        return self::SUCCESS;
    }
}
