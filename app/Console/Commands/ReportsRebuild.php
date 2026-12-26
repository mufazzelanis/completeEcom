<?php

namespace App\Console\Commands;

use App\Reports\Support\Summary;
use Illuminate\Console\Command;

/** Rebuilds the Report Center's daily summary tables (report_sales_daily, report_product_sales_daily). */
class ReportsRebuild extends Command
{
    protected $signature = 'reports:rebuild {--days= : Only the last N days} {--all : Every day that has orders} {--dirty : Only days marked changed}';

    protected $description = 'Rebuild the Report Center daily summary tables';

    public function handle(): int
    {
        if ($this->option('dirty')) {
            Summary::flush();
            $this->info('Dirty days rebuilt.');

            return self::SUCCESS;
        }
        $span = Summary::orderSpan();
        if (! $span) {
            $this->info('No orders yet.');

            return self::SUCCESS;
        }
        $to = site_now()->toDateString();
        $from = $this->option('days') ? site_now()->subDays(max(1, (int) $this->option('days')) - 1)->toDateString() : $span[0];
        $n = Summary::rebuildRange(max($from, $span[0]), max($to, $span[1]));
        $this->info("Rebuilt {$n} day(s).");

        return self::SUCCESS;
    }
}
