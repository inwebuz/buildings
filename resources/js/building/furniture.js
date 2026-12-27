// Finds places for simple furniture so that it stands along the walls and never blocks a door. Sizes are in metres.
import { contains, distanceToSegment, edges } from './geometry.js';
import { axis, wallThickness } from './walls.js';

// `along` runs along the wall, `deep` is the distance from the wall into the room. `tall` pieces do not cover windows.
// `spot` is where on the wall a piece prefers to be; `facing` puts it opposite the named piece.
const SETS = {
    living: [
        { name: 'sofa', along: [2.3, 1.9, 1.6], deep: 0.95, spot: 'middle', free: 0.5 },
        { name: 'tv', along: [1.8, 1.4], deep: 0.4, facing: 'sofa' },
        { name: 'shelf', along: [1.6, 1, 0.8], deep: 0.4, spot: 'corner', tall: true },
    ],
    bedroom: [
        { name: 'bed', along: [1.6, 1.4], deep: 2.1, spot: 'middle', free: 0.1 },
        { name: 'wardrobe', along: [2.2, 1.6, 1.2, 0.9], deep: 0.6, spot: 'corner', tall: true },
    ],
    kids: [
        { name: 'bed', along: [0.9], deep: 2.0, spot: 'corner' },
        { name: 'desk', along: [1.2, 1], deep: 0.6, spot: 'window' },
        { name: 'wardrobe', along: [1.4, 1, 0.8], deep: 0.6, spot: 'corner', tall: true },
    ],
    kitchen: [
        { name: 'counter', along: [3.2, 2.8, 2.4, 2, 1.8], deep: 0.6, spot: 'corner', tall: true },
        { name: 'dining', along: [1.3, 1.1, 0.8], deep: 0.8, spot: 'far' },
    ],
    bath: [
        { name: 'tub', along: [1.7, 1.5], deep: 0.75, spot: 'corner' },
        { name: 'sink', along: [0.6], deep: 0.45, spot: 'middle' },
        { name: 'toilet', along: [0.4], deep: 0.65, spot: 'corner' },
        { name: 'washer', along: [0.6], deep: 0.6, spot: 'corner' },
    ],
    toilet: [
        { name: 'toilet', along: [0.4], deep: 0.65, spot: 'middle' },
        { name: 'sink', along: [0.45], deep: 0.35, spot: 'corner' },
    ],
    hall: [{ name: 'wardrobe', along: [1.4, 1, 0.8], deep: 0.4, spot: 'corner', tall: true }],
    storage: [
        { name: 'shelf', along: [2, 1.6, 1.2, 0.9], deep: 0.45, spot: 'corner', tall: true },
        { name: 'shelf', along: [1.6, 1.2, 0.9], deep: 0.45, spot: 'corner', tall: true },
    ],
};
SETS.kitchen_living = [...SETS.kitchen, ...SETS.living];

const STEP = 0.1;

/** A rectangle by its centre, its direction along the wall and the normal into the room. */
const rectangle = (center, direction, normal, along, deep) => {
    const corner = (a, d) => [0, 1].map((i) => center[i] + direction[i] * a * along * 0.5 + normal[i] * d * deep * 0.5);

    return [corner(-1, -1), corner(1, -1), corner(1, 1), corner(-1, 1)];
};

/** Separating axis test for two rectangles. */
const overlap = (first, second) => [first, second].every((shape) => [0, 1].every((side) => {
    const normal = [shape[side + 1][1] - shape[side][1], shape[side][0] - shape[side + 1][0]];
    const [a, b] = [first, second].map((points) => points.map((point) => point[0] * normal[0] + point[1] * normal[1]));

    return Math.max(...a) > Math.min(...b) + 1e-6 && Math.max(...b) > Math.min(...a) + 1e-6;
}));

const samples = (shape) => edges(shape).flatMap(([a, b]) => {
    const count = Math.max(1, Math.ceil(Math.hypot(b[0] - a[0], b[1] - a[1]) / 0.2));

    return Array.from({ length: count }, (_, i) => [0, 1].map((k) => a[k] + ((b[k] - a[k]) * i) / count));
});

