{{-- Two helpers every storefront/landing page has from the very top of <head>:

     window.mvAfterPaint(fn) — run fn once the browser has painted its answer to the current tap.
       Tracking (gtag, GTM, Meta Pixel) called straight from a click handler delays that paint, which
       is exactly what Google's INP measures. Whatever is still queued when the page is being left
       runs right then (pagehide), so no event is lost on a full page load.

     window.mvLoadLater(fn) — load a heavy third-party script (gtag ~180 KB, Meta Pixel ~200 KB,
       GTM, Clarity). They used to all start on the visitor's first scroll, together, so their
       ~1 s of script work landed exactly when the visitor stopped scrolling and tapped something —
       Search Console's "INP longer than 200 ms (mobile)". Now: nothing before the first scroll/tap
       (or 3 s after load), then one script at a time, each in idle time, never within a second of
       the visitor's last tap/key/scroll, with a pause between them. Every call made before a script
       arrives is queued by its stub (gtag/dataLayer/fbq/clarity) and sent when it does. --}}
<script>
if (!window.mvAfterPaint) (function (w, d) {
    var q = [];
    function run(fn) { try { fn(); } catch (e) { console.error(e); } }
    function flush() { var list = q; q = []; list.forEach(run); }
    w.mvAfterPaint = function (fn) {
        if (d.visibilityState === 'hidden') return run(fn);
        q.push(fn);
        if (q.length > 1) return;
        requestAnimationFrame(function () { setTimeout(flush, 0); });
    };
    w.addEventListener('pagehide', flush);

    var later = [], armed = false, triggered = false, running = false, lastInput = 0, waitFrom = 0;
    var evs = ['scroll', 'pointerdown', 'keydown', 'touchstart'];
    var idle = w.requestIdleCallback || function (fn) { return setTimeout(fn, 50); };
    evs.forEach(function (ev) { w.addEventListener(ev, function () { lastInput = Date.now(); }, { passive: true, capture: true }); });
    function pump() {
        if (!later.length) { running = false; return; }
        waitFrom = waitFrom || Date.now();
        // a visitor who never stops scrolling still gets them, at most 8 s late
        var busy = function () { return Date.now() - lastInput < 1000 && Date.now() - waitFrom < 8000; };
        if (busy()) { setTimeout(pump, 1050 - Math.min(1000, Date.now() - lastInput)); return; }
        idle(function () {
            if (busy()) { pump(); return; }
            waitFrom = 0;
            run(later.shift());
            setTimeout(pump, 1500); // let that script download and run before starting the next
        }, { timeout: 4000 });
    }
    function start() { if (running || !later.length) return; running = true; pump(); }
    function trigger() {
        if (triggered) return;
        triggered = true;
        evs.forEach(function (ev) { w.removeEventListener(ev, trigger); });
        start();
    }
    function arm() {
        if (armed) return;
        armed = true;
        evs.forEach(function (ev) { w.addEventListener(ev, trigger, { passive: true }); });
        var afterLoad = function () { setTimeout(trigger, 3000); };
        if (d.readyState === 'complete') afterLoad(); else w.addEventListener('load', afterLoad);
    }
    // wait (ms, optional): when nobody has scrolled/tapped yet, queue fn only that long after load
    // instead of the usual 3 s — Clarity passes 10 s (its clarity.ms cookie costs PageSpeed's Best
    // Practices whenever it loads inside the test). Any input still queues it at once.
    w.mvLoadLater = function (fn, wait) {
        if (wait && !lastInput) {
            var done = false, go = function () {
                if (done) return;
                done = true;
                evs.forEach(function (ev) { w.removeEventListener(ev, go, true); });
                w.mvLoadLater(fn);
            };
            evs.forEach(function (ev) { w.addEventListener(ev, go, { passive: true, capture: true }); });
            var timer = function () { setTimeout(go, wait); };
            if (d.readyState === 'complete') timer(); else w.addEventListener('load', timer);
            return;
        }
        later.push(fn);
        arm();
        if (triggered) start();
    };
})(window, document);
</script>
