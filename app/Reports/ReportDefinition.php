<?php

namespace App\Reports;

use Closure;

/**
 * One report: what it is, which filters it offers and how it computes its KPI cards, chart and
 * table. Built fluently in the category files (app/Reports/Categories/*).
 *
 *  kpis(ctx)  → [key => ['label' => .., 'value' => .., 'format' => money|int|pct|num|days|text, 'good' => 'up'|'down']]
 *  chart(ctx) → ['type' => line|bar|doughnut, 'labels' => [..], 'datasets' => [['label' => .., 'data' => [..]]], 'format' => ..]
 *  table(ctx) → ['columns' => [key => [label, format, sum?]], 'rows' => Builder|Collection, 'sort' => [key, dir]]
 */
class ReportDefinition
{
    public string $category = '';
    public string $purpose = '';
    public string $frequency = '';
    public array $filters = [];
    public bool $dated = true;
    public string $defaultRange = '30d';
    public ?string $defaultGroup = null;
    public bool $grouped = false;
    public ?string $note = null;
    public ?Closure $kpis = null;
    public ?Closure $chart = null;
    public ?Closure $table = null;

    public function __construct(public string $slug, public string $title) {}

    public static function make(string $slug, string $title): static
    {
        return new static($slug, $title);
    }

    public function purpose(string $p): static { $this->purpose = $p; return $this; }
    public function frequency(string $f): static { $this->frequency = $f; return $this; }
    public function filters(array $f): static { $this->filters = $f; return $this; }
    public function undated(): static { $this->dated = false; return $this; }
    public function range(string $preset): static { $this->defaultRange = $preset; return $this; }
    /** Offer the Daily/Weekly/Monthly/Yearly switch (time-series reports). */
    public function grouped(?string $default = null): static { $this->grouped = true; $this->defaultGroup = $default; return $this; }
    public function note(string $n): static { $this->note = $n; return $this; }
    public function kpis(Closure $c): static { $this->kpis = $c; return $this; }
    public function chart(Closure $c): static { $this->chart = $c; return $this; }
    public function table(Closure $c): static { $this->table = $c; return $this; }

    /** A table column: format = text|int|num|money|pct|days|date|datetime|status|order|product|customer|stars; sum = show a total. */
    public static function col(string $label, string $format = 'text', bool $sum = false): array
    {
        return ['label' => $label, 'format' => $format, 'sum' => $sum];
    }

    /** A KPI card: good = which direction is good when comparing (up|down). */
    public static function kpi(string $label, mixed $value, string $format = 'int', string $good = 'up', ?string $hint = null): array
    {
        return ['label' => $label, 'value' => $value, 'format' => $format, 'good' => $good, 'hint' => $hint];
    }
}
