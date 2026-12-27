import assert from 'node:assert/strict';
import { test } from 'node:test';
import { facadeWindows, matchShapes } from '../../resources/js/building/geometry.js';
import { furnish } from '../../resources/js/building/furniture.js';
import { solidParts, wallPieces } from '../../resources/js/building/walls.js';

const rect = (x1, y1, x2, y2) => [[x1, y1], [x2, y1], [x2, y2], [x1, y2]];
const unit = rect(0, 0, 7, 6);
const outline = rect(0, 0, 20, 12);
const rooms = [{ kind: 'bedroom', polygon: rect(0, 0, 4, 4) }, { kind: 'kitchen', polygon: rect(4, 0, 7, 4) }, { kind: 'hall', polygon: rect(0, 4, 7, 6) }];
const openings = [
    { type: 'window', line: [[1, 0], [2.5, 0]] }, { type: 'balcony', line: [[4.8, 0], [6, 0]] },
    { type: 'door', line: [[2.8, 4], [3.6, 4]] }, { type: 'door', line: [[4.3, 4], [5.1, 4]] }, { type: 'entrance', line: [[7, 4.6], [7, 5.5]] },
];
const total = (pieces) => pieces.reduce((sum, { line: [a, b] }) => sum + Math.hypot(b[0] - a[0], b[1] - a[1]), 0);

test('shared walls are built once', () => {
    const pieces = wallPieces(rooms.map(({ polygon }) => polygon), unit, outline);
    // Contour 26 m, one wall 7 m and one wall 4 m.
    assert.ok(Math.abs(total(pieces) - 37) < 0.01);
    const at = (x, y) => pieces.find(({ line }) => line.every((point) => Math.abs(point[0] - x) <= 4 && (y === null || Math.abs(point[1] - y) < 0.01)));
    assert.equal(at(2, 0).thickness, 0.36);
    assert.equal(at(2, 4).thickness, 0.12);
    assert.equal(at(4, 6).thickness, 0.22);
});

test('windows and doors are cut out of walls, whichever way the wall is drawn', () => {
    for (const line of [[[0, 4], [4, 4]], [[4, 4], [0, 4]]]) {
        const parts = solidParts({ line, thickness: 0.12 }, openings);
        assert.equal(parts.length, 2);
        assert.ok(Math.abs(parts.reduce((sum, { size }) => sum + size, 0) - (4.12 - 0.8)) < 0.01);
    }
    assert.equal(solidParts({ line: [[0, 0], [0, 4]], thickness: 0.36 }, openings).length, 1);
});

test('furniture stays inside the room and leaves doors free', () => {
    for (const room of rooms) {
        const pieces = furnish(room, openings, unit, outline);
        assert.ok(pieces.length > 0, room.kind);
        const xs = room.polygon.map(([x]) => x);
        const ys = room.polygon.map(([, y]) => y);
        for (const { name, center, direction, along, deep } of pieces) {
            const half = [0, 1].map((i) => (Math.abs(direction[i]) * along + Math.abs(direction[1 - i]) * deep) / 2);
            assert.ok(center[0] - half[0] >= Math.min(...xs) && center[0] + half[0] <= Math.max(...xs), `${room.kind} ${name}`);
            assert.ok(center[1] - half[1] >= Math.min(...ys) && center[1] + half[1] <= Math.max(...ys), `${room.kind} ${name}`);
            for (const { type, line } of openings.filter((opening) => opening.type !== 'window')) {
                const door = [(line[0][0] + line[1][0]) / 2, (line[0][1] + line[1][1]) / 2];
                assert.ok(Math.abs(door[0] - center[0]) >= half[0] || Math.abs(door[1] - center[1]) >= half[1] + 0.3, `${name} blocks ${type}`);
            }
        }
    }
    assert.ok(furnish(rooms[0], openings, unit, outline).some(({ name }) => name === 'bed'));
});

test('a tiny or unknown room gets nothing instead of an error', () => {
    assert.deepEqual(furnish({ kind: 'bedroom', polygon: rect(0, 0, 0.8, 0.8) }, [], unit, outline), []);
    assert.deepEqual(furnish({ kind: 'other', polygon: rect(0, 0, 4, 4) }, [], unit, outline), []);
});

test('marked windows stand exactly where they are drawn', () => {
    const windows = [{ line: [[1, 0], [2.5, 0]], balcony: false }];
    const [found, ...rest] = facadeWindows({ polygon: unit, windows }, outline);
    assert.equal(rest.length, 0);
    assert.ok(Math.abs(found.width - 1.5) < 0.001);
    assert.ok(Math.abs(found.wall.start[0] + found.wall.direction[0] * found.along - 1.75) < 0.001);
    assert.ok(facadeWindows({ polygon: unit }, outline).length > 1);
});

test('a mirrored or turned shape is recognised, a different one is not', () => {
    const corner = [[0, 0], [4, 0], [4, 2], [2, 2], [2, 6], [0, 6]];
    const mirrored = corner.map(([x, y]) => [20 - x, y + 3]);
    const found = matchShapes(corner, mirrored);
    assert.equal(found.mirrored, true);
    assert.deepEqual(found.move([1, 5]), [19, 8]);
    const turned = matchShapes(corner, corner.map(([x, y]) => [10 - y, x]));
    assert.equal(turned.mirrored, false);
    assert.deepEqual(turned.move([1, 5]), [5, 1]);
    assert.equal(matchShapes(corner, corner.map(([x, y]) => [x * 1.1, y])), null);
    assert.equal(matchShapes(corner, rect(0, 0, 4, 6)), null);
});
