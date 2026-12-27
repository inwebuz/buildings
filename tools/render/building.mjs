// Turns marked floor plans of a project into facades for Blender: walls with windows for every plan, and the places of the blocks.
// Usage: node building.mjs project.json scene.json
import { readFileSync, writeFileSync } from 'node:fs';
import { bounds, exteriorWalls, facadeWindows } from '../../resources/js/building/geometry.js';

const [source, target] = process.argv.slice(2);
const { plans, blocks } = JSON.parse(readFileSync(source, 'utf8'));

const facade = (plan) => {
    const side = (wall, kind, windows) => ({
        kind, start: wall.start, direction: wall.direction, normal: wall.normal, length: wall.length,
        windows: windows.map(({ along, bay, width, balcony }) => ({ along, bay, width, balcony: Boolean(balcony) })).sort((a, b) => a.along - b.along),
    });
    const units = plan.units.flatMap((unit) => {
        // Every call makes its own wall objects, so windows are matched by the start of their wall.
        const windows = facadeWindows(unit, plan.outline, unit.windows ? 3.1 : 3.6);

        return exteriorWalls(unit.polygon, plan.outline)
            .map((wall) => side(wall, unit.windows ? 'unit' : 'open', windows.filter((item) => item.wall.start === wall.start)));
    });
    const common = plan.common.flatMap((shape) => exteriorWalls(shape.polygon, plan.outline)
        .map((wall) => side(wall, 'common', wall.length > 1.8 ? [{ along: wall.length / 2, bay: wall.length, width: Math.min(1.8, wall.length - 0.8) }] : [])));

    return { outline: plan.outline, common: plan.common.map(({ polygon }) => polygon), sides: [...units, ...common] };
};

writeFileSync(target, JSON.stringify({
    plans: Object.fromEntries(Object.entries(plans).map(([id, plan]) => [id, facade(plan)])),
    blocks: blocks.filter(({ floors }) => floors.some(({ number }) => number > 0)).map((block) => {
        const floors = block.floors.filter(({ number }) => number > 0).sort((a, b) => a.number - b.number);
        const box = bounds(plans[block.floors[0].plan].outline);

        return { id: block.id, position: block.position, rotation: block.rotation, height: block.floorHeight, floors, offset: [-(box.minX + box.maxX) / 2, -(box.minY + box.maxY) / 2] };
    }),
}));
