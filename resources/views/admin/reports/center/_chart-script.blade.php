{{-- Draws every <canvas data-report-chart> on the page with Chart.js (loaded globally by the
     admin layout, which also themes it for dark mode and destroys charts on Turbo visits). --}}
<script>
(function () {
    function money(v) {
        var a = Math.abs(v);
        var s = a >= 10000000 ? (a / 10000000).toFixed(1) + 'Cr' : a >= 100000 ? (a / 100000).toFixed(1) + 'L' : a >= 1000 ? (a / 1000).toFixed(1) + 'k' : Math.round(a).toString();
        return (v < 0 ? '−' : '') + '৳' + s;
    }
    function fmt(v, f) {
        if (f === 'money') return money(v);
        if (f === 'pct') return Number(v).toFixed(1) + '%';
        return Number(v).toLocaleString('en-IN', { maximumFractionDigits: 1 });
    }
    function draw() {
        if (!window.Chart) return;
        var palette = ['#6366f1', '#f97316', '#10b981', '#ec4899', '#0ea5e9', '#f59e0b', '#8b5cf6', '#14b8a6', '#ef4444', '#84cc16', '#64748b', '#d946ef'];
        document.querySelectorAll('canvas[data-report-chart]').forEach(function (el) {
            if (el._chart) return;
            var c = JSON.parse(el.dataset.reportChart);
            var doughnut = c.type === 'doughnut';
            var hasY1 = (c.datasets || []).some(function (d) { return d.yAxisID === 'y1'; });
            // one series needs no palette: it wears the shop's own colour
            var brand = getComputedStyle(document.documentElement).getPropertyValue('--brand-600').trim().split(/\s+/).map(Number);
            var single = !doughnut && (c.datasets || []).length === 1 && brand.length === 3
                ? '#' + brand.map(function (n) { return n.toString(16).padStart(2, '0'); }).join('') : null;
            var sets = (c.datasets || []).map(function (d, i) {
                var color = single || palette[i % palette.length];
                var line = (d.type || c.type) === 'line';
                return Object.assign({
                    backgroundColor: doughnut ? palette : (line ? color + '22' : color + 'cc'),
                    borderColor: doughnut ? 'transparent' : color,
                    borderWidth: line ? 2 : 0, borderRadius: line || doughnut ? 0 : 6, tension: 0.3,
                    pointRadius: (d.data || []).length > 45 ? 0 : 3, fill: line && (c.datasets.length === 1), maxBarThickness: 42,
                }, d);
            });
            var scales = doughnut ? {} : {
                x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
                y: { beginAtZero: true, ticks: { callback: function (v) { return fmt(v, c.indexAxis === 'y' ? 'int' : c.format); } } },
            };
            if (c.indexAxis === 'y') { scales = { x: { beginAtZero: true, ticks: { callback: function (v) { return fmt(v, c.format); } } }, y: { grid: { display: false } } }; }
            if (hasY1) { scales.y1 = { position: 'right', beginAtZero: true, grid: { display: false } }; }
            el._chart = new Chart(el, {
                type: doughnut ? 'doughnut' : (c.type || 'bar'),
                data: { labels: c.labels || [], datasets: sets },
                options: {
                    responsive: true, maintainAspectRatio: false, indexAxis: c.indexAxis || 'x', cutout: doughnut ? '62%' : undefined,
                    interaction: { mode: doughnut ? 'nearest' : 'index', intersect: false },
                    plugins: {
                        legend: { display: doughnut || sets.length > 1, position: doughnut ? 'right' : 'top', labels: { boxWidth: 10, usePointStyle: true } },
                        tooltip: { callbacks: { label: function (ctx) {
                            var v = ctx.parsed && typeof ctx.parsed === 'object' ? (c.indexAxis === 'y' ? ctx.parsed.x : ctx.parsed.y) : ctx.parsed;
                            var f = ctx.dataset.yAxisID === 'y1' ? 'int' : c.format;
                            return ' ' + (ctx.dataset.label || ctx.label) + ': ' + fmt(v, f);
                        } } },
                    },
                    scales: scales,
                },
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', draw, { once: true }); else draw();
})();
</script>
