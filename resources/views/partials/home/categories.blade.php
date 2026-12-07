{{-- Home → "Shop by Category". Replaces the row of small spinning rings, where a shopper saw a
     tiny photo and a name and had to guess what was inside. Each card now says it: a big
     picture (or a matching icon when the category has no photo), the name, how many products
     it holds, and — on wider screens — a few of its sub-categories.
     Phone: two rows that swipe sideways (twice as many categories in view as one row).
     Desktop: a 6 × 2 grid, the last card opens the full category list. --}}
@php
    $hkIcon = function (string $name): string {
        $n = mb_strtolower($name);
        foreach ([
            'baby' => '👶', 'diaper' => '👶', 'kid' => '🧒', 'food' => '🥗', 'diabet' => '🩸',
            'men' => '🧔', 'women' => '👩', 'medical' => '🩺', 'medicat' => '💊', 'eye' => '👁️',
            'hair' => '💇', 'derma' => '🧴', 'skin' => '🧴', 'supplement' => '💊', 'vitamin' => '💊',
            'personal' => '🧼', 'hand wash' => '🧼', 'fragrance' => '🌸', 'perfume' => '🌸',
            'makeup' => '💄', 'beauty' => '💅', 'rare' => '💎', 'brand' => '⭐', 'love' => '❤️',
            'pain' => '🩹', 'nasal' => '👃', 'oral' => '🦷', 'electronic' => '📱', 'fashion' => '👗',
            'book' => '📚', 'home' => '🏠', 'fitness' => '🏋️', 'sleep' => '😴', 'heart' => '❤️',
        ] as $key => $icon) {
            if (str_contains($n, $key)) {
                return $icon;
            }
        }

        return '🛍️';
    };
    $hkColors = ['#0d9488', '#f43f5e', '#f59e0b', '#8b5cf6', '#0ea5e9', '#22c55e', '#ec4899', '#6366f1', '#f97316', '#14b8a6', '#e11d48', '#a855f7'];
    $hkList = $categories->take(11);
@endphp
<section class="hk-wrap mx-3 md:mx-0 mt-3 md:mt-4" aria-labelledby="hk-title">
    <div class="max-w-[1200px] mx-auto px-4 py-5">
        <div class="flex items-end justify-between gap-3 mb-3.5">
            <div class="min-w-0">
                <h2 id="hk-title" class="text-lg md:text-2xl font-extrabold text-gray-900 dark:text-gray-100">Shop by Category</h2>
                <p class="hk-bn">ক্যাটাগরি বেছে নিন — সব পণ্য এক জায়গায়</p>
            </div>
            <a href="{{ route('categories.index') }}" class="hk-all-link">
                View all
                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
            </a>
        </div>

        <div class="hk-grid">
            @foreach($hkList as $i => $category)
                @php
                    $kids = $category->relationLoaded('children') ? $category->children : collect();
                    $count = (int) $category->products_count;
                @endphp
                <a href="{{ route('shop.category', $category->slug) }}" class="hk-card" style="--c: {{ $hkColors[$i % count($hkColors)] }}">
                    <span class="hk-media">
                        {{-- the icon sits under the photo: a photo that fails to load removes itself and the icon shows --}}
                        <span class="hk-emoji" aria-hidden="true">{{ $hkIcon($category->name) }}</span>
                        @if($category->image)
                            <img src="{{ image_thumb($category->image, 300) }}" alt="" width="300" height="300" loading="lazy" decoding="async" onerror="this.remove()">
                        @endif
                        <span class="hk-go" aria-hidden="true"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg></span>
                    </span>
                    <span class="hk-body">
                        <b class="hk-name">{{ $category->name }}</b>
                        <small class="hk-meta">
                            @if($count > 0)
                                {{ number_format($count) }} {{ $count === 1 ? 'item' : 'items' }}
                            @elseif($kids->count() > 0)
                                {{ $kids->count() }} {{ $kids->count() === 1 ? 'type' : 'types' }}
                            @else
                                Explore
                            @endif
                        </small>
                        @if($kids->count() > 0)
                            <small class="hk-kids">{{ $kids->take(2)->pluck('name')->implode(' · ') }}@if($kids->count() > 2) <em>+{{ $kids->count() - 2 }}</em>@endif</small>
                        @endif
                    </span>
                </a>
            @endforeach

            <a href="{{ route('categories.index') }}" class="hk-card hk-card--all">
                <span class="hk-media">
                    <svg width="30" height="30" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                </span>
                <span class="hk-body">
                    <b class="hk-name">All categories</b>
                    <small class="hk-meta">সব ক্যাটাগরি →</small>
                </span>
            </a>
        </div>
    </div>
