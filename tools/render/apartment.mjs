// Turns the marked plan of an apartment into walls, openings and furniture places for Blender.
// Usage: node apartment.mjs shape.json scene.json
import { readFileSync, writeFileSync } from 'node:fs';
import { bounds, contains, distanceToSegment, edges, labelPoint } from '../../resources/js/building/geometry.js';
import { furnish } from '../../resources/js/building/furniture.js';
import { axis, solidParts, wallKind, wallPieces, wallThickness } from '../../resources/js/building/walls.js';

const [source, target] = process.argv.slice(2);
const { polygon, outline, rooms, openings } = JSON.parse(readFileSync(source, 'utf8'));

const pieces = wallPieces(rooms.map((room) => room.polygon), polygon, outline).map((piece) => ({ ...piece, ...axis(piece.line) }));

/**
 * How far a wall goes past its end point. Walls must touch without overlapping: faces that share a place turn black in a render.
 * A wall that goes on stays as it is; at a corner the thicker wall covers the corner and the other one stops at its side.
 */
const reach = (piece, end) => {
    const corner = piece.line[end];
    const others = pieces.filter((other) => other !== piece && other.line.some((point) => Math.hypot(point[0] - corner[0], point[1] - corner[1]) < 0.02));
    const isParallel = (first, second) => Math.abs(first.direction[0] * second.direction[1] - first.direction[1] * second.direction[0]) < 0.05;
    if (others.some((other) => isParallel(piece, other) && other.thickness >= piece.thickness)) return 0;
    const crossing = others.filter((other) => !isParallel(piece, other));
    if (!crossing.length) return piece.thickness / 2;
    const rank = (item) => item.thickness * 1000 - pieces.indexOf(item) * 0.001;
    const first = crossing.reduce((best, item) => (rank(item) > rank(best) ? item : best));

    return rank(first) > rank(piece) ? -first.thickness / 2 : first.thickness / 2;
};

const walls = pieces.flatMap((piece) => {
    const { direction, length, thickness } = piece;

    return solidParts(piece, openings).flatMap(({ middle, size }) => {
        let [from, to] = [middle - size / 2, middle + size / 2];
        if (from < 0.001) from = -reach(piece, 0);
        if (to > length - 0.001) to = length + reach(piece, 1);
        if (to - from < 0.005) return [];

        return [{ center: [0, 1].map((i) => piece.line[0][i] + direction[i] * (from + to) / 2), direction, size: to - from, thickness, kind: wallKind(piece.line, polygon, outline) }];
    });
});

/** The side of a window that looks at the street. */
const outward = (center, direction) => {
    const normal = [-direction[1], direction[0]];

    return contains(polygon, [0, 1].map((i) => center[i] + normal[i] * 0.3)) ? normal.map((value) => -value) : normal;
};

/** Wall surfaces of a room with the places of windows and doors: skirting, tiles and curtains follow them. */
const surfaces = (shape) => {
    const sides = edges(shape).map((line) => {
        const { direction, length, along } = axis(line);
        let normal = [-direction[1], direction[0]];
        if (!contains(shape, [0, 1].map((i) => (line[0][i] + line[1][i]) / 2 + normal[i] * 0.05))) normal = normal.map((value) => -value);

        return { line, direction, length, along, normal, half: wallThickness(line, polygon, outline) / 2 };
    });

    return sides.map(({ line, direction, length, along, normal, half }, index) => {
        const previous = sides.at(index - 1);
        const next = sides[(index + 1) % sides.length];
        const gaps = openings.map((opening, number) => ({ opening, number }))
            .filter(({ opening }) => opening.line.every((point) => distanceToSegment(point, line) < 0.06))
            .map(({ opening, number }) => ({ number, type: opening.type, span: opening.line.map(along).sort((a, b) => a - b) }))
            .sort((a, b) => a.span[0] - b.span[0]);
        // An inner corner ends at the neighbouring wall, an outer corner goes around it.
        const from = previous.half * Math.sign(previous.normal[0] * direction[0] + previous.normal[1] * direction[1]);
        const to = length + next.half * Math.sign(next.normal[0] * direction[0] + next.normal[1] * direction[1]);
        const stops = [from, ...gaps.flatMap(({ span }) => span), to];
        const parts = [];
        for (let i = 0; i < stops.length; i += 2) if (stops[i + 1] - stops[i] > 0.01) parts.push([stops[i], stops[i + 1]]);

        return { origin: [0, 1].map((i) => line[0][i] + normal[i] * half), direction, normal, parts, gaps };
    });
};

const result = {
    polygon,
    box: bounds(polygon),
    walls,
    rooms: rooms.map(({ kind, polygon: shape }) => ({
        kind, polygon: shape, label: labelPoint(shape), surfaces: surfaces(shape),
        furniture: furnish({ kind, polygon: shape }, openings, polygon, outline),
    })),
    openings: openings.map(({ type, line, swing }) => {
        const { direction, length } = axis(line);
        const center = [0, 1].map((i) => (line[0][i] + line[1][i]) / 2);

        return {
            type, line, swing, center, direction, length,
            thickness: wallThickness(line, polygon, outline), kind: wallKind(line, polygon, outline), outward: outward(center, direction),
        };
    }),
};
writeFileSync(target, JSON.stringify(result));
