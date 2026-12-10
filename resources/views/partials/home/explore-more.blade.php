{{-- Home → the product sections beyond the first few (HomeController $moreSections), as one
     compact row of links instead of a full shelf each: the home page stays short, every
     category is still one tap away. --}}
@if($moreSections->isNotEmpty())
<section style="contain-intrinsic-size:auto 420px" class="cv-auto xm-wrap mx-3 md:mx-0 mt-3 md:mt-4" aria-labelledby="xm-title">
    <div class="max-w-[1200px] mx-auto px-4 py-5">
        <h2 id="xm-title" class="text-base md:text-xl font-extrabold text-gray-900 dark:text-gray-100">Explore more</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 mb-3">আরও ক্যাটাগরি দেখুন</p>
        <div class="xm-list">
            @foreach($moreSections as $m)
                <a href="{{ $m['url'] }}" class="xm-chip">
                    <span>{{ \Illuminate\Support\Str::title(mb_strtolower($m['title'])) }}</span>
                    @if($m['count'])<small>{{ number_format($m['count']) }}</small>@endif
                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.2 4.7a1 1 0 011.4 0l4.6 4.6a1 1 0 010 1.4l-4.6 4.6a1 1 0 01-1.4-1.4L11.1 10 7.2 6.1a1 1 0 010-1.4z" clip-rule="evenodd"/></svg>
                </a>
            @endforeach
        </div>
    </div>
</section>
@push('head-styles')
<style data-turbo-track="dynamic">
    .xm-wrap { background: #fff; border-radius: 1rem; box-shadow: 0 1px 2px rgba(15, 23, 42, .05); }
    @media (min-width: 768px) { .xm-wrap { border-radius: 0; box-shadow: none; } }
    .dark .xm-wrap { background: #111827; }
    .xm-list { display: flex; flex-wrap: wrap; gap: .5rem; }
    .xm-chip { display: inline-flex; align-items: center; gap: .4rem; padding: .55rem .6rem .55rem .9rem; border-radius: 999px; font-size: .85rem; font-weight: 700; text-decoration: none;
        color: rgb(var(--brand-800)); background: rgb(var(--brand-50)); box-shadow: inset 0 0 0 1px rgb(var(--brand-200)); transition: background .15s, transform .15s; }
    .xm-chip:hover { background: rgb(var(--brand-100)); transform: translateY(-1px); }
    .xm-chip small { font-size: .7rem; font-weight: 700; color: rgb(var(--brand-800)); background: #fff; padding: 0 .4rem; border-radius: 999px; }
    .xm-chip svg { width: 1rem; height: 1rem; opacity: .7; }
    .dark .xm-chip { color: rgb(var(--brand-200)); background: rgb(var(--brand-950)); box-shadow: inset 0 0 0 1px rgb(var(--brand-800)); }
    .dark .xm-chip small { background: rgb(var(--brand-900)); color: rgb(var(--brand-200)); }
</style>
@endpush
@endif