</section>
<style>
    .hk-wrap { background: #fff; border-radius: 1rem; box-shadow: 0 1px 2px rgba(15, 23, 42, .05); }
    @media (min-width: 768px) { .hk-wrap { border-radius: 0; box-shadow: none; } }
    .dark .hk-wrap { background: #111827; }
    .hk-bn { font-size: .8rem; color: #6b7280; margin-top: .15rem; }
    .hk-all-link { flex-shrink: 0; display: inline-flex; align-items: center; gap: .25rem; padding: .4rem .8rem; border-radius: 999px; font-size: .78rem; font-weight: 700;
        color: rgb(var(--brand-600)); background: rgb(var(--brand-50)); box-shadow: inset 0 0 0 1px rgb(var(--brand-200)); transition: background .15s; }
    .hk-all-link:hover { background: rgb(var(--brand-100)); }
    .dark .hk-all-link { color: rgb(var(--brand-300)); background: rgb(var(--brand-600) / .15); box-shadow: inset 0 0 0 1px rgb(var(--brand-400) / .3); }

    /* phone / tablet: two rows that scroll sideways, the right edge fades to show there is more */
    .hk-grid { display: grid; grid-auto-flow: column; grid-template-rows: repeat(2, auto); grid-auto-columns: 7.4rem; gap: .6rem;
        overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; padding-bottom: .15rem; margin-right: -1rem; padding-right: 1rem;
        -webkit-mask-image: linear-gradient(to right, #000 calc(100% - 2rem), transparent); mask-image: linear-gradient(to right, #000 calc(100% - 2rem), transparent); }
    .hk-grid::-webkit-scrollbar { display: none; }
    @media (min-width: 640px) { .hk-grid { grid-auto-columns: 8.6rem; } }
    /* desktop: everything in view, 6 × 2 */
    @media (min-width: 1024px) {
        .hk-grid { grid-auto-flow: row; grid-template-rows: none; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .85rem; overflow: visible; margin-right: 0; padding-right: 0; -webkit-mask-image: none; mask-image: none; }
    }

    .hk-card { scroll-snap-align: start; display: flex; flex-direction: column; border-radius: 1rem; overflow: hidden; text-decoration: none; background: #fff;
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 16%, #e5e7eb); transition: transform .2s, box-shadow .2s; }
    .hk-card:hover { transform: translateY(-3px); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 45%, transparent), 0 14px 26px -14px var(--c); }
    .hk-card:active { transform: scale(.97); }
    .hk-card:focus-visible { outline: 2px solid rgb(var(--brand-600)); outline-offset: 2px; }
    .dark .hk-card { background: #1f2937; box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 22%, #374151); }

    .hk-media { position: relative; aspect-ratio: 5 / 4; display: flex; align-items: center; justify-content: center; overflow: hidden;
        background: radial-gradient(circle at 30% 20%, color-mix(in srgb, var(--c) 6%, #fff), color-mix(in srgb, var(--c) 16%, #fff)); }
    .dark .hk-media { background: radial-gradient(circle at 30% 20%, color-mix(in srgb, var(--c) 14%, #1f2937), color-mix(in srgb, var(--c) 26%, #111827)); }
    .hk-media img { position: absolute; inset: 7% 11%; width: 78%; height: 86%; object-fit: contain; mix-blend-mode: multiply; transition: transform .35s ease; }
    @media (min-width: 1024px) { .hk-media { aspect-ratio: 16 / 11; } .hk-emoji { font-size: 2.6rem; } }
    .hk-media:has(img) .hk-emoji { visibility: hidden; }
    .dark .hk-media img { mix-blend-mode: normal; border-radius: .6rem; }
    .hk-card:hover .hk-media img { transform: scale(1.07); }
    .hk-emoji { font-size: 2.1rem; line-height: 1; filter: drop-shadow(0 6px 8px color-mix(in srgb, var(--c) 35%, transparent)); transition: transform .3s ease; }
    .hk-card:hover .hk-emoji { transform: scale(1.12) rotate(-4deg); }
    .hk-go { position: absolute; top: .4rem; right: .4rem; width: 1.6rem; height: 1.6rem; border-radius: 999px; display: flex; align-items: center; justify-content: center;
        color: #fff; background: var(--c); opacity: 0; transform: translateX(-4px); transition: opacity .2s, transform .2s; }
    .hk-card:hover .hk-go { opacity: 1; transform: none; }
    @media (hover: none) { .hk-go { display: none; } }

    .hk-body { display: flex; flex-direction: column; gap: .1rem; padding: .5rem .6rem .6rem; min-width: 0; }
    .hk-name { font-size: .8rem; font-weight: 800; color: #0f172a; line-height: 1.2; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 1.92rem; }
    .dark .hk-name { color: #f3f4f6; }
    .hk-meta { font-size: .7rem; font-weight: 700; color: color-mix(in srgb, var(--c) 80%, #0f172a); }
    .dark .hk-meta { color: color-mix(in srgb, var(--c) 70%, #fff); }
    .hk-kids { display: none; font-size: .68rem; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hk-kids em { font-style: normal; font-weight: 700; color: #94a3b8; }
    .dark .hk-kids { color: #9ca3af; }
    @media (min-width: 640px) { .hk-kids { display: block; } .hk-name { font-size: .86rem; } }

    .hk-card--all { --c: rgb(var(--brand-600)); background: linear-gradient(150deg, rgb(var(--brand-600)), rgb(var(--brand-800, var(--brand-700)))); box-shadow: none; }
    .hk-card--all .hk-media { background: rgba(255, 255, 255, .1); color: #fff; }
    .hk-card--all .hk-name { color: #fff; }
    .hk-card--all .hk-meta { color: rgba(255, 255, 255, .8); }
    .dark .hk-card--all { background: linear-gradient(150deg, rgb(var(--brand-600)), rgb(var(--brand-700))); }
    .dark .hk-card--all .hk-media { background: rgba(255, 255, 255, .08); }

    @media (prefers-reduced-motion: reduce) { .hk-card, .hk-media img, .hk-emoji, .hk-go { transition: none; } }
</style>
