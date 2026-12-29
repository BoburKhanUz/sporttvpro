<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CspReportCommand extends Command
{
    protected $signature = 'csp:report';

    protected $description = "CSP kuzatuvi yig'gan tashqi manbalar";

    public function handle(): int
    {
        $rows = DB::table('csp_violations')->orderByDesc('hits')
            ->get(['directive', 'source', 'hits', 'page', 'last_seen_at']);

        if ($rows->isEmpty()) {
            $this->info("Hali hisobot yo'q.");

            return self::SUCCESS;
        }

        $this->table(['Qoida', 'Manba', 'Soni', 'Birinchi sahifa', 'Oxirgi marta'], $rows->map(fn ($row) => (array) $row));
        $this->line("Tanish manbalarni .env dagi CSP_EXTRA_* ga qo'shing. Tartibi: config/security.php");

        return self::SUCCESS;
    }
}
