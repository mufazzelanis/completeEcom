{{-- Home → "100% Original" — how the shop makes sure (the checklist's three points: where it's
     bought, the import papers and batch, the seal and expiry), in English with a Bangla line.
     Plain markup and CSS; the same promise as the product page's "Verified Original" seal. --}}
@php
    $vSteps = [
        ['🏢', 'Trusted sources only', 'অনুমোদিত আমদানিকারক ও ডিস্ট্রিবিউটর', 'We buy from authorised importers and distributors — never from unknown sellers.'],
        ['📄', 'Papers & batch checked', 'আমদানির কাগজ ও ব্যাচ নম্বর যাচাই', 'Import documents and each batch number are checked before a product is listed.'],
        ['🔒', 'Sealed & in date', 'সিল করা প্যাকেট, মেয়াদ দেখে পাঠানো', 'Every order leaves sealed, with the expiry date checked — open it and see for yourself.'],
    ];
@endphp
<section style="contain-intrinsic-size:auto 380px" class="cv-auto vo-wrap mx-3 md:mx-0 mt-3 md:mt-4" aria-labelledby="vo-title">
    <div class="max-w-[1200px] mx-auto px-4 py-6 md:py-8">
        <div class="vo-head">
            <span class="vo-seal" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            </span>
            <div>
                <h2 id="vo-title" class="vo-title">100% Original — Verified</h2>
                <p class="vo-bn">আসল পণ্য, ঘরে বসে।</p>
            </div>
        </div>
        <div class="vo-grid">
            @foreach($vSteps as $i => [$ico, $title, $bn, $text])
                <div class="vo-step">
                    <span class="vo-num">{{ $i + 1 }}</span>
                    <span class="vo-ico" aria-hidden="true">{{ $ico }}</span>
                    <h3>{{ $title }}</h3>
                    <p class="vo-step-bn">{{ $bn }}</p>
                    <p class="vo-step-en">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
@push('head-styles')
<style data-turbo-track="dynamic">
    .vo-wrap { border-radius: 1rem; background: linear-gradient(135deg, rgb(var(--brand-50)), #fff 55%, rgb(var(--secondary-50, 255 241 242))); box-shadow: inset 0 0 0 1px rgb(var(--brand-100)); }
    @media (min-width: 768px) { .vo-wrap { border-radius: 0; } }
    .dark .vo-wrap { background: linear-gradient(135deg, rgb(var(--brand-950)), #111827 60%); box-shadow: inset 0 0 0 1px rgb(var(--brand-900)); }
    .vo-head { display: flex; align-items: center; gap: .8rem; margin-bottom: 1rem; }
    .vo-seal { width: 3rem; height: 3rem; flex-shrink: 0; border-radius: 999px; display: flex; align-items: center; justify-content: center; color: #fff;
        background: linear-gradient(135deg, rgb(var(--brand-500)), rgb(var(--brand-700))); box-shadow: 0 8px 18px -8px rgb(var(--brand-600)), 0 0 0 4px rgb(var(--brand-100)); }
    .vo-seal svg { width: 1.6rem; height: 1.6rem; }
    .vo-title { font-size: 1.15rem; font-weight: 900; color: #0f172a; line-height: 1.2; }
    @media (min-width: 768px) { .vo-title { font-size: 1.5rem; } }
    .vo-bn { font-size: .85rem; color: rgb(var(--brand-700)); font-weight: 600; margin-top: .15rem; }
    .vo-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: .6rem; }
    @media (min-width: 768px) { .vo-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; } }
    .vo-step { position: relative; padding: .9rem 1rem; border-radius: 1rem; background: rgba(255, 255, 255, .85); box-shadow: 0 1px 2px rgba(15, 23, 42, .05), inset 0 0 0 1px rgba(15, 23, 42, .05); }
    .vo-num { position: absolute; top: .7rem; right: .8rem; width: 1.4rem; height: 1.4rem; border-radius: 999px; font-size: .72rem; font-weight: 900; color: rgb(var(--brand-700)); background: rgb(var(--brand-100)); display: flex; align-items: center; justify-content: center; }
    .vo-ico { font-size: 1.4rem; }
    .vo-step h3 { font-size: .95rem; font-weight: 800; color: #0f172a; margin-top: .25rem; }
    .vo-step-bn { font-size: .8rem; color: rgb(var(--brand-700)); font-weight: 600; margin-top: .1rem; }
    .vo-step-en { font-size: .78rem; color: #64748b; margin-top: .3rem; line-height: 1.45; }
    .dark .vo-title, .dark .vo-step h3 { color: #f3f4f6; } .dark .vo-step { background: rgba(17, 24, 39, .7); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .06); }
    .dark .vo-bn, .dark .vo-step-bn { color: rgb(var(--brand-300)); } .dark .vo-step-en { color: #9ca3af; } .dark .vo-num { background: rgb(var(--brand-900)); color: rgb(var(--brand-200)); }
</style>
@endpush
