{{-- Home → "Shop by Category". Four designs, picked in Admin → Settings → Category Display:
       cards   — photo cards: picture, name, product count, a few sub-categories (default)
       bento   — magazine tiles: the first category big, text over the photo
       circles — story-style rings in one swipeable row
       chips   — compact pills, the lightest option
     $categories comes from App\Support\CategoryShowcase::forHome() (plain arrays, real counts).
     Cards fade/rise in one after another when the section scrolls into view (off with the
     "Animations" setting or the visitor's reduced-motion preference). --}}
@php
    $hkStyle = \App\Support\CategoryShowcase::homeStyle();
    $hkCount = setting('home_categories_show_count', '1') === '1';
    $hkSubs = setting('home_categories_show_subs', '1') === '1';
    $hkAnim = setting('home_categories_animate', '1') === '1';
    $hkTitle = setting('home_categories_title') ?: 'Shop by Category';
    $hkSub = setting('home_categories_subtitle') ?: 'ক্যাটাগরি বেছে নিন — সব পণ্য এক জায়গায়';
    // cards / bento end with an "All categories" tile, which takes the last slot of the grid
    $hkList = in_array($hkStyle, ['cards', 'bento'], true) && $categories->count() > 4 ? $categories->take($categories->count() - 1) : $categories;
    $hkItems = fn ($n) => number_format($n) . ' ' . ($n === 1 ? 'item' : 'items');
@endphp
<section class="hk hk--{{ $hkStyle }} mx-3 md:mx-0 mt-3 md:mt-4" aria-labelledby="hk-title" @if($hkAnim) data-hk-anim @endif>
    <div class="max-w-[1200px] mx-auto px-4 py-5">
        <div class="flex items-end justify-between gap-3 mb-3.5">
            <div class="min-w-0">
                <h2 id="hk-title" class="text-lg md:text-2xl font-extrabold text-gray-900 dark:text-gray-100">{{ $hkTitle }}</h2>
                @if($hkSub)<p class="hk-bn">{{ $hkSub }}</p>@endif
            </div>
            <a href="{{ route('categories.index') }}" class="hk-all-link" aria-label="View all categories">
                View all
                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
            </a>
        </div>

        @if($hkStyle === 'cards')
            <div class="hk-grid">
                @foreach($hkList as $i => $c)
                    <a href="{{ route('shop.category', $c['slug']) }}" class="hk-item hk-card" style="--c: {{ $c['color'] }}; --i: {{ $i }}">
                        <span class="hk-media">
                            <span class="hk-emoji" aria-hidden="true">{{ $c['icon'] }}</span>
                            @if($c['image'])<img src="{{ image_thumb($c['image'], 400) }}" srcset="{{ image_thumb($c['image'], 192) }} 192w, {{ image_thumb($c['image'], 240) }} 240w, {{ image_thumb($c['image'], 300) }} 300w, {{ image_thumb($c['image'], 400) }} 400w" sizes="(min-width: 1024px) 184px, (min-width: 640px) 138px, 119px" alt="" width="400" height="320" loading="lazy" decoding="async" onerror="this.remove()">@endif
                            <span class="hk-go" aria-hidden="true"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg></span>
                        </span>
                        <span class="hk-body">
                            <b class="hk-name">{{ $c['name'] }}</b>
                            @if($hkCount)<small class="hk-meta">{{ $c['total'] > 0 ? $hkItems($c['total']) : 'Coming soon' }}</small>@endif
                            @if($hkSubs && count($c['kids']))
                                <small class="hk-kids">{{ collect($c['kids'])->take(2)->pluck('name')->implode(' · ') }}@if(count($c['kids']) > 2) <em>+{{ count($c['kids']) - 2 }}</em>@endif</small>
                            @endif
                        </span>
                    </a>
                @endforeach
                @if($hkList->count() < $categories->count())
                    <a href="{{ route('categories.index') }}" class="hk-item hk-card hk-card--all" style="--i: {{ $hkList->count() }}">
                        <span class="hk-media">
                            <svg width="30" height="30" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                        </span>
                        <span class="hk-body">
                            <b class="hk-name">All categories</b>
                            <small class="hk-meta">সব ক্যাটাগরি →</small>
                        </span>
                    </a>
                @endif
            </div>

        @elseif($hkStyle === 'bento')
            <div class="hb-grid">
                @foreach($hkList as $i => $c)
                    <a href="{{ route('shop.category', $c['slug']) }}" class="hk-item hb-tile {{ $i === 0 ? 'hb-tile--hero' : '' }}" style="--c: {{ $c['color'] }}; --i: {{ $i }}">
                        <span class="hb-emoji" aria-hidden="true">{{ $c['icon'] }}</span>
                        @if($c['image'])<img src="{{ image_thumb($c['image'], $i === 0 ? 800 : 400) }}" srcset="{{ image_thumb($c['image'], 300) }} 300w, {{ image_thumb($c['image'], 400) }} 400w, {{ image_thumb($c['image'], 800) }} 800w" sizes="{{ $i === 0 ? '(min-width: 1024px) 480px, (min-width: 640px) 50vw, 100vw' : '(min-width: 1024px) 240px, 50vw' }}" alt="" loading="lazy" decoding="async" onerror="this.remove()">@endif
                        <span class="hb-shade" aria-hidden="true"></span>
                        <span class="hb-text">
                            @if($hkCount && $c['total'] > 0)<small class="hb-count">{{ $hkItems($c['total']) }}</small>@endif
                            <b class="hb-name">{{ $c['name'] }}</b>
                            @if($i === 0 && $hkSubs && count($c['kids']))
                                <small class="hb-kids">{{ collect($c['kids'])->take(3)->pluck('name')->implode(' · ') }}</small>
                            @endif
                            @if($i === 0)<span class="hb-cta">Shop now <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg></span>@endif
                        </span>
                    </a>
                @endforeach
                @if($hkList->count() < $categories->count())
                    <a href="{{ route('categories.index') }}" class="hk-item hb-tile hb-tile--all" style="--i: {{ $hkList->count() }}">
                        <span class="hb-text">
                            <svg width="26" height="26" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                            <b class="hb-name">All categories</b>
                            <small class="hb-kids">সব ক্যাটাগরি দেখুন →</small>
                        </span>
                    </a>
                @endif
            </div>

        @elseif($hkStyle === 'circles')
            <div class="hr-rail">
                @foreach($hkList as $i => $c)
                    <a href="{{ route('shop.category', $c['slug']) }}" class="hk-item hr-item" style="--c: {{ $c['color'] }}; --i: {{ $i }}">
                        <span class="hr-ring">
                            <span class="hr-face">
                                <span class="hr-emoji" aria-hidden="true">{{ $c['icon'] }}</span>
                                @if($c['image'])<img src="{{ image_thumb($c['image'], 200) }}" alt="" width="200" height="200" loading="lazy" decoding="async" onerror="this.remove()">@endif
                            </span>
                            @if($hkCount && $c['total'] > 0)<small class="hr-badge">{{ $c['total'] > 999 ? floor($c['total'] / 1000) . 'k+' : $c['total'] }}</small>@endif
                        </span>
                        <b class="hr-name">{{ $c['name'] }}</b>
                    </a>
                @endforeach
            </div>

        @else {{-- chips --}}
            <div class="hp-wrap">
                @foreach($hkList as $i => $c)
                    <a href="{{ route('shop.category', $c['slug']) }}" class="hk-item hp-chip" style="--c: {{ $c['color'] }}; --i: {{ $i }}">
                        <span class="hp-ico">
                            <span aria-hidden="true">{{ $c['icon'] }}</span>
                            @if($c['image'])<img src="{{ image_thumb($c['image'], 120) }}" alt="" width="120" height="120" loading="lazy" decoding="async" onerror="this.remove()">@endif
                        </span>
                        <b class="hp-name">{{ $c['name'] }}</b>
                        @if($hkCount && $c['total'] > 0)<small class="hp-count">{{ number_format($c['total']) }}</small>@endif
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>
@push('head-styles')
<style data-turbo-track="dynamic">
    .hk { background: #fff; border-radius: 1rem; box-shadow: 0 1px 2px rgba(15, 23, 42, .05); }
    @media (min-width: 768px) { .hk { border-radius: 0; box-shadow: none; } }
    .dark .hk { background: #111827; }
    .hk-bn { font-size: .8rem; color: #6b7280; margin-top: .15rem; }
    .dark .hk-bn { color: #9ca3af; }
    .hk-all-link { flex-shrink: 0; display: inline-flex; align-items: center; gap: .25rem; padding: .4rem .8rem; border-radius: 999px; font-size: .78rem; font-weight: 700;
        color: rgb(var(--brand-800)); background: rgb(var(--brand-50)); box-shadow: inset 0 0 0 1px rgb(var(--brand-200)); transition: background .15s, gap .15s; }
    .hk-all-link:hover { background: rgb(var(--brand-100)); gap: .45rem; }
    .dark .hk-all-link { color: rgb(var(--brand-300)); background: rgb(var(--brand-600) / .15); box-shadow: inset 0 0 0 1px rgb(var(--brand-400) / .3); }
    .hk a:focus-visible { outline: 2px solid rgb(var(--brand-600)); outline-offset: 2px; }

    /* entrance: each card rises in after the previous one (JS adds .hk-anim, then .hk-in) */
    .hk-anim:not(.hk-in) .hk-item { opacity: 0; transform: translateY(16px) scale(.97); }
    .hk-anim.hk-in:not(.hk-done) .hk-item { opacity: 1; transform: none; transition: opacity .5s ease, transform .55s cubic-bezier(.2, .8, .2, 1.15); transition-delay: calc(min(var(--i, 0), 14) * 45ms); }

    /* ── cards ─────────────────────────────────────────── */
    .hk-grid { display: grid; grid-auto-flow: column; grid-template-rows: repeat(2, auto); grid-auto-columns: 7.4rem; gap: .6rem;
        overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; padding: .2rem 1rem .3rem 0; margin-right: -1rem;
        -webkit-mask-image: linear-gradient(to right, #000 calc(100% - 2rem), transparent); mask-image: linear-gradient(to right, #000 calc(100% - 2rem), transparent); }
    .hk-grid::-webkit-scrollbar, .hr-rail::-webkit-scrollbar, .hp-wrap::-webkit-scrollbar { display: none; }
    @media (min-width: 640px) { .hk-grid { grid-auto-columns: 8.6rem; } }
    @media (min-width: 1024px) {
        .hk-grid { grid-auto-flow: row; grid-template-rows: none; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .85rem; overflow: visible; margin-right: 0; padding-right: 0; -webkit-mask-image: none; mask-image: none; }
    }
    .hk-card { scroll-snap-align: start; display: flex; flex-direction: column; border-radius: 1rem; overflow: hidden; background: #fff; position: relative;
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 16%, #e5e7eb); transition: transform .25s ease, box-shadow .25s ease; }
    .hk-card:hover { transform: translateY(-4px); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 45%, transparent), 0 16px 28px -16px var(--c); }
    .hk-card:active { transform: scale(.97); }
    .dark .hk-card { background: #1f2937; box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 22%, #374151); }
    .hk-media { position: relative; aspect-ratio: 5 / 4; display: flex; align-items: center; justify-content: center; overflow: hidden;
        background: radial-gradient(circle at 30% 20%, color-mix(in srgb, var(--c) 6%, #fff), color-mix(in srgb, var(--c) 18%, #fff)); }
    @media (min-width: 1024px) { .hk-media { aspect-ratio: 16 / 11; } }
    .dark .hk-media { background: radial-gradient(circle at 30% 20%, color-mix(in srgb, var(--c) 14%, #1f2937), color-mix(in srgb, var(--c) 28%, #111827)); }
    .hk-media img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; transition: transform .6s cubic-bezier(.2, .8, .2, 1); }
    .hk-card:hover .hk-media img { transform: scale(1.08); }
    .hk-media:has(img) .hk-emoji { visibility: hidden; }
    .hk-emoji { font-size: 2.2rem; line-height: 1; filter: drop-shadow(0 6px 8px color-mix(in srgb, var(--c) 35%, transparent)); transition: transform .35s ease; }
    @media (min-width: 1024px) { .hk-emoji { font-size: 2.6rem; } }
    .hk-card:hover .hk-emoji { transform: scale(1.14) rotate(-5deg); }
    .hk-go { position: absolute; top: .45rem; right: .45rem; width: 1.7rem; height: 1.7rem; border-radius: 999px; display: flex; align-items: center; justify-content: center;
        color: #fff; background: var(--c); box-shadow: 0 4px 10px -3px var(--c); opacity: 0; transform: translateX(-6px) scale(.8); transition: opacity .25s, transform .25s; }
    .hk-card:hover .hk-go { opacity: 1; transform: none; }
    @media (hover: none) { .hk-go { display: none; } }
    .hk-body { display: flex; flex-direction: column; gap: .1rem; padding: .5rem .6rem .6rem; min-width: 0; }
    .hk-name { font-size: .8rem; font-weight: 800; color: #0f172a; line-height: 1.2; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 1.92rem; }
    .dark .hk-name { color: #f3f4f6; }
    /* 55%: every colour in CategoryShowcase::COLORS then reads at 4.5:1 or better on white */
    .hk-meta { font-size: .7rem; font-weight: 700; color: color-mix(in srgb, var(--c) 55%, #0f172a); }
    .dark .hk-meta { color: color-mix(in srgb, var(--c) 70%, #fff); }
    .hk-kids { display: none; font-size: .68rem; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hk-kids em { font-style: normal; font-weight: 700; color: #94a3b8; }
    .dark .hk-kids { color: #9ca3af; }
    @media (min-width: 640px) { .hk-kids { display: block; } .hk-name { font-size: .86rem; } }
    .hk-card--all { --c: rgb(var(--brand-600)); background: linear-gradient(150deg, rgb(var(--brand-500)), rgb(var(--brand-700))); box-shadow: none; }
    .hk-card--all .hk-media { background: rgba(255, 255, 255, .1); color: #fff; }
    .hk-card--all .hk-name { color: #fff; }
    .hk-card--all .hk-meta { color: rgba(255, 255, 255, .85); }
    .dark .hk-card--all { background: linear-gradient(150deg, rgb(var(--brand-500)), rgb(var(--brand-700))); }
    .hk-card--all::after, .hb-tile--all::after { content: ''; position: absolute; inset: 0; background: linear-gradient(115deg, transparent 35%, rgba(255, 255, 255, .22) 50%, transparent 65%); transform: translateX(-100%); animation: hk-shine 3.6s ease-in-out infinite; pointer-events: none; }
    @keyframes hk-shine { 0%, 55% { transform: translateX(-100%); } 100% { transform: translateX(100%); } }

    /* ── bento ─────────────────────────────────────────── */
    .hb-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-auto-rows: 7.6rem; gap: .6rem; grid-auto-flow: dense; }
    @media (min-width: 640px) { .hb-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); grid-auto-rows: 8.5rem; } }
    @media (min-width: 1024px) { .hb-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); grid-auto-rows: 9.5rem; gap: .8rem; } }
    .hb-tile { position: relative; overflow: hidden; border-radius: 1.1rem; isolation: isolate; display: flex; align-items: flex-end; transition: transform .3s ease, box-shadow .3s ease;
        background: linear-gradient(140deg, color-mix(in srgb, var(--c) 30%, #fff), color-mix(in srgb, var(--c) 75%, #0f172a)); }
    .hb-tile:hover { transform: translateY(-3px); box-shadow: 0 18px 30px -18px var(--c, rgb(var(--brand-600))); }
    .dark .hb-tile { background: linear-gradient(140deg, color-mix(in srgb, var(--c) 40%, #111827), color-mix(in srgb, var(--c) 70%, #020617)); }
    .hb-tile--hero { grid-column: span 2; }
    /* phones: hero + 5 tiles + "All categories" — three tidy rows instead of a long wall */
    @media (max-width: 639px) { .hb-tile:nth-child(n+7):not(.hb-tile--all) { display: none; } }
    @media (min-width: 640px) { .hb-tile--hero { grid-row: span 2; } }
    .hb-tile img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: -2; transition: transform .8s cubic-bezier(.2, .8, .2, 1); }
    .hb-tile:hover img { transform: scale(1.1); }
    .hb-emoji { position: absolute; right: .6rem; top: .5rem; font-size: 2.4rem; z-index: -2; transform: rotate(-8deg); filter: drop-shadow(0 8px 12px rgba(0, 0, 0, .25)); transition: transform .4s ease; }
    .hb-tile--hero .hb-emoji { font-size: 4.2rem; right: 1rem; top: 1rem; }
    .hb-tile:has(img) .hb-emoji { visibility: hidden; }
    .hb-tile:hover .hb-emoji { transform: rotate(4deg) scale(1.12); }
    .hb-shade { position: absolute; inset: 0; z-index: -1; background: linear-gradient(to top, rgba(2, 6, 23, .82) 0%, rgba(2, 6, 23, .35) 45%, rgba(2, 6, 23, 0) 75%); }
    .hb-tile::before { content: ''; position: absolute; inset: 0; z-index: 1; pointer-events: none; background: linear-gradient(115deg, transparent 30%, rgba(255, 255, 255, .25) 50%, transparent 70%); transform: translateX(-120%); }
    .hb-tile:hover::before { transform: translateX(120%); transition: transform .9s ease; }
    .hb-text { position: relative; display: flex; flex-direction: column; gap: .2rem; padding: .7rem .8rem; color: #fff; min-width: 0; }
    .hb-tile--hero .hb-text { padding: 1.1rem 1.2rem; gap: .35rem; }
    .hb-count { align-self: flex-start; font-size: .65rem; font-weight: 700; padding: .15rem .5rem; border-radius: 999px; background: rgba(255, 255, 255, .2); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .25); }
    .hb-name { font-size: .88rem; font-weight: 800; line-height: 1.2; text-shadow: 0 2px 8px rgba(0, 0, 0, .35); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .hb-tile--hero .hb-name { font-size: 1.35rem; }
    @media (min-width: 1024px) { .hb-name { font-size: .95rem; } .hb-tile--hero .hb-name { font-size: 1.75rem; } }
    .hb-kids { font-size: .72rem; opacity: .85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hb-cta { align-self: flex-start; display: none; align-items: center; gap: .3rem; margin-top: .3rem; padding: .45rem .9rem; border-radius: 999px; font-size: .78rem; font-weight: 800; color: #0f172a; background: #fff; transition: gap .2s; }
    @media (min-width: 640px) { .hb-cta { display: inline-flex; } }
    .hb-tile:hover .hb-cta { gap: .55rem; }
    .hb-tile--all { background: linear-gradient(150deg, rgb(var(--brand-500)), rgb(var(--brand-700))); align-items: center; justify-content: center; text-align: center; }
    .dark .hb-tile--all { background: linear-gradient(150deg, rgb(var(--brand-500)), rgb(var(--brand-700))); }
    .hb-tile--all .hb-text { align-items: center; }

    /* ── circles ───────────────────────────────────────── */
    .hr-rail { display: flex; gap: .9rem; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; padding: .3rem 1rem .3rem .1rem; margin-right: -1rem; }
    @media (min-width: 1024px) { .hr-rail { gap: 1.1rem; justify-content: space-between; margin-right: 0; padding-right: .1rem; } }
    .hr-item { flex-shrink: 0; width: 4.9rem; scroll-snap-align: start; display: flex; flex-direction: column; align-items: center; gap: .45rem; }
    @media (min-width: 1024px) { .hr-item { width: 6.2rem; } }
    .hr-ring { position: relative; width: 4.4rem; height: 4.4rem; border-radius: 50%; padding: 3px; isolation: isolate; }
    @media (min-width: 1024px) { .hr-ring { width: 5.6rem; height: 5.6rem; } }
    .hr-ring::before { content: ''; position: absolute; inset: 0; border-radius: 50%; z-index: -1; background: conic-gradient(from 0deg, var(--c), rgb(var(--secondary-400)), rgb(var(--brand-500)), var(--c)); animation: hr-spin 6s linear infinite; }
    .hr-item:hover .hr-ring::before { animation-duration: 1.6s; }
    @keyframes hr-spin { to { transform: rotate(360deg); } }
    .hr-face { position: relative; width: 100%; height: 100%; border-radius: 50%; overflow: hidden; display: flex; align-items: center; justify-content: center; border: 3px solid #fff;
        background: radial-gradient(circle at 35% 25%, color-mix(in srgb, var(--c) 8%, #fff), color-mix(in srgb, var(--c) 22%, #fff)); transition: transform .3s ease; }
    .dark .hr-face { border-color: #111827; background: radial-gradient(circle at 35% 25%, color-mix(in srgb, var(--c) 18%, #1f2937), color-mix(in srgb, var(--c) 32%, #111827)); }
    .hr-item:hover .hr-face { transform: scale(.94); }
    .hr-face img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .hr-face:has(img) .hr-emoji { visibility: hidden; }
    .hr-emoji { font-size: 1.7rem; }
    @media (min-width: 1024px) { .hr-emoji { font-size: 2.2rem; } }
    .hr-badge { position: absolute; bottom: -.2rem; left: 50%; transform: translateX(-50%); padding: .05rem .4rem; border-radius: 999px; font-size: .6rem; font-weight: 800; color: #fff; background: color-mix(in srgb, var(--c) 55%, #0f172a); box-shadow: 0 0 0 2px #fff; white-space: nowrap; }
    .dark .hr-badge { box-shadow: 0 0 0 2px #111827; }
    .hr-name { font-size: .7rem; font-weight: 700; color: #1f2937; text-align: center; line-height: 1.2; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; transition: color .2s; }
    @media (min-width: 1024px) { .hr-name { font-size: .8rem; } }
    .dark .hr-name { color: #e5e7eb; }
    .hr-item:hover .hr-name { color: var(--c); }

    /* ── chips ─────────────────────────────────────────── */
    .hp-wrap { display: grid; grid-auto-flow: column; grid-template-rows: repeat(2, auto); grid-auto-columns: max-content; gap: .5rem; overflow-x: auto; scrollbar-width: none; padding: .15rem 1rem .25rem 0; margin-right: -1rem; }
    @media (min-width: 1024px) { .hp-wrap { display: flex; flex-wrap: wrap; gap: .6rem; overflow: visible; margin-right: 0; padding-right: 0; } }
    .hp-chip { display: inline-flex; align-items: center; gap: .5rem; padding: .3rem .75rem .3rem .3rem; border-radius: 999px; background: color-mix(in srgb, var(--c) 7%, #fff);
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 20%, transparent); transition: background .2s, box-shadow .2s, transform .2s; }
    .hp-chip:hover { background: color-mix(in srgb, var(--c) 14%, #fff); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 45%, transparent), 0 8px 16px -10px var(--c); transform: translateY(-2px); }
    .dark .hp-chip { background: color-mix(in srgb, var(--c) 12%, #1f2937); }
    .dark .hp-chip:hover { background: color-mix(in srgb, var(--c) 22%, #1f2937); }
    .hp-ico { position: relative; width: 2.1rem; height: 2.1rem; border-radius: 999px; overflow: hidden; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; background: #fff; flex-shrink: 0; }
    .dark .hp-ico { background: #111827; }
    .hp-ico img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .hp-ico:has(img) > span { visibility: hidden; }
    .hp-name { font-size: .8rem; font-weight: 700; color: #0f172a; white-space: nowrap; }
    .dark .hp-name { color: #f3f4f6; }
    .hp-count { font-size: .65rem; font-weight: 800; padding: .1rem .4rem; border-radius: 999px; color: #fff; background: color-mix(in srgb, var(--c) 55%, #0f172a); }

    @media (prefers-reduced-motion: reduce) {
        .hk-anim .hk-item { opacity: 1; transform: none; }
        .hk *, .hk *::before, .hk *::after { animation: none !important; transition: none !important; }
    }
</style>
@endpush
<script>
(function () {
    // reveal the cards one after another once the section scrolls into view; a section that is
    // already on screen when the page opens is left as it is (no hide-then-show flicker)
    var sec = document.currentScript && document.currentScript.previousElementSibling && document.currentScript.previousElementSibling.previousElementSibling;
    if (!sec || !sec.hasAttribute('data-hk-anim') || !('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    // "is it on screen already?" is asked through an observer rather than getBoundingClientRect(),
    // which would force the browser to lay out the half-parsed page right here (a forced reflow).
    // Hiding the cards only once that answer is "no" means nothing visible ever flickers.
    var check = new IntersectionObserver(function (e) {
        check.disconnect();
        if (e[0].isIntersecting) return;
        sec.classList.add('hk-anim');
        io.observe(sec);
    });
    var io = new IntersectionObserver(function (e) {
        if (!e[0].isIntersecting) return;
        sec.classList.add('hk-in');
        io.disconnect();
        // after the entrance, hover effects respond at once (no leftover per-card delay)
        setTimeout(function () { sec.classList.add('hk-done'); }, 1400);
    }, { rootMargin: '0px 0px -12% 0px' });
    check.observe(sec);
})();
</script>
