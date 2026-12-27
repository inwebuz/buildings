"""Parts of a residential block: floors with real window openings and rooms behind the glass, the roof and the yard."""
import math
import os
import random

import bmesh
import bpy
from mathutils import Matrix, Vector, noise

from kit import ASSETS, Kit, finish, frame, glass, material, metre_uv, thin, tile_material

SLAB = 0.32
WALL = 0.3
# How far the attic wall leans inwards over its height, metres.
LEAN = 0.62


class Facade:
    def __init__(self, evening=False, light=False):
        """`light` keeps the number of polygons low enough for a phone."""
        self.light = light
        self.kit = Kit()
        self.evening = evening
        self.band = material('f_band', '#ece6da', 0.7)
        # Every next block has its own shade of pale brick.
        self.bricks = [material(f'f_brick{i}', texture='brick_wall_10', size=1.8, tint=color, keep=0.12, bump=1.2) for i, color in enumerate(('#cbb999', '#d3ccbd'))]
        self.deep_bricks = [material(f'f_deep_brick{i}', texture='brick_wall_10', size=1.8, tint=color, keep=0.12, bump=1.2) for i, color in enumerate(('#a69072', '#a89f8e'))]
        self.roofing = material('f_roofing', '#44494b', 0.42, metallic=0.35)
        self.dormer = material('f_dormer', '#2f3538', 0.45, metallic=0.3)
        self.panel = material('f_panel', '#4a5256', 0.45, metallic=0.3)
        self.pot = material('f_pot', '#8f8a80', 0.8)
        self.stone = material('f_stone', texture='concrete_tile_facade', size=2.4, tint='#8a857b', keep=0.1, bump=0.8)
        self.metal = material('f_metal', '#2a2e30', 0.4, metallic=0.3)
        self.glass = glass('f_glass', '#dfe9e8')
        self.rail = glass('f_rail', '#e6eceb')
        self.floor = material('f_floor', '#b89268', 0.6)
        self.ceiling = material('f_ceiling', '#f5f2ea', 0.9)
        self.rooms = [material(f'f_room{i}', color, 0.9) for i, color in enumerate(('#ddd5c6', '#cfd4cf', '#d9c9b4', '#e4e0d6'))]
        self.curtains = [material(f'f_curtain{i}', color, 0.95, translucent=0.35) for i, color in enumerate(('#f1ede3', '#d8cbb6', '#b9bfb8', '#e6ddcf'))]
        self.lamp = material('f_lamp', '#ffc98a', 1, emission=14 if evening else 1.2)
        self.shop = material('f_shop', '#ffe2b8', 1, emission=9 if evening else 3)
        self.gravel = material('f_gravel', texture='grey_plaster', size=3, tint='#a5a49d', keep=0.1, bump=1.5)
        self.wood = material('f_wood', texture='laminate_floor_03', size=2.4, tint='#8c6242', keep=0.7)
        self.dark = material('f_dark', '#3a4143', 0.6)

    def place(self, side, along, out=0.0):
        """Local axes at a point of a wall: y looks into the building, the outer face is y = 0."""
        point = [side['start'][i] + side['direction'][i] * along + side['normal'][i] * out for i in (0, 1)]
        return frame(point, [-value for value in side['normal']])

    def corner(self, plan, side, end):
        """1 for an outer corner of the building at this end of a wall, -1 for an inner one, 0 when the wall just goes on."""
        sign = 1 if end else -1
        point = [side['start'][i] + side['direction'][i] * side['length'] * end for i in (0, 1)]
        if not any(math.dist(point, corner) < 0.05 for corner in plan['outline']):
            return 0
        beyond = [point[i] + side['direction'][i] * 0.1 * sign - side['normal'][i] * 0.1 for i in (0, 1)]
        return -1 if contains(plan['outline'], *beyond) else 1

    def storey(self, plan, height, style, seed, tone=0):
        """`style`: ground, low and high (two storeys that share tall window frames), single or mansard."""
        kit, chance = self.kit, random.Random(seed)
        ground, brick = style == 'ground', self.bricks[tone % len(self.bricks)]
        for side in plan['sides']:
            length, sideways = side['length'], abs(side['direction'][0]) > abs(side['direction'][1])
            corners = [self.corner(plan, side, end) for end in (0, 1)]
            shop = ground and side['kind'] != 'common'
            surface = self.stone if ground else brick

            def box(look, start, end, y, bottom, deep, tall, bevel=0.0, group='shell', segments=1):
                kit.group = group
                kit.at(self.place(side, (start + end) / 2))
                return kit.box(look, 0, y + deep / 2, bottom, end - start, deep, tall, bevel=bevel, segments=segments)

            # A cornice under every second storey. It goes around the corner on one of the two walls.
            out, tall = {'ground': (0.05, SLAB), 'mansard': (0.32, 0.3), 'high': (0, 0)}.get(style, (0.08, 0.2))
            if out:
                shift = out - 0.002 if sideways else 0
                box(self.band, -shift if corners[0] else 0, length + shift if corners[1] else length, -out, 0.0, out + 0.25, tall, bevel=0.012)
            openings = []
            for window in side['windows']:
                width = window['bay'] - 0.55 if shop else window['width']
                low = SLAB + 0.02 if ground or window['balcony'] or side['kind'] == 'common' else SLAB + 0.86
                top = height - 0.28 if ground else SLAB + 2.42
                openings.append((window['along'] - width / 2, window['along'] + width / 2, low, top, window))

            if style == 'mansard':
                self.slope(side, corners, openings, height)
            else:
                at = WALL if corners[0] and sideways else 0
                stop = length - WALL if corners[1] and sideways else length
                for start, end, low, top, window in openings:
                    box(surface, at, start, 0, tall, WALL, height - tall)
                    if ground:
                        box(surface, start, end, 0, top, WALL, height - top)
                    else:
                        self.tall_frame(box, start, end, low, top, height, tall, style, surface)
                    at = end
                box(surface, at, stop, 0, tall, WALL, height - tall)
                if not openings and not ground:
                    self.relief(box, self.deep_bricks[tone % len(self.bricks)], length, tall, height, style)

            for start, end, low, top, window in openings:
                self.window(side, start, end, low, top, height, shop, chance, style == 'mansard')
                if window['balcony'] and not ground:
                    self.balcony(side, window, chance)
                if ground and side['kind'] == 'common':
                    self.porch(side, window['along'], height)

    def tall_frame(self, box, start, end, low, top, height, base, style, surface):
        """Windows of two storeys stand in one light frame, with ribbed metal between them."""
        joined_up, joined_down = style == 'low', style == 'high'
        trim, out = 0.14, 0.07

        def ribbed(bottom, tall):
            box(self.panel, start, end, 0.07, bottom, WALL - 0.07, tall)
            count = max(4, round((end - start) / 0.16))
            for i in range(count):
                x = start + (end - start) * (i + 0.5) / count
                box(self.panel, x - 0.022, x + 0.022, 0.03, bottom, 0.041, tall)

        if low > base + 0.05:
            if joined_down:
                ribbed(base, low - base)
            else:
                box(surface, start, end, 0, base, WALL, low - base)
        if joined_up:
            ribbed(top, height - top)
        else:
            box(surface, start, end, 0, top, WALL, height - top)
        bottom = base if joined_down else max(base, low - trim)
        upper = height if joined_up else top + trim
        for x in (start - trim, end):
            box(self.band, x, x + trim, -out, bottom, out + 0.1, upper - bottom)
        if not joined_down and low > base + trim:
            box(self.band, start, end, -out, low - trim, out + 0.1, trim)
        if not joined_up:
            box(self.band, start, end, -out, top, out + 0.1, trim)

    def relief(self, box, look, length, base, height, style):
        """A wall without windows keeps the rhythm of the facade: the same tall frames, filled with projecting brick."""
        count = max(1, round(length / 2.7))
        step, half, trim, out = length / count, 0.68, 0.14, 0.07
        bottom = base if style == 'high' else SLAB + 0.72
        top = height if style == 'low' else SLAB + 2.56
        for i in range(count):
            middle = step * (i + 0.5)
            for x in (middle - half - trim, middle + half):
                box(self.band, x, x + trim, -out, bottom, out + 0.01, top - bottom)
            if style != 'high':
                box(self.band, middle - half, middle + half, -out, bottom, out + 0.01, trim)
            if style != 'low':
                box(self.band, middle - half, middle + half, -out, top - trim, out + 0.01, trim)
            box(look, middle - half, middle + half, -0.008, bottom, 0.01, top - bottom)
            for k in range(5):
                x = middle + (k - 2) * 0.272
                box(look, x - 0.068, x + 0.068, -0.05, bottom, 0.051, top - bottom)

    def slope(self, side, corners, openings, height):
        """The walls of the attic: seamed metal that leans inwards, with windows standing upright in it."""
        kit, length = self.kit, side['length']
        # Local x may run against the direction of the wall.
        turn = 1 if side['normal'][1] * side['direction'][0] - side['normal'][0] * side['direction'][1] > 0 else -1

        def panel(look, start, end, bottom, top, y=0.0, deep=0.08):
            if end - start < 0.01 or top - bottom < 0.01:
                return
            kit.group = 'shell'
            place = self.place(side, (start + end) / 2)
            kit.at(place)
            item = kit.box(look, 0, y + deep / 2, bottom, end - start, deep, top - bottom, bevel=0)
            local = place.inverted() @ item.matrix_world
            back = local.inverted()
            for vertex in item.data.vertices:
                point = local @ vertex.co
                move = LEAN * point.z / height
                along = point.x * turn
                if along < 0 and start < 0.001:
                    along += corners[0] * (move + max(0, point.y))
                elif along > 0 and end > length - 0.001:
                    along -= corners[1] * (move + max(0, point.y))
                vertex.co = back @ Vector((along * turn, point.y + move, point.z))

        def field(start, end, bottom, top):
            panel(self.roofing, start, end, bottom, top)
            count = int(length / 0.42)
            for i in range(1, count):
                x = length * i / count
                # Near a hip a seam would stick out of the roof.
                spare = LEAN * top / height + 0.03
                if start + 0.02 < x < end - 0.02 and (not corners[0] or x > spare) and (not corners[1] or x < length - spare):
                    panel(self.roofing, x - 0.014, x + 0.014, bottom, top, y=-0.035, deep=0.036)

        at = 0
        for start, end, low, top, _ in openings:
            field(at, start - 0.1, 0.2, height)
            field(start - 0.1, end + 0.1, 0.2, low - 0.06)
            field(start - 0.1, end + 0.1, top + 0.1, height)
            at = end + 0.1
            kit.group = 'shell'
            kit.at(self.place(side, (start + end) / 2))
            width = end - start
            for x in (-1, 1):
                kit.box(self.dormer, x * (width / 2 + 0.05), 0.27, low - 0.06, 0.1, 0.66, top - low + 0.16, bevel=0)
            kit.box(self.dormer, 0, 0.26, top, width, 0.68, 0.1, bevel=0)
            kit.box(self.dormer, 0, 0.12, low - 0.06, width, 0.36, 0.06, bevel=0)
        field(at, length, 0.2, height)

    def window(self, side, start, end, low, top, height, shop, chance, attic=False):
        kit, width, tall = self.kit, end - start, top - low
        kit.at(self.place(side, (start + end) / 2))
        kit.group = 'shell'
        y, bar = 0.17, 0.055
        for x in (-1, 1):
            kit.box(self.metal, x * (width / 2 - bar / 2), y, low, bar, 0.07, tall, bevel=0)
        for z in (low, top - bar):
            kit.box(self.metal, 0, y, z, width - bar * 2, 0.068, bar, bevel=0)
        parts = max(2, round(width / (1.25 if shop else 0.95)))
        for i in range(1, parts):
            kit.box(self.metal, -width / 2 + width / parts * i, y, low + bar, bar, 0.066, tall - bar * 2, bevel=0)
        if shop:
            kit.box(self.metal, 0, y, top - 0.62, width - bar * 2, 0.064, bar, bevel=0)
        kit.group = 'glass'
        kit.box(self.glass, 0, y, low + 0.02, width - 0.04, 0.004, tall - 0.04, bevel=0)
        # A shallow room: enough for depth and light behind the glass.
        kit.group = 'shell'
        deep, wide = (3.0, width + 0.3) if shop else (1.9, width + 0.7)
        floor, ceiling = SLAB + 0.01, top + 0.01 if attic else height - 0.2
        # Under a leaning roof the room must not come out through it.
        wide = width if attic else wide
        back = WALL + deep
        look = self.rooms[chance.randrange(4)]
        kit.box(look, 0, back + 0.03, floor, wide, 0.05, ceiling - floor, bevel=0)
        for x in (-1, 1):
            kit.box(look, x * (wide / 2 + 0.03), WALL + 0.02 + deep / 2, floor, 0.05, deep, ceiling - floor, bevel=0)
        kit.box(self.floor, 0, WALL + deep / 2, floor - 0.05, wide, deep, 0.05, bevel=0)
        kit.box(self.ceiling, 0, WALL + deep / 2, ceiling, wide, deep, 0.05, bevel=0)
        if shop:
            for x in range(parts):
                kit.box(self.shop, -wide / 2 + wide / parts * (x + 0.5), WALL + 1.3, ceiling - 0.03, 0.12, 1.8, 0.025, bevel=0)
            for x in range(max(1, parts - 1)):
                size = chance.uniform(0.5, 1.1)
                kit.box(self.wood, -wide / 2 + wide / parts * (x + 0.8), WALL + chance.uniform(1.0, 2.2), floor, size, 0.5, chance.uniform(0.7, 1.7), bevel=0.01)
            return
        if chance.random() < (0.62 if self.evening else 0.3):
            kit.box(self.lamp, chance.uniform(-0.2, 0.2) * wide, WALL + 1.0, ceiling - 0.14, 0.4, 0.4, 0.1, bevel=0.02)
        if chance.random() < 0.6:
            kit.box(self.dark if chance.random() < 0.4 else self.wood, chance.uniform(-0.3, 0.3) * wide, back - 0.22, floor, chance.uniform(0.6, 1.1), 0.4, chance.uniform(0.8, 1.9), bevel=0.01)
        cloth = self.curtains[chance.randrange(4)]
        if chance.random() < 0.85:
            for x in (-1, 1):
                size = width * chance.choice((0.14, 0.2, 0.28, 0.42))
                kit.curtain(cloth, x * (width / 2 + 0.05), x * (width / 2 + 0.05 - size), WALL + 0.12, floor + 0.02, ceiling - 0.03, waves=max(2, round(size / 0.16)), depth=0.04, seed=chance.random() * 9, detail=(4, 1) if self.light else (10, 14))

    def balcony(self, side, window, chance):
        kit, deep = self.kit, 1.3
        wide = min(3.0, window['bay'] - 0.1)
        kit.at(self.place(side, window['along']))
        kit.group = 'shell'
        kit.box(self.band, 0, -deep / 2 - 0.051, 0.06, wide, deep, 0.2, bevel=0.01)
        kit.box(self.wood, 0, -deep / 2 - 0.051, 0.262, wide - 0.1, deep - 0.1, 0.02, bevel=0)
        for x, y, w, d in ((0, -deep, wide - 0.06, 0.012), (-wide / 2 + 0.03, -deep / 2, 0.012, deep - 0.04), (wide / 2 - 0.03, -deep / 2, 0.012, deep - 0.04)):
            kit.group = 'glass'
            kit.box(self.rail, x, y, 0.3, w, d, 0.98, bevel=0)
            kit.group = 'shell'
            kit.box(self.metal, x, y, 1.28, max(w, 0.045), max(d, 0.045), 0.04, bevel=0)
        for x in (-1, 1):
            kit.box(self.metal, x * (wide / 2 - 0.03), -deep, 0.26, 0.04, 0.04, 1.02, bevel=0)
        # Someone lives here.
        if chance.random() < 0.55:
            x = chance.choice((-1, 1)) * (wide / 2 - 0.4)
            kit.cylinder(self.pot, x, -deep + 0.35, 0.28, 0.13, 0.28, top=0.17, sides=14)
            bush = kit.cushion(material('f_bush', '#5d7a45', 0.9), x, -deep + 0.35, 0.52, 0.5, 0.5, 0.5, radius=0.24, puff=0.06, wrinkle=0.09, seed=x)
            bush['solid'] = False
            if self.light:
                thin(bush.data, 0.12)
        if chance.random() < 0.4:
            kit.box(self.wood, 0, -0.75, 0.68, 0.5, 0.5, 0.03)
            kit.cylinder(self.metal, 0, -0.75, 0.28, 0.02, 0.4, sides=10)

    def porch(self, side, along, height):
        kit = self.kit
        kit.at(self.place(side, along))
        kit.group = 'shell'
        kit.box(self.metal, 0, -0.9, height - 0.42, 3.0, 1.8, 0.14, bevel=0.01)
        kit.box(self.wood, 0, -0.9, height - 0.435, 2.9, 1.7, 0.014, bevel=0)
        kit.box(self.shop, 0, -0.7, height - 0.442, 1.6, 0.06, 0.006, bevel=0)
        for i in range(2):
            kit.box(self.band, 0, -0.95 - i * 0.3, 0, 3.2 + i * 0.6, 1.6 - 0.2 * 0 + i * 0.0, 0.3 - i * 0.15, bevel=0.01)

    def roof(self, plan):
        """A low hipped roof of seamed metal above the attic, flat in the middle."""
        kit, deep, rise = self.kit, 2.6, 1.15
        kit.group = 'shell'
        outline = plan['outline']
        low, high = inset(outline, LEAN - 0.1), inset(outline, LEAN + deep)
        kit.slab(self.dormer, low, -0.02, 0.1)
        kit.slab(self.gravel, high, 0.5, rise - 0.5)
        kit.at(Matrix())
        bm = bmesh.new()
        rings = [[bm.verts.new((x, -y, z)) for x, y in ring] for ring, z in ((low, 0.08), (high, rise + 0.02))]
        for i in range(len(outline)):
            k = (i + 1) % len(outline)
            bm.faces.new((rings[0][i], rings[0][k], rings[1][k], rings[1][i]))
        bmesh.ops.recalc_face_normals(bm, faces=bm.faces[:])
        if sum(face.normal.z for face in bm.faces) < 0:
            bmesh.ops.reverse_faces(bm, faces=bm.faces[:])
        metre_uv(bm)
        kit.add('hip', finish(bm), self.roofing)
        run = deep + 0.1
        for (ax, ay), (bx, by), first, second in zip(low, low[1:] + low[:1], high, high[1:] + high[:1]):
            length = math.dist((ax, ay), (bx, by))
            ux, uy = (bx - ax) / length, (by - ay) / length
            nx, ny = -uy, ux
            if (first[0] - ax) * nx + (first[1] - ay) * ny < 0:
                nx, ny = -nx, -ny
            cuts = [(first[0] - ax) * ux + (first[1] - ay) * uy, length - ((second[0] - ax) * ux + (second[1] - ay) * uy)]
            count = int(length / 0.42)
            for i in range(1, count):
                x = length * i / count
                part = min(1, x / cuts[0] if cuts[0] > 0 else 1, (length - x) / cuts[1] if cuts[1] > 0 else 1)
                start = (ax + ux * x, -(ay + uy * x), 0.1)
                end = (start[0] + nx * run * part, start[1] - ny * run * part, 0.1 + (rise - 0.06) * part)
                if part > 0.08:
                    kit.rod(self.roofing, start, end, 0.02, sides=4)
        xs, ys = [p[0] for p in high], [p[1] for p in high]
        shafts = []
        for polygon in plan['common']:
            box = core(polygon)
            left, right = max(min(p[0] for p in box), min(xs) + 0.4), min(max(p[0] for p in box), max(xs) - 0.4)
            top, bottom = max(min(p[1] for p in box), min(ys) + 0.4), min(max(p[1] for p in box), max(ys) - 0.4)
            if right - left < 1 or bottom - top < 1:
                continue
            shaft = [[left, top], [right, top], [right, bottom], [left, bottom]]
            shafts.append(shaft)
            kit.slab(self.panel, shaft, rise, 1.7)
            kit.slab(self.dormer, inset(shaft, -0.1), rise + 1.7, 0.08)
        chance = random.Random(4)
        for i in range(9):
            x, y = chance.uniform(min(xs) + 1, max(xs) - 1), chance.uniform(min(ys) + 1, max(ys) - 1)
            if not contains(high, x, y) or any(contains(inset(shaft, -1), x, y) for shaft in shafts):
                continue
            kit.at(Matrix.Translation((x, -y, rise)))
            if i % 3:
                kit.cylinder(self.pot, 0, 0, 0, 0.12, 0.7, sides=16)
                kit.cylinder(self.metal, 0, 0, 0.73, 0.2, 0.05, sides=16)
            else:
                kit.box(self.band, 0, 0, 0.1, 1.1, 0.45, 0.8, bevel=0.02)
                kit.box(self.dark, 0, -0.23, 0.2, 0.7, 0.02, 0.6)


