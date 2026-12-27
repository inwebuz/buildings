// Plan geometry in metres: x goes right, y goes down.

export const edges = (polygon) => polygon.map((point, index) => [point, polygon[(index + 1) % polygon.length]]);

export const bounds = (polygon) => {
    const xs = polygon.map(([x]) => x);
    const ys = polygon.map(([, y]) => y);

    return { minX: Math.min(...xs), maxX: Math.max(...xs), minY: Math.min(...ys), maxY: Math.max(...ys) };
};

export const area = (polygon) => Math.abs(edges(polygon).reduce((sum, [a, b]) => sum + a[0] * b[1] - b[0] * a[1], 0)) / 2;

const spans = (polygon, y) => {
    const xs = edges(polygon)
        .filter(([a, b]) => a[1] > y !== b[1] > y)
        .map(([a, b]) => a[0] + ((y - a[1]) * (b[0] - a[0])) / (b[1] - a[1]))
        .sort((a, b) => a - b);
    const result = [];
    for (let i = 0; i + 1 < xs.length; i += 2) result.push([xs[i], xs[i + 1]]);

    return result;
};

/** A point well inside the shape, also for L-shaped rooms where the centroid may fall outside. */
export const labelPoint = (polygon) => {
    const ys = [...new Set(polygon.map(([, y]) => y))].sort((a, b) => a - b);
    let best = { score: -1, point: polygon[0] };
    for (let i = 1; i < ys.length; i++) {
        const y = (ys[i - 1] + ys[i]) / 2;
        for (const [from, to] of spans(polygon, y)) {
            const score = Math.min(to - from, 8) * Math.min(ys[i] - ys[i - 1], 8);
            if (score > best.score) best = { score, point: [(from + to) / 2, y] };
        }
    }

    return best.point;
};

export const distanceToSegment = ([x, y], [a, b]) => {
    const dx = b[0] - a[0];
    const dy = b[1] - a[1];
    const length = dx * dx + dy * dy || 1;
    const t = Math.max(0, Math.min(1, ((x - a[0]) * dx + (y - a[1]) * dy) / length));

    return Math.hypot(x - a[0] - t * dx, y - a[1] - t * dy);
};

export const contains = (polygon, [x, y]) => spans(polygon, y).some(([from, to]) => x > from && x < to);

/** Walls of the shape that lie on the building's outline, with the normal pointing outside. */
export const exteriorWalls = (polygon, outline) => {
    const outer = edges(outline);

    return edges(polygon)
        .filter(([a, b]) => outer.some((edge) => distanceToSegment(a, edge) < 0.05 && distanceToSegment(b, edge) < 0.05))
        .map(([a, b]) => {
            const length = Math.hypot(b[0] - a[0], b[1] - a[1]);
            const direction = [(b[0] - a[0]) / length, (b[1] - a[1]) / length];
            let normal = [direction[1], -direction[0]];
            const middle = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
            if (contains(polygon, [middle[0] + normal[0] * 0.1, middle[1] + normal[1] * 0.1])) normal = normal.map((value) => -value);

            return { start: a, direction, normal, length };
        });
};

/**
 * Windows along the outer walls: `along` is the middle of a window, `bay` is the width of the wall around it.
 * Marked rooms give the exact places, otherwise windows are spread evenly.
 */
export const facadeWindows = (unit, outline, step = 3.1) => {
    const walls = exteriorWalls(unit.polygon, outline);
    if (unit.windows) {
        return unit.windows.flatMap(({ line: [a, b], balcony }) => {
            const middle = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
            const wall = walls.find(({ start, direction, length }) => distanceToSegment(middle, [start, [start[0] + direction[0] * length, start[1] + direction[1] * length]]) < 0.1);
            if (!wall) return [];
            const width = Math.hypot(b[0] - a[0], b[1] - a[1]);
            const along = (middle[0] - wall.start[0]) * wall.direction[0] + (middle[1] - wall.start[1]) * wall.direction[1];

            return [{ wall, along, bay: width + 0.9, width, balcony }];
        });
    }

    const wide = walls.filter((wall) => wall.length > 1.8);
    const longest = Math.max(0, ...wide.map((wall) => wall.length));

    return wide.flatMap((wall) => {
        const count = Math.max(1, Math.round(wall.length / step));
        const bay = wall.length / count;

        return Array.from({ length: count }, (_, index) => {
            const balcony = wall.length === longest && index === (count > 2 ? 1 : 0) && wall.length > 4;

            return { wall, along: bay * (index + 0.5), bay, width: Math.min(balcony ? 2.4 : 1.7, bay - 0.6), balcony };
        });
    });
};

export const MIRROR = { sideways: [-1, 0, 0, 1], upright: [1, 0, 0, -1] };
const TURNS = [[1, 0, 0, 1], MIRROR.sideways, MIRROR.upright, [-1, 0, 0, -1], [0, 1, 1, 0], [0, -1, 1, 0], [0, 1, -1, 0], [0, -1, -1, 0]];

/**
 * The move that puts one shape exactly over another: a shift, a turn by 90 degrees, a mirror or a mix of them.
 * Returns { move, mirrored } or null when the shapes differ.
 */
export const matchShapes = (from, to, turns = TURNS) => {
    if (from.length !== to.length) return null;
    const target = bounds(to);
    for (const [a, b, c, d] of turns) {
        const turn = ([x, y]) => [a * x + b * y, c * x + d * y];
        const box = bounds(from.map(turn));
        const move = (point) => {
            const [x, y] = turn(point);

            return [x - box.minX + target.minX, y - box.minY + target.minY].map((value) => Math.round(value * 1000) / 1000);
        };
        if (from.map(move).every((point) => to.some((corner) => Math.hypot(corner[0] - point[0], corner[1] - point[1]) < 0.03))) {
            return { move, mirrored: a * d - b * c < 0 };
        }
    }

    return null;
};
