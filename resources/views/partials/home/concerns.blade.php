{{-- Home → "Shop by concern": shoppers think in problems ("my skin is dry", "hair fall"), not
     in our category tree. Each card is a ready search (checked against the live catalogue: every
     one returns products) or a category. English + Bangla on every card. Pure CSS, no images. --}}
@php
    $concerns = [
        ['🧴', 'Acne & Pimples', 'ব্রণ ও পিম্পল', route('shop.index', ['search' => 'acne']), '#ef4444'],
        ['💧', 'Dry Skin', 'শুষ্ক ত্বক', route('shop.index', ['search' => 'moisturizer']), '#0ea5e9'],
        ['✨', 'Dark Spots', 'কালো দাগ', route('shop.index', ['search' => 'brightening']), '#a855f7'],
        ['☀️', 'Sun Protection', 'রোদ থেকে সুরক্ষা', route('shop.index', ['search' => 'sunscreen']), '#f59e0b'],
        ['💇', 'Hair Fall', 'চুল পড়া', route('shop.index', ['search' => 'hair fall']), '#14b8a6'],
        ['🦴', 'Joint Pain', 'জয়েন্টে ব্যথা', route('shop.index', ['search' => 'joint']), '#64748b'],
        ['🛡️', 'Immunity', 'রোগ প্রতিরোধ', route('shop.index', ['search' => 'immune']), '#22c55e'],
        ['😴', 'Better Sleep', 'ভালো ঘুম', route('shop.index', ['search' => 'melatonin']), '#6366f1'],
        ['🍼', "Baby's First Food", 'শিশুর প্রথম খাবার', route('shop.index', ['search' => 'baby food']), '#ec4899'],
        ['🩸', 'Diabetes Care', 'ডায়াবেটিস কেয়ার', route('shop.index', ['search' => 'diabetes']), '#f43f5e'],
    ];
@endphp
<section style="contain-intrinsic-size:auto 340px" class="cv-auto hc-wrap mx-3 md:mx-0 mt-3 md:mt-4" aria-labelledby="hc-title">
    <div class="max-w-[1200px] mx-auto px-4 py-5">
        <div class="flex items-end justify-between gap-3 mb-3">
            <div>
                <h2 id="hc-title" class="text-lg md:text-2xl font-extrabold text-gray-900 dark:text-gray-100">Shop by concern</h2>
                <p class="hc-bn">আপনার সমস্যা বেছে নিন — সঠিক পণ্য খুঁজে দেব</p>
            </div>
        </div>
        <div class="hc-grid">
            @foreach($concerns as [$icon, $label, $bn, $url, $color])
                <a href="{{ $url }}" class="hc-card" style="--c: {{ $color }}">
                    <span class="hc-ico" aria-hidden="true">{{ $icon }}</span>
                    <span class="hc-txt"><b>{{ $label }}</b><small>{{ $bn }}</small></span>
                </a>
            @endforeach
        </div>
    </div>
</section>
@push('head-styles')
<style data-turbo-track="dynamic">
    .hc-wrap { background: #fff; border-radius: 1rem; box-shadow: 0 1px 2px rgba(15, 23, 42, .05); }
    @media (min-width: 768px) { .hc-wrap { border-radius: 0; box-shadow: none; } }
    .dark .hc-wrap { background: #111827; }
    .hc-bn { font-size: .8rem; color: #6b7280; margin-top: .15rem; }
    .hc-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .55rem; }
    @media (min-width: 640px) { .hc-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (min-width: 1024px) { .hc-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .75rem; } }
    .hc-card { display: flex; align-items: center; gap: .6rem; padding: .65rem .7rem; border-radius: .95rem; text-decoration: none;
        background: color-mix(in srgb, var(--c) 7%, #fff); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 18%, transparent); transition: transform .15s, box-shadow .15s; }
    .hc-card:hover { transform: translateY(-2px); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 40%, transparent), 0 8px 18px -10px var(--c); }
    .hc-card:active { transform: scale(.97); }
    .hc-ico { width: 2.4rem; height: 2.4rem; flex-shrink: 0; border-radius: .75rem; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; background: #fff; box-shadow: 0 2px 6px -2px color-mix(in srgb, var(--c) 45%, transparent); }
    .hc-txt { min-width: 0; display: flex; flex-direction: column; line-height: 1.2; }
    .hc-txt b { font-size: .84rem; font-weight: 800; color: #0f172a; line-height: 1.15; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .hc-txt small { font-size: .74rem; color: #475569; margin-top: .1rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .dark .hc-card { background: color-mix(in srgb, var(--c) 12%, #111827); }
    .dark .hc-ico { background: #1f2937; } .dark .hc-txt b { color: #f3f4f6; } .dark .hc-txt small, .dark .hc-bn { color: #9ca3af; }
</style>
@endpush
