<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebVital;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Admin → Reports → Page Speed: how fast the site answers real visitors' taps (INP, what Search
 * Console's Core Web Vitals report grades), measured in their own browsers by partials/tracking/vitals.
 * Google's line: good ≤ 200 ms, needs improvement ≤ 500 ms, poor above. It judges the 75th percentile.
 */
class PageSpeedController extends Controller
{
    public function index(Request $request)
    {
        $days = in_array((int) $request->days, [1, 7, 28], true) ? (int) $request->days : 7;
        $mobile = $request->device !== 'desktop';
        $rows = WebVital::where('created_at', '>=', now()->subDays($days))->where('mobile', $mobile)
            ->latest('id')->limit(20000)->get(['path', 'page_type', 'inp', 'event', 'target', 'input_delay', 'processing', 'presentation', 'script']);

        $summary = fn (Collection $g) => (object) [
            'views' => $g->count(),
            'p75' => self::p75($g->pluck('inp')),
            'slow' => $g->where('inp', '>', 200)->count(),
            'delay' => self::p75($g->pluck('input_delay')),
            'processing' => self::p75($g->pluck('processing')),
            'presentation' => self::p75($g->pluck('presentation')),
        ];
        $slow = $rows->where('inp', '>', 200);

        return view('admin.page-speed.index', [
            'days' => $days, 'mobile' => $mobile,
            'overall' => $summary($rows),
            'byType' => $rows->groupBy('page_type')->map($summary)->sortByDesc('p75'),
            // what was tapped when it was slow, and which script was busy
            'targets' => $slow->groupBy('target')->map(fn ($g, $t) => (object) ['target' => $t ?: '—', 'count' => $g->count(), 'p75' => self::p75($g->pluck('inp')), 'event' => $g->first()->event, 'path' => $g->first()->path])->sortByDesc('count')->take(15),
            'scripts' => $slow->whereNotNull('script')->groupBy(fn ($r) => preg_replace('/^\d+ms /', '', $r->script))->map(fn ($g, $s) => (object) ['script' => $s, 'count' => $g->count()])->sortByDesc('count')->take(10),
        ]);
    }

    public static function p75(Collection $values): ?int
    {
        $v = $values->filter(fn ($x) => $x !== null)->sort()->values();

        return $v->isEmpty() ? null : (int) $v[(int) floor(0.75 * ($v->count() - 1))];
    }
}