def core(polygon):
    """The widest rectangle of a stairwell that faces the street: the lift shaft on the roof stands there."""
    xs, ys = sorted({p[0] for p in polygon}), sorted({p[1] for p in polygon})
    best = None
    for i, x1 in enumerate(xs):
        for x2 in xs[i + 1:]:
            for j, y1 in enumerate(ys):
                for y2 in ys[j + 1:]:
                    points = [(x1 + (x2 - x1) * u, y1 + (y2 - y1) * v) for u in (0.02, 0.5, 0.98) for v in (0.02, 0.5, 0.98)]
                    size = min(x2 - x1, y2 - y1)
                    if all(contains(polygon, *p) for p in points) and (best is None or (size, (x2 - x1) * (y2 - y1)) > best[0]):
                        best = (size, (x2 - x1) * (y2 - y1)), [[x1, y1], [x2, y1], [x2, y2], [x1, y2]]
    return inset(best[1], 0.35) if best else polygon


def contains(polygon, x, y):
    result = False
    for (ax, ay), (bx, by) in zip(polygon, polygon[1:] + polygon[:1]):
        if (ay > y) != (by > y) and x < (bx - ax) * (y - ay) / (by - ay) + ax:
            result = not result
    return result


def inset(polygon, distance):
    """Moves every side of a polygon inwards (or outwards when negative)."""
    area = sum(ax * by - bx * ay for (ax, ay), (bx, by) in zip(polygon, polygon[1:] + polygon[:1]))
    sign = 1 if area > 0 else -1
    result = []
    for i, (x, y) in enumerate(polygon):
        (px, py), (nx, ny) = polygon[i - 1], polygon[(i + 1) % len(polygon)]
        a, b = Vector((x - px, y - py)).normalized(), Vector((nx - x, ny - y)).normalized()
        na, nb = Vector((-a.y, a.x)) * sign, Vector((-b.y, b.x)) * sign
        move = (na + nb) * (distance / max(0.2, 1 + na.dot(nb)))
        result.append([x + move.x, y + move.y])
    return result


