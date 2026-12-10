{{-- Real-visitor INP (Admin → Reports → Page Speed). Per page view: the slowest tap/key, what
     was tapped, how the time split (waiting / our handlers / drawing the next frame) and which
     script ran longest in those frames. Uses the browser's own Event Timing + Long Animation
     Frames APIs, sent once with sendBeacon when the page is left (or on a Turbo navigation).
     Nothing personal is sent: a path, element description and timings. --}}
<script>
if (!window.__mvVitals && 'PerformanceObserver' in window && PerformanceObserver.supportedEntryTypes && PerformanceObserver.supportedEntryTypes.indexOf('event') > -1) (function (w, d) {
    w.__mvVitals = 1;
    var worst = null, frames = [];
    function describe(el) {
        if (!el || el.nodeType !== 1) return '';
        var parts = [];
        for (var i = 0; el && el.nodeType === 1 && i < 3; i++, el = el.parentElement) {
            var p = el.tagName.toLowerCase();
            if (el.id) { parts.unshift(p + '#' + el.id); break; }
            var cls = (typeof el.className === 'string' ? el.className : '').split(/\s+/).filter(function (c) { return c && c.indexOf(':') < 0 && c.indexOf('[') < 0; }).slice(0, 2);
            if (cls.length) p += '.' + cls.join('.');
            parts.unshift(p);
        }
        return parts.join(' > ');
    }
    function label(el) {
        var a = el && el.closest && el.closest('a,button,input,select,textarea,[role=button]');
        if (!a) return '';
        var t = (a.getAttribute('aria-label') || a.getAttribute('name') || a.textContent || '').replace(/\s+/g, ' ').trim();
        return t ? ' [' + t.slice(0, 30) + ']' : '';
    }
    try {
        new PerformanceObserver(function (list) {
            list.getEntries().forEach(function (e) {
                if (!e.interactionId || (worst && e.duration <= worst.duration)) return;
                worst = {
                    duration: e.duration, start: e.startTime, event: e.name, path: location.pathname,
                    target: (describe(e.target) + label(e.target)).slice(0, 190),
                    inputDelay: Math.round(e.processingStart - e.startTime),
                    processing: Math.round(e.processingEnd - e.processingStart),
                    presentation: Math.round(e.startTime + e.duration - e.processingEnd),
                };
            });
        }).observe({ type: 'event', durationThreshold: 40, buffered: true });
    } catch (e) { return; }
    try {
        new PerformanceObserver(function (list) {
            frames = frames.concat(list.getEntries()).slice(-30);
        }).observe({ type: 'long-animation-frame', buffered: true });
    } catch (e) {}
    function culprit() {
        var best = null;
        frames.forEach(function (f) {
            if (f.startTime + f.duration < worst.start - 50 || f.startTime > worst.start + worst.duration) return;
            (f.scripts || []).forEach(function (s) { if (!best || s.duration > best.duration) best = s; });
        });
        if (!best) return '';
        var src = (best.sourceURL || '').replace(location.origin, '').split('?')[0] || 'inline';
        return (Math.round(best.duration) + 'ms ' + src + (best.sourceFunctionName ? ' ' + best.sourceFunctionName : '') + (best.invoker ? ' ← ' + best.invoker : '')).slice(0, 250);
    }
    function send() {
        if (!worst) return;
        var body = JSON.stringify({
            path: worst.path, inp: Math.round(worst.duration), event: worst.event, target: worst.target,
            inputDelay: worst.inputDelay, processing: worst.processing, presentation: worst.presentation,
            script: culprit(), mobile: matchMedia('(pointer: coarse)').matches,
        });
        worst = null; frames = [];
        try { navigator.sendBeacon('{{ route('vitals.store', [], false) }}', new Blob([body], { type: 'application/json' })); } catch (e) {}
    }
    d.addEventListener('visibilitychange', function () { if (d.visibilityState === 'hidden') send(); });
    w.addEventListener('pagehide', send);
    // a Turbo navigation: the tap that started it has been measured by the time the new page renders
    d.addEventListener('turbo:before-render', send);
})(window, document);
</script>
