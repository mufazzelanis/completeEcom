<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\ReportCenterController;
use App\Reports\ReportRegistry;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * Runs every Report Center report (KPIs with comparison, chart, first table page, totals,
 * export path) over a few date ranges and prints any that fail — a smoke test for the SQL.
 */
class ReportsCheck extends Command
{
    protected $signature = 'reports:check {category? : Only this category} {--range=* : Range presets to try}';

    protected $description = 'Run every report and list the ones that fail';

    public function handle(): int
    {
        $ranges = $this->option('range') ?: ['30d', 'all'];
        $engine = app(ReportCenterController::class);
        $run = (new \ReflectionClass($engine))->getMethod('run');
        $fails = 0;
        $count = 0;
        foreach (ReportRegistry::all() as $cat => $c) {
            if ($this->argument('category') && $this->argument('category') !== $cat) {
                continue;
            }
            foreach ($c['reports'] as $def) {
                foreach ($ranges as $range) {
                    foreach ([true, false] as $paged) {
                        $count++;
                        $request = Request::create("/admin/reports/{$cat}/{$def->slug}", 'GET', ['range' => $range, 'compare' => 1]);
                        app()->instance('request', $request);
                        try {
                            $ctx = new \App\Reports\ReportContext($request, $def);
                            $data = $run->invoke($engine, $def, $ctx, $paged);
                            foreach ($data['columns'] as $k => $col) {
                                foreach (['label', 'format'] as $need) {
                                    if (! isset($col[$need])) {
                                        throw new \RuntimeException("column {$k} has no {$need}");
                                    }
                                }
                            }
                            $first = collect($paged ? $data['rows']->items() : $data['rows'])->first();
                            if ($first) {
                                foreach (array_keys($data['columns']) as $k) {
                                    if (! array_key_exists($k, (array) $first)) {
                                        throw new \RuntimeException("row has no '{$k}' column");
                                    }
                                }
                            }
                        } catch (\Throwable $e) {
                            $fails++;
                            $this->error("✗ {$cat}/{$def->slug} [{$range}" . ($paged ? '' : ', export') . ']: ' . mb_strimwidth($e->getMessage(), 0, 400, '…'));
                        }
                    }
                }
            }
        }
        $this->line('');
        $fails ? $this->error("{$fails} failure(s) in {$count} runs.") : $this->info("All {$count} runs OK (" . ReportRegistry::count() . ' reports).');

        return $fails ? self::FAILURE : self::SUCCESS;
    }
}
