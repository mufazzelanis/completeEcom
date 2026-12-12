// Adds `.is-visible` to `.reveal` / `.reveal-group` elements the first time
// each one scrolls into view, then stops watching it — a one-shot entrance,
// not a re-triggering scroll effect. All the actual animation (timing,
// distance, stagger) lives in CSS; this file only decides *when* to flip the
// class. See layouts/app.blade.php's <style> block for the `.reveal` rules.
//
// Content is visible until html.sr-on is set. Whatever is already on screen is
// marked visible first, so only below-the-fold content is ever hidden — a reload
// or page change no longer paints the page and then blanks it to fade it back.
const root = document.documentElement;

// Turbo swaps <body> but keeps <html>: drop sr-on before the next page paints,
// so its on-screen content arrives already visible too.
document.addEventListener('turbo:before-render', () => root.classList.remove('sr-on'));

// turbo:load fires on the first load and after every Turbo page change
document.addEventListener('turbo:load', () => {
    const targets = document.querySelectorAll('.reveal:not(.is-visible), .reveal-group:not(.is-visible)');
    if (!targets.length) {
        return;
    }

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduceMotion || !('IntersectionObserver' in window)) {
        targets.forEach((el) => el.classList.add('is-visible'));
        return;
    }

    // Which ones are on screen already is asked through an observer (its first callback reports
    // every target) instead of getBoundingClientRect(), which forced a layout during page load.
    const first = new IntersectionObserver((entries) => {
        first.disconnect();
        const pending = [];
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
            } else {
                pending.push(entry.target);
            }
        });
        // the visitor may have moved to another page before this ran
        if (!targets[0].isConnected) {
            return;
        }
        root.classList.add('sr-on');
        watch(pending);
    });
    targets.forEach((el) => first.observe(el));
});

function watch(pending) {
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });

    pending.forEach((el) => observer.observe(el));
}
