// Scroll reveal for the customer site (Figma "Motion spec"): elements with data-reveal fade up once
// 20% of them is in view. Children of data-reveal-group stagger by 80ms. Runs once per element.
const STAGGER_MS = 80;

function prepare(root) {
    root.querySelectorAll('[data-reveal-group]').forEach((group) => {
        [...group.children].forEach((child, i) => {
            if (!child.hasAttribute('data-reveal')) {
                child.setAttribute('data-reveal', '');
            }
            child.style.setProperty('--reveal-delay', `${i * STAGGER_MS}ms`);
        });
    });
}

let observer = null;

function observe(root = document) {
    prepare(root);
    const targets = root.querySelectorAll('[data-reveal]:not(.is-in), [data-reveal-once]:not(.is-in)');
    if (!('IntersectionObserver' in window)) {
        targets.forEach((el) => el.classList.add('is-in'));
        return;
    }
    observer ??= new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                const el = entry.target;
                el.classList.add('is-in');
                observer.unobserve(el);
                // Once shown, hand the element back to its own transitions (e.g. the vehicle card hover).
                if (el.hasAttribute('data-reveal')) {
                    const done = () => {
                        el.removeAttribute('data-reveal');
                        el.style.removeProperty('--reveal-delay');
                    };
                    el.addEventListener('transitionend', done, { once: true });
                    setTimeout(done, 1500);
                }
            }
        });
    }, { threshold: 0.2 });
    targets.forEach((el) => observer.observe(el));
}

document.documentElement.classList.add('motion');
window.__motion = true;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => observe());
} else {
    observe();
}
// Livewire swaps parts of the page (booking steps); reveal anything new without animating it twice.
document.addEventListener('livewire:navigated', () => observe());
document.addEventListener('livewire:init', () => {
    window.Livewire?.hook?.('morph.added', ({ el }) => {
        if (el instanceof Element) {
            el.querySelectorAll?.('[data-reveal]').forEach((n) => n.classList.add('is-in'));
            if (el.hasAttribute?.('data-reveal')) {
                el.classList.add('is-in');
            }
        }
    });
});
