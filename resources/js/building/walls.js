// Turns room outlines into walls. Metres, x goes right, y goes down. No three.js here, so it can be tested in Node.
import { distanceToSegment, edges } from './geometry.js';

const NEAR = 0.05;
const THICKNESS = { outer: 0.36, party: 0.22, inner: 0.12 };

const lengthOf = ([a, b]) => Math.hypot(b[0] - a[0], b[1] - a[1]);
const middleOf = ([a, b]) => [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
const onEdge = (point, polygon) => edges(polygon).some((edge) => distanceToSegment(point, edge) < NEAR);

/** Unit vector along the line, its length, and how far along it a point lies. */
export const axis = ([a, b]) => {
    const length = lengthOf([a, b]);
    const direction = [(b[0] - a[0]) / length, (b[1] - a[1]) / length];

    return { length, direction, along: ([x, y]) => (x - a[0]) * direction[0] + (y - a[1]) * direction[1] };
};

/** Outer walls belong to the building, party walls separate the unit from neighbours and the corridor. */
export const wallKind = (line, unit, outline) => {
    const middle = middleOf(line);
    if (onEdge(middle, outline)) return 'outer';

    return onEdge(middle, unit) ? 'party' : 'inner';
};

export const wallThickness = (line, unit, outline) => THICKNESS[wallKind(line, unit, outline)];

/** Wall pieces without duplicates: a wall between two rooms is listed once and is cut where another wall meets it. */
export const wallPieces = (rooms, unit, outline) => {
    const lines = [unit, ...rooms].flatMap(edges);
    const corners = lines.map(([a]) => a);
    const pieces = new Map();
    for (const line of lines) {
        const { length, along } = axis(line);
        const cuts = corners.filter((corner) => distanceToSegment(corner, line) < 0.01).map(along)
            .filter((value) => value > 0.01 && value < length - 0.01);
        const stops = [0, ...cuts, length].sort((a, b) => a - b).filter((value, index, all) => index === 0 || value - all[index - 1] > 0.01);
        const at = (value) => [0, 1].map((i) => line[0][i] + ((line[1][i] - line[0][i]) * value) / length);
        for (let i = 1; i < stops.length; i++) {
            const piece = [at(stops[i - 1]), at(stops[i])];
            const key = piece.map((point) => point.map((value) => Math.round(value * 50) || 0).join()).sort().join('|');
            if (!pieces.has(key)) pieces.set(key, { line: piece, thickness: wallThickness(piece, unit, outline) });
        }
    }

    return [...pieces.values()];
};

/** Solid parts of a wall piece that stay after windows and doors are cut out. */
export const solidParts = ({ line, thickness }, openings) => {
    const { length, direction, along } = axis(line);
    const gaps = openings
        .filter((opening) => opening.line.every((point) => Math.abs((point[0] - line[0][0]) * direction[1] - (point[1] - line[0][1]) * direction[0]) < NEAR))
        .map((opening) => opening.line.map(along).sort((a, b) => a - b))
        .filter(([from, to]) => to > 0.01 && from < length - 0.01)
        .sort((a, b) => a[0] - b[0]);
    const parts = [];
    // Ends reach into the neighbouring wall, so that corners have no notches.
    let from = -thickness / 2;
    for (const gap of gaps) {
        if (gap[0] > from + 0.01) parts.push([from, gap[0]]);
        from = Math.max(from, gap[1]);
    }
    if (length + thickness / 2 > from + 0.01 && from < length) parts.push([from, length + thickness / 2]);

    return parts.map(([start, end]) => ({ middle: (start + end) / 2, size: end - start }));
};
