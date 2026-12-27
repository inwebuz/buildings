import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { SplitText } from 'gsap/SplitText';
import Lenis from 'lenis';
import { setupLeadForms } from './lead-form.js';

gsap.registerPlugin(ScrollTrigger, SplitText);

const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
let lenis = null;

if (!calm) {
    lenis = new Lenis({ autoRaf: false, anchors: true });
    lenis.on('scroll', ScrollTrigger.update);
    gsap.ticker.add((time) => lenis.raf(time * 1000));
    gsap.ticker.lagSmoothing(0);

    document.fonts.ready.then(() => document.querySelectorAll('[data-split]').forEach((title) => {
        SplitText.create(title, {
            type: 'lines', mask: 'lines', linesClass: 'split-line', autoSplit: true,
            onSplit: (self) => gsap.from(self.lines, {
                yPercent: 105, duration: 1, stagger: 0.09, ease: 'power4.out',
                scrollTrigger: { trigger: title, start: 'top 88%', once: true },
            }),
        });
    }));
}

// The header leaves on the way down and returns on the way up.
const header = document.querySelector('[data-header]');
let last = scrollY;
const updateHeader = () => {
    const away = scrollY > 120 && scrollY > last;
    if (Math.abs(scrollY - last) > 4 || scrollY < 10) {
        header.classList.toggle('is-away', away && !header.contains(document.activeElement));
        last = scrollY;
    }
    header.classList.toggle('is-solid', scrollY > 40);
    document.documentElement.style.setProperty('--header', header.classList.contains('is-away') ? '0px' : `${header.offsetHeight}px`);
};
addEventListener('scroll', updateHeader, { passive: true });
updateHeader();

const menu = document.querySelector('[data-menu]');
menu.addEventListener('click', (event) => event.target.closest('a') && menu.removeAttribute('open'));
addEventListener('keydown', (event) => event.key === 'Escape' && menu.removeAttribute('open'));
addEventListener('click', (event) => !menu.contains(event.target) && menu.removeAttribute('open'));

setupLeadForms({ onOpen: () => lenis?.stop(), onClose: () => lenis?.start() });