/** Space in front of a door or a window, on both sides of the wall. */
const zone = ({ line }, deep, margin = 0) => {
    const { direction, length } = axis(line);

    return rectangle([(line[0][0] + line[1][0]) / 2, (line[0][1] + line[1][1]) / 2], direction, [-direction[1], direction[0]], length + margin * 2, deep * 2);
};

/** Furniture of one room: [{ name, center, direction, normal, along, deep }]. A piece that does not fit is left out. */
export const furnish = (room, openings, unit, outline) => {
    const walls = edges(room.polygon).map((line) => {
        const { direction, length } = axis(line);
        let normal = [-direction[1], direction[0]];
        const middle = [(line[0][0] + line[1][0]) / 2 + normal[0] * 0.05, (line[0][1] + line[1][1]) / 2 + normal[1] * 0.05];
        if (!contains(room.polygon, middle)) normal = normal.map((value) => -value);

        return { line, direction, length, normal, half: wallThickness(line, unit, outline) / 2 };
    });
    const near = openings.filter(({ line }) => walls.some((wall) => line.every((point) => distanceToSegment(point, wall.line) < 0.06)));
    const doors = near.filter(({ type }) => type !== 'window' && type !== 'balcony');
    const windows = near.filter(({ type }) => type === 'window' || type === 'balcony');
    const taken = [
        ...near.filter(({ type }) => type !== 'window').map((opening) => zone(opening, opening.type === 'balcony' ? 0.8 : 0.95, 0.05)),
    ];
    const glass = windows.map((opening) => zone(opening, 0.7));
    const sills = windows.map((opening) => zone(opening, 0.3));
    const placed = [];

    for (const spec of SETS[room.kind] ?? []) {
        const target = spec.facing && placed.find(({ name }) => name === spec.facing);
        if (spec.facing && !target) continue;
        let best = null;
        for (const along of spec.along) {
            for (const wall of walls) {
                if (target && wall.normal[0] * target.normal[0] + wall.normal[1] * target.normal[1] > -0.9) continue;
                for (let at = wall.half; at <= wall.length - along; at += STEP) {
                    const middle = at + along / 2;
                    const reach = wall.half + 0.02 + spec.deep / 2;
                    const center = [0, 1].map((i) => wall.line[0][i] + wall.direction[i] * middle + wall.normal[i] * reach);
                    const shape = rectangle(center, wall.direction, wall.normal, along, spec.deep);
                    const free = spec.free ? rectangle(center, wall.direction, wall.normal, along + spec.free * 2, spec.deep) : null;
                    if (taken.some((other) => overlap(shape, other)) || (spec.tall && glass.some((other) => overlap(shape, other)))) continue;
                    if (!samples(shape).every((point) => contains(room.polygon, point) && walls.every(({ line, half }) => distanceToSegment(point, line) > half))) continue;
                    const score = rate(spec, { center, middle, wall, target, doors, windows, along }) 
                        - (free && taken.some((other) => overlap(free, other)) ? 1 : 0)
                        // Nobody puts the head of a bed or a sofa against a window when there is another wall.
                        - (spec.free && sills.some((other) => overlap(shape, other)) ? 4 : 0);
                    if (!best || score > best.score) {
                        best = { score, shape, piece: { name: spec.name, center, direction: wall.direction, normal: wall.normal, along, deep: spec.deep } };
                    }
                }
            }
            // The largest size that fits wins.
            if (best) break;
        }
        if (!best) continue;
        taken.push(best.shape);
        placed.push(best.piece);
    }

    return placed;
};

function rate(spec, { center, middle, wall, target, doors, windows, along }) {
    const distance = (openings) => Math.min(4, ...openings.map((opening) => distanceToSegment(center, opening.line)));
    if (target) return -Math.abs((center[0] - target.center[0]) * target.direction[0] + (center[1] - target.center[1]) * target.direction[1]);
    const centred = -Math.abs(middle - wall.length / 2);
    const cornered = -Math.min(middle - along / 2, wall.length - middle - along / 2);
    const place = { middle: centred, corner: cornered, window: -distance(windows) * 2, far: 0 }[spec.spot];

    return place + distance(doors) * 0.5;
}
