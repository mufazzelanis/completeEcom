<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $def->title }} · {{ setting('site_name', config('app.name')) }}</title>
    {{-- Standalone printable page (browser "Save as PDF" keeps Bangla text and ৳ intact). --}}
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Hind Siliguri", "Noto Sans Bengali", system-ui, -apple-system, "Segoe UI", sans-serif; color: #111827; margin: 24px; font-size: 12px; }
        header { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; border-bottom: 2px solid #111827; padding-bottom: 10px; margin-bottom: 14px; }
        h1 { font-size: 20px; margin: 0; } .muted { color: #6b7280; } .kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px; margin-bottom: 14px; }
        .kpi { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px; } .kpi b { display: block; font-size: 15px; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; } th, td { border-bottom: 1px solid #e5e7eb; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; font-size: 10px; text-transform: uppercase; letter-spacing: .03em; } .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tfoot td { font-weight: 700; border-top: 2px solid #111827; } tr.total td { font-weight: 700; background: #f9fafb; }
        .bar { margin-bottom: 12px; } button { padding: 6px 14px; border-radius: 6px; border: 1px solid #d1d5db; background: #fff; cursor: pointer; }
        @media print { .bar { display: none; } body { margin: 0; } thead { display: table-header-group; } tr { page-break-inside: avoid; } }
    </style>
</head>
<body>
    @php use App\Reports\Support\Fmt; $isNum = fn ($f) => in_array($f, ['int', 'num', 'money', 'pct', 'days', 'stars'], true); @endphp
    <div class="bar"><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
    <header>
        <div>
            <p class="muted" style="margin:0 0 2px">{{ setting('site_name', config('app.name')) }} · {{ $cat['label'] }}</p>
            <h1>{{ $def->title }}</h1>
            <p class="muted" style="margin:2px 0 0">{{ $def->purpose }}</p>
        </div>
        <div class="muted" style="text-align:right">
            @if($def->dated)<div><b style="color:#111827">{{ $ctx->label() }}</b></div>@endif
            <div>Generated {{ site_now()->format('d M Y, h:i A') }}</div>
        </div>
    </header>

    @if($kpis)
        <div class="kpis">
            @foreach($kpis as $k)
                <div class="kpi"><span class="muted">{{ $k['label'] }}</span><b>{{ ($k['format'] ?? 'int') === 'text' ? ($k['value'] ?: '—') : Fmt::value($k['value'], $k['format'] ?? 'int') }}</b></div>
            @endforeach
        </div>
    @endif

    <table>
        <thead><tr>@foreach($columns as $col)<th class="{{ $isNum($col['format']) ? 'num' : '' }}">{{ $col['label'] }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr class="{{ data_get($row, 'kind') === 'total' ? 'total' : '' }}">
                    @foreach($columns as $key => $col)
                        <td class="{{ $isNum($col['format']) ? 'num' : '' }}">{{ Fmt::value(data_get($row, $key), $col['format']) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="muted" style="text-align:center;padding:24px">No data for this period and filters.</td></tr>
            @endforelse
        </tbody>
        @if($totals && count($rows))
            <tfoot><tr>
                @foreach($columns as $key => $col)
                    <td class="{{ $isNum($col['format']) ? 'num' : '' }}">{{ array_key_exists($key, $totals) ? Fmt::value($totals[$key], in_array($col['format'], ['order', 'product'], true) ? 'int' : $col['format']) : ($loop->first ? 'Total' : '') }}</td>
                @endforeach
            </tr></tfoot>
        @endif
    </table>
    @if(count($rows) >= 5000)<p class="muted">Showing the first 5,000 rows. Use CSV / Excel for the full list.</p>@endif
</body>
</html>
