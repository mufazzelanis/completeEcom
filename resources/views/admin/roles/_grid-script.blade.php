{{-- Shared state for the permission grid (role editor and user access page). The page's own
     component adds: allowedNow(id), toggle(id), cls(id), tip(id). --}}
@php
    $gridItems = $gridModules = $gridSections = [];
    foreach ($matrix as $section => $modules) {
        foreach ($modules as $key => $m) {
            $gridSections[$section][] = $key;
            foreach ($m['items'] as $i) {
                $gridItems[$i['id']] = ['t' => mb_strtolower($m['label'] . ' ' . $i['label'] . ' ' . $i['name']), 'n' => $m['label'] . ' › ' . $i['label'], 'm' => $key, 'v' => $i['action'] === 'view', 'd' => $i['danger']];
                $gridModules[$key][] = $i['id'];
            }
        }
    }
@endphp
<script>
    window.PERM_GRID = {!! Js::from(['items' => $gridItems, 'modules' => $gridModules, 'sections' => $gridSections, 'may' => $allowed === null ? null : array_fill_keys($allowed, true)]) !!};
    function permissionGrid(own) {
        var G = window.PERM_GRID;
        var base = {
            q: '', show: 'all', closed: {},
            may(id) { return !G.may || !!G.may[id]; },
            item(id) { return G.items[id]; },
            visible(id) {
                var i = G.items[id], ok = true, q = this.q.trim().toLowerCase();
                if (q) ok = q.split(/\s+/).every(function (w) { return i.t.indexOf(w) > -1; });
                if (ok && this.show === 'on') ok = this.allowedNow(id);
                if (ok && this.show === 'off') ok = !this.allowedNow(id);
                if (ok && this.show === 'sensitive') ok = i.d;
                if (ok && this.show === 'changed') ok = this.changed(id);
                return ok;
            },
            changed() { return false; },
            moduleVisible(k) { var s = this; return G.modules[k].some(function (id) { return s.visible(id); }); },
            sectionVisible(k) { var s = this; return G.sections[k].some(function (m) { return s.moduleVisible(m); }); },
            open(k) { return !this.closed[k] || this.q.trim() !== '' || this.show !== 'all'; },
            ids(sec) { return G.sections[sec].reduce(function (a, m) { return a.concat(G.modules[m]); }, []); },
            count(ids) { var s = this; return ids.filter(function (id) { return s.allowedNow(id); }).length; },
            moduleCount(k) { return this.count(G.modules[k]) + '/' + G.modules[k].length; },
            moduleAll(k) { return this.count(G.modules[k]) === G.modules[k].length; },
            sectionCount(k) { var i = this.ids(k); return this.count(i) + '/' + i.length; },
            sectionPct(k) { var i = this.ids(k); return Math.round(this.count(i) / i.length * 100); },
            get total() { return Object.keys(G.items).length; },
            get totalOn() { return this.count(Object.keys(G.items)); },
            jump(id) { var el = document.getElementById(id); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); },
        };
        // defineProperties, not a spread: a spread would freeze the getters at their first value
        return Object.defineProperties(base, Object.getOwnPropertyDescriptors(own));
    }
</script>
