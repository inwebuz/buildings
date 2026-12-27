import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

const track = document.querySelector('[data-hero]');
if (track) start(track).catch((error) => {
    // The page works without the model: the texts, the links and the drawing below stay.
    console.warn('3D is not available', error);
    track.classList.add('no-3d');
});

async function start(track) {
    const config = JSON.parse(track.dataset.config);
    const stage = track.querySelector('[data-stage]');
    const holder = track.querySelector('[data-canvas]');
    const tip = track.querySelector('[data-tip]');
    const day = track.querySelector('[data-beat=day]');
    const dusk = track.querySelector('[data-beat=dusk]');
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const load = async (url) => {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(`${url}: ${response.status}`);

        return response.json();
    };

    const [{ HeroScene }, data, units] = await Promise.all([import('./building/hero-scene.js'), load(config.sceneUrl), load(config.unitsUrl)]);
    const { loadBuildings } = await import('./building/lit.js');
    const lit = await loadBuildings(data.render, { sky: true });
    const byPlace = new Map(units.map((unit) => [`${unit.block}:${unit.floor}:${unit.code}`, unit]));
    const find = ({ block, floor, code }) => byPlace.get(`${block}:${floor}:${code}`);
    const size = (unit) => unit.area.toLocaleString(document.documentElement.lang);
    const link = (unit) => `${config.baseUrl}/blocks/${unit.block}/${unit.floor}/${unit.id}`;

    const scene = new HeroScene(holder, data, {
        statusColors: config.colors,
        lit,
        isLit: (place) => {
            const unit = find(place);

            return unit?.status === 'free' && unit.type === 'apartment';
        },
        onHover(target, position) {
            const unit = target?.code && find(target);
            tip.hidden = !unit;
            if (!unit) return;
            tip.textContent = [`${config.type[unit.type]} ${config.text.number} ${unit.number}`, `${size(unit)} ${config.text.sqm}`, unit.price ?? config.status[unit.status]].join(' · ');
            const left = Math.min(position[0] + 14, stage.clientWidth - tip.offsetWidth - 8);
            tip.style.transform = `translate(${left}px, ${Math.max(8, position[1] - 44)}px)`;
        },
        onPick(target) {
            const unit = target.code && find(target);
            // A finger on the model usually means scrolling, so only the mouse opens units here.
            if (unit && matchMedia('(hover: hover)').matches) location.href = link(unit);
        },
    });
    track.classList.add('ready');

    if (calm) {
        track.classList.add('is-calm');

        return;
    }

    gsap.set(dusk, { autoAlpha: 0 });
    gsap.timeline({ scrollTrigger: { trigger: track, start: 'top top', end: 'bottom bottom', scrub: 0.6 }, defaults: { ease: 'none' } })
        .to(day, { autoAlpha: 0, y: -60, duration: 0.18 }, 0.08)
        .to(dusk, { autoAlpha: 1, startAt: { y: 40 }, y: 0, duration: 0.16 }, 0.36)
        .to({ value: 0 }, { value: 1, duration: 0.9, onUpdate() { scene.setProgress(this.targets()[0].value); } }, 0)
        .to({}, { duration: 0.1 });

    // Nothing is drawn while the hero is out of sight.
    ScrollTrigger.create({ trigger: track, start: 'top bottom', end: 'bottom top', onToggle: ({ isActive }) => { scene.paused = !isActive; if (isActive) scene.invalidate(); } });
}
