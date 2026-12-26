<?php

namespace App\Reports;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Everything a report needs to know about the current request: the date range (in UTC for
 * querying, read from the shop's calendar), the comparison period, the grouping and the
 * report's own filter values.
 */
class ReportContext
{
    public const PRESETS = [
        'today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days',
        'this_month' => 'This month', 'last_month' => 'Last month', '90d' => 'Last 90 days',
        'this_year' => 'This year', 'last_year' => 'Last year', '12m' => 'Last 12 months', 'all' => 'All time',
    ];

    public const GROUPS = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'];

    public Carbon $from;
    public Carbon $to;
    public ?Carbon $prevFrom = null;
    public ?Carbon $prevTo = null;
    public string $preset;
    public string $group;
    public bool $compare;
    public bool $isPrevious = false;

    public function __construct(public Request $request, public ReportDefinition $def)
    {
        $this->preset = $request->filled('from') || $request->filled('to') ? 'custom' : (string) $request->input('range', $def->defaultRange);
        [$this->from, $this->to] = $this->resolveRange();
        $this->compare = $request->boolean('compare');
        $span = $this->from->diffInSeconds($this->to) + 1;
        $this->prevTo = $this->from->copy()->subSecond();
        $this->prevFrom = $this->prevTo->copy()->subSeconds($span - 1);

        $group = (string) $request->input('group', $def->defaultGroup ?? '');
        if (! isset(self::GROUPS[$group])) {
            $days = $this->from->diffInDays($this->to);
            $group = $days <= 62 ? 'day' : ($days <= 731 ? 'month' : 'year');
        }
        $this->group = $group;
    }

    /** @return array{0: Carbon, 1: Carbon} UTC bounds */
    private function resolveRange(): array
    {
        $now = site_now();
        if ($this->preset === 'custom') {
            $from = from_site_time($this->request->input('from')) ?? $now->copy()->subDays(29)->startOfDay()->utc();
            $to = from_site_time($this->request->input('to'), true) ?? $now->copy()->endOfDay()->utc();
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }

            return [$from, $to];
        }
        [$f, $t] = match ($this->preset) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            '90d' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'last_year' => [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear()],
            '12m' => [$now->copy()->subMonths(12)->addDay()->startOfDay(), $now->copy()->endOfDay()],
            'all' => [Carbon::create(2000, 1, 1, 0, 0, 0, $now->getTimezone()), $now->copy()->endOfDay()],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        };
        if (! isset(self::PRESETS[$this->preset])) {
            $this->preset = '30d';
        }

        return [$f->utc(), $t->utc()];
    }

    /** A report filter value ('' and null mean "not set"). */
    public function f(string $key, mixed $default = null): mixed
    {
        $v = $this->request->input($key);

        return $v === null || $v === '' ? $default : $v;
    }

    public function has(string $key): bool
    {
        return $this->f($key) !== null;
    }

    /** The same context over the comparison period. */
    public function previous(): static
    {
        $c = clone $this;
        $c->from = $this->prevFrom->copy();
        $c->to = $this->prevTo->copy();
        $c->isPrevious = true;

        return $c;
    }

    public function range(): array
    {
        return [$this->from, $this->to];
    }

    public function label(): string
    {
        $f = site_time($this->from)->format('d M Y');
        $t = site_time($this->to)->format('d M Y');

        return $this->preset === 'all' ? 'All time' : ($f === $t ? $f : "{$f} – {$t}");
    }

    public function prevLabel(): string
    {
        return site_time($this->prevFrom)->format('d M Y') . ' – ' . site_time($this->prevTo)->format('d M Y');
    }
}
