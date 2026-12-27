import { bounds, facadeWindows, labelPoint } from './geometry.js';

const NS = 'http://www.w3.org/2000/svg';

const element = (name, attributes = {}, text = null) => {
    const node = document.createElementNS(NS, name);
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
    if (text !== null) node.textContent = text;

    return node;
};

const points = (polygon) => polygon.map((point) => point.join(',')).join(' ');

/** units: Map code -> unit with `matches` and `label`. */
export const drawPlan = (plan, units, { selected, onPick, label }) => {
    const box = bounds(plan.outline);
    const svg = element('svg', {
        viewBox: [box.minX - 0.6, box.minY - 0.6, box.maxX - box.minX + 1.2, box.maxY - box.minY + 1.2].join(' '),
        class: 'plan', role: 'group', 'aria-label': label,
    });
    plan.common.forEach((shape) => svg.append(element('polygon', { points: points(shape.polygon), class: 'plan-common' })));

    plan.units.forEach((shape) => {
        const unit = units.get(shape.code);
        const group = element('g', { class: 'plan-unit' });
        group.append(element('polygon', { points: points(shape.polygon) }));
        const [x, y] = labelPoint(shape.polygon);
        if (unit) {
            group.dataset.status = unit.status;
            group.dataset.match = unit.matches;
            Object.entries({ tabindex: 0, role: 'button', 'aria-label': unit.label, 'aria-pressed': unit.id === selected })
                .forEach(([key, value]) => group.setAttribute(key, value));
            group.append(element('text', { x, y: y - 0.1, class: 'plan-number' }, unit.number), element('text', { x, y: y + 1.15, class: 'plan-area' }, unit.area));
            group.addEventListener('click', () => onPick(unit));
            group.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                onPick(unit);
            });
        }
        svg.append(group);
        facadeWindows(shape, plan.outline).forEach(({ wall, along, width }) => {
            const at = (distance) => [wall.start[0] + wall.direction[0] * distance, wall.start[1] + wall.direction[1] * distance];
            const [from, to] = [at(along - width / 2), at(along + width / 2)];
            svg.append(element('line', { x1: from[0], y1: from[1], x2: to[0], y2: to[1], class: 'plan-window' }));
        });
    });

    return svg;
};
