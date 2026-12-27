// The 3D model of one apartment. The plan and the room list next to it work without it.
const root = document.querySelector('[data-apartment]');
const stage = root.querySelector('[data-stage]');
const rows = [...root.querySelectorAll('[data-room]')];
const labels = root.querySelector('[data-labels]');
const shape = JSON.parse(root.dataset.apartment);

const observer = new IntersectionObserver(([entry]) => {
    if (!entry.isIntersecting) return;
    observer.disconnect();
    start().catch((error) => {
        console.warn('3D is not available', error);
        root.classList.add('no-3d');
    });
}, { rootMargin: '400px' });
observer.observe(stage);

async function start() {
    root.classList.add('loading');
    const { ApartmentScene } = await import('./building/apartment-scene.js');
    // Without the lit model (not made yet or not loaded) a simple one is built from the plan.
    const lit = shape.render && await ApartmentScene.load(shape.render).then((parts) => ({ ...parts, ground: shape.render.ground })).catch(() => null);
    let chosen = null;
    const show = (index) => {
        scene.highlight(index);
        rows.forEach((row, position) => { row.dataset.active = position === index; });
        labels.childNodes.forEach((label, position) => { label.dataset.active = position === index; });
    };
    const choose = (index) => {
        chosen = index === chosen ? null : index;
        rows.forEach((row, position) => row.setAttribute('aria-pressed', position === chosen));
        show(chosen);
    };
    const scene = new ApartmentScene(stage, shape, { lit, onHover: (index) => show(index ?? chosen), onPick: choose });

    labels.replaceChildren(...rows.map((row) => Object.assign(document.createElement('span'), { textContent: row.dataset.room })));
    scene.onRender = () => scene.labels().forEach(({ x, y }, index) => {
        labels.children[index].style.transform = `translate(${x}px, ${y}px) translate(-50%, -50%)`;
    });
    rows.forEach((row, index) => {
        row.disabled = false;
        row.addEventListener('click', () => choose(index));
        row.addEventListener('pointerenter', (event) => event.pointerType === 'mouse' && show(index));
        row.addEventListener('pointerleave', () => show(chosen));
    });

    const top = root.querySelector('[data-top]');
    top.addEventListener('click', () => {
        const pressed = top.getAttribute('aria-pressed') !== 'true';
        top.setAttribute('aria-pressed', pressed);
        scene.setView(pressed ? 'top' : 'side');
    });
    root.querySelectorAll('[data-zoom-by]').forEach((button) => button.addEventListener('click', () => scene.zoom(Number(button.dataset.zoomBy))));
    root.classList.add('ready');
    scene.invalidate();
}
