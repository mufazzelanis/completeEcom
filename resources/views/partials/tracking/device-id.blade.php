{{-- Device id for Admin → Block Center and the order page's "Device" box (App\Services\AccessGuard).
     Cookie mv_fp = "<hardware fingerprint>.<this browser's random id>". The fingerprint is a short
     hash of screen, graphics chip, memory… — only values that are the same in every browser on the
     phone, so the Facebook app and Chrome give the same one. Worked out once, when the page is idle. --}}
<script>
(function (w, d) {
    if (w.__mvFp) return;
    w.__mvFp = true;
    var run = function () {
        try {
            var n = navigator, s = screen, gpu = '', key = '';
            try { key = localStorage.getItem('mv_vk') || ''; } catch (e) {}
            var fp = '';
            try { fp = localStorage.getItem('mv_fp1') || ''; } catch (e) {}
            if (!/^[a-z0-9]{8,32}$/.test(fp)) {
                try {
                    var gl = d.createElement('canvas').getContext('webgl');
                    var x = gl && gl.getExtension('WEBGL_debug_renderer_info');
                    gpu = gl ? String(gl.getParameter(x ? x.UNMASKED_RENDERER_WEBGL : gl.RENDERER)) : '';
                    var lose = gl && gl.getExtension('WEBGL_lose_context');
                    if (lose) lose.loseContext();
                } catch (e) {}
                var tz = '';
                try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) {}
                var str = [Math.min(s.width, s.height), Math.max(s.width, s.height), s.colorDepth, n.hardwareConcurrency, n.deviceMemory, n.maxTouchPoints, n.platform, tz, gpu].join('|');
                var a = 0xdeadbeef, b = 0x41c6ce57;
                for (var i = 0; i < str.length; i++) {
                    var c = str.charCodeAt(i);
                    a = Math.imul(a ^ c, 2654435761);
                    b = Math.imul(b ^ c, 1597334677);
                }
                a = Math.imul(a ^ (a >>> 16), 2246822507) ^ Math.imul(b ^ (b >>> 13), 3266489909);
                b = Math.imul(b ^ (b >>> 16), 2246822507) ^ Math.imul(a ^ (a >>> 13), 3266489909);
                fp = ('0000000' + (b >>> 0).toString(36)).slice(-7) + ('0000000' + (a >>> 0).toString(36)).slice(-7);
                try { localStorage.setItem('mv_fp1', fp); } catch (e) {}
            }
            var val = fp + (/^[A-Za-z0-9-]{16,40}$/.test(key) ? '.' + key : '');
            if (d.cookie.indexOf('mv_fp=' + val) === -1) {
                d.cookie = 'mv_fp=' + val + ';path=/;max-age=63072000;samesite=lax' + (location.protocol === 'https:' ? ';secure' : '');
            }
        } catch (e) {}
    };
    if (w.requestIdleCallback) requestIdleCallback(run, { timeout: 2500 }); else setTimeout(run, 800);
})(window, document);
</script>