# --- yard --------------------------------------------------------------------------------------

def tree_meshes(name='tree_small_02', leaves=3000):
    """A real tree for photos, and a light copy for the browser: fewer and larger leaves, each made of two triangles."""
    before = set(bpy.data.objects)
    bpy.ops.import_scene.gltf(filepath=os.path.join(ASSETS, 'models', name, name + '.gltf'))
    fresh = [o for o in bpy.data.objects if o not in before]
    bpy.context.view_layer.update()
    source = next(o for o in fresh if o.type == 'MESH')
    full = source.data.copy()
    full.transform(source.matrix_world)
    for item in fresh:
        bpy.data.objects.remove(item)
    if not leaves:
        return full, None

    leaf_slots = {i for i, m in enumerate(full.materials) if 'leaves' in m.name}
    parts = bmesh.new()
    parts.from_mesh(full)
    parts.faces.ensure_lookup_table()
    seen, islands = set(), []
    for face in parts.faces:
        if face.index in seen or face.material_index not in leaf_slots:
            continue
        stack, island = [face], []
        seen.add(face.index)
        while stack:
            current = stack.pop()
            island.append(current)
            for edge in current.edges:
                for other in edge.link_faces:
                    if other.index not in seen:
                        seen.add(other.index)
                        stack.append(other)
        islands.append(island)
    chance = random.Random(3)
    chosen = chance.sample(islands, min(leaves, len(islands)))
    grow = min(4.6, (len(islands) / len(chosen)) ** 0.5 * 0.78)
    light = bmesh.new()
    uv = light.loops.layers.uv.new('UVMap')
    from_uv = parts.loops.layers.uv.active
    for island in chosen:
        points = [v.co for f in island for v in f.verts]
        middle = sum(points, Vector()) / len(points)
        normal = sum((f.normal * f.calc_area() for f in island), Vector())
        normal = normal.normalized() if normal.length > 1e-9 else Vector((0, 0, 1))
        far = max(points, key=lambda p: (p - middle).length)
        along = (far - middle)
        side = normal.cross(along).normalized() * along.length * 0.62
        u, v = island[len(island) // 2].loops[0][from_uv].uv
        corners = [middle - along * grow, middle + side * grow, middle + along * grow, middle - side * grow]
        face = light.faces.new([light.verts.new(c) for c in corners])
        for loop in face.loops:
            loop[uv].uv = (u, v)
        face.material_index = next(iter(leaf_slots))
    print('TREE', len(islands), 'leaves ->', len(chosen), 'grow', round(grow, 2), flush=True)

    bmesh.ops.delete(parts, geom=[f for f in parts.faces if f.material_index in leaf_slots], context='FACES')
    wood = bpy.data.meshes.new('wood')
    parts.to_mesh(wood)
    parts.free()
    for look in full.materials:
        wood.materials.append(look)
    thin(wood, 1500 / max(1, len(wood.polygons)))
    light.from_mesh(wood)
    mesh = finish(light)
    for look in full.materials:
        mesh.materials.append(look)
    return full, mesh


class Yard:
    """Lawn, paving, a street and greenery around the blocks. World metres, y down as on a plan."""

    def __init__(self, blocks):
        self.blocks = blocks
        points = [p for block in blocks for p in block['corners']]
        self.low = [min(p[i] for p in points) for i in (0, 1)]
        self.high = [max(p[i] for p in points) for i in (0, 1)]
        self.center = [(a + b) / 2 for a, b in zip(self.low, self.high)]
        self.radius = max(math.dist(self.center, p) for p in points)
        self.reach = self.radius + 34
        self.road = self.high[1] + 15
        self.paths = []
        for block in blocks:
            self.paths.append(inset(block['corners'], -3.4))
        # Walkways between neighbours and down to the street.
        centres = [block['center'] for block in blocks]
        for first, second in zip(centres, centres[1:]):
            self.paths.append(strip(first, (second[0], first[1]), 3.2))
            self.paths.append(strip((second[0], first[1]), second, 3.2))
        for centre in centres:
            self.paths.append(strip(centre, (centre[0], self.road - 5), 3.2))
        self.trees, self.lights = self.plant(), []

    def busy(self, x, y, gap):
        return any(contains(inset(path, -gap), x, y) for path in self.paths) or abs(y - self.road) < 5.6 + gap

    def plant(self):
        chance, result = random.Random(11), []
        for _ in range(6000):
            angle, distance = chance.uniform(0, math.tau), self.reach * 0.93 * math.sqrt(chance.random())
            x, y = self.center[0] + math.cos(angle) * distance, self.center[1] + math.sin(angle) * distance
            if self.busy(x, y, 2.2) or any(math.dist((x, y), tree[:2]) < 6.4 for tree in result):
                continue
            result.append((round(x, 2), round(y, 2), round(chance.uniform(1.5, 2.4), 2), round(chance.uniform(-0.5, 0.5), 2)))
            if len(result) >= 48:
                break
        return result

    def build(self, kit):
        kit.group = 'site'
        lawn = material('y_lawn', texture='leafy_grass', size=5, tint='#5c6b3c', keep=0.7, bump=1)
        paving = material('y_paving', texture='concrete_pavers', size=1.7, tint='#b9b4a9', keep=0.2, bump=0.8)
        asphalt = material('y_asphalt', texture='clean_asphalt', size=4, tint='#56595a', keep=0.2, bump=0.8)
        white = material('y_white', '#e9e9e4', 0.7)
        curb = material('y_curb', '#c6c3ba', 0.8)
        cx, cy = self.center
        circle = [[cx + math.cos(i * math.tau / 96) * self.reach * 1.5, cy + math.sin(i * math.tau / 96) * self.reach * 1.5] for i in range(96)]
        kit.slab(lawn, circle, -0.3, 0.27)
        # From the bottom up: in the baked picture the later layer covers the earlier one.
        left, right = cx - self.reach * 1.45, cx + self.reach * 1.45
        for i, path in enumerate(self.paths):
            kit.slab(curb, inset(path, -0.12), -0.2, 0.18 + i * 0.0004)
        kit.slab(paving, strip((left, self.road - 5), (right, self.road - 5), 2.4), -0.2, 0.19)
        for i, path in enumerate(self.paths):
            kit.slab(paving, path, -0.2, 0.2 + i * 0.0004)
        kit.slab(curb, strip((left, self.road), (right, self.road), 7.5), -0.2, 0.178)
        kit.slab(asphalt, strip((left, self.road), (right, self.road), 7.2), -0.2, 0.18)
        x = left
        while x < right:
            kit.slab(white, strip((x, self.road), (x + 1.8, self.road), 0.12), -0.02, 0.003)
            x += 4.8
        x = self.center[0] - self.reach * 0.8
        kit.group = 'props'
        while x < self.center[0] + self.reach * 0.8:
            self.lamp(kit, x, self.road - 6.6)
            self.lights.append((x, self.road - 6.1, 4.4))
            x += 17
        for block in self.blocks:
            x, y = block['center']
            self.hedges(kit, block)
            for i in (-1, 1):
                self.bench(kit, x + i * 3.2, self.road - 8.2)
        return lawn

    def hedges(self, kit, block):
        """Low green strips along the walls, with gaps where people walk."""
        look = material('y_hedge', '#48592f', 0.95)
        border = inset(block['corners'], -2.75)
        for (ax, ay), (bx, by) in zip(border, border[1:] + border[:1]):
            length = math.dist((ax, ay), (bx, by))
            count = int(length // 4.6)
            for i in range(count):
                if i % 3 == 1:
                    continue
                t = (i + 0.5) / count
                x, y = ax + (bx - ax) * t, ay + (by - ay) * t
                kit.at(frame((x, y), (-(by - ay) / length, (bx - ax) / length)))
                bush = kit.cushion(look, 0, 0, -0.05, 3.4, 0.8, 0.75, radius=0.22, puff=0.05, wrinkle=0.12, seed=i)
                bush['solid'] = False

    def lamp(self, kit, x, y):
        metal = material('y_metal', '#2b2f31', 0.45)
        light = material('y_light', '#ffd7a0', 1, emission=6)
        kit.at(Matrix.Translation((x, -y, 0)))
        kit.cylinder(metal, 0, 0, 0, 0.06, 4.6, top=0.04, sides=12)
        kit.box(metal, 0, -0.35, 4.56, 0.16, 0.8, 0.06)
        kit.box(light, 0, -0.5, 4.55, 0.12, 0.4, 0.012, bevel=0)

    def bench(self, kit, x, y):
        wood = material('y_wood', texture='laminate_floor_03', size=2.4, tint='#9a6b45', keep=0.7)
        metal = material('y_metal', '#2b2f31', 0.45)
        kit.at(Matrix.Translation((x, -y, 0)))
        for i in range(4):
            kit.box(wood, 0, -0.2 + i * 0.13, 0.42, 1.8, 0.11, 0.04)
        for i in (-1, 1):
            kit.box(metal, i * 0.75, 0, 0, 0.05, 0.46, 0.42)


def strip(start, end, width):
    (ax, ay), (bx, by) = start, end
    length = max(0.01, math.dist(start, end))
    nx, ny = -(by - ay) / length * width / 2, (bx - ax) / length * width / 2
    return [[ax + nx, ay + ny], [bx + nx, by + ny], [bx - nx, by - ny], [ax - nx, ay - ny]]
