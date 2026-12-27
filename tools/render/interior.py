"""Finishes, openings and furniture of one apartment. Input: the JSON made by apartment.mjs."""
import math
import random

import bpy
from mathutils import Matrix, Vector

from kit import Kit, frame, glass, material, rgb, tile_material

HEIGHT = 2.75
DOOR = 2.08
SILL = 0.85
HEAD = 2.4
WET = ('bath', 'toilet')
TILED = ('bath', 'toilet', 'kitchen', 'hall', 'loggia')


class Interior:
    def __init__(self, plan, ceiling=True, doors=0.0):
        """`doors` is how far the inner doors stand open, in radians."""
        self.plan, self.doors, self.lights = plan, doors, []
        self.kit = Kit()
        self.random = random.Random(7)
        self.looks()
        self.build_shell(ceiling)
        for number, room in enumerate(plan['rooms']):
            self.build_finish(room)
            for piece in room['furniture']:
                self.kit.group = 'furniture'
                self.kit.at(frame(piece['center'], piece['normal']))
                getattr(self, 'make_' + piece['name'])(piece['along'], piece['deep'], room, number)
            self.decorate(room)
        for opening in plan['openings']:
            self.kit.group = 'shell'
            self.build_opening(opening)

    def looks(self):
        self.wall = material('wall', '#f1ede6', 0.9)
        self.plaster = material('ceiling', '#f6f4ef', 0.95)
        self.outside = material('outside', texture='concrete_wall_008', size=2.4, tint='#e6e0d5', keep=0.2)
        self.wood = material('floor', texture='laminate_floor_02', size=2.1, tint='#c2a27c', keep=0.9, bump=0.5)
        self.stone = tile_material('stone', '#cfcac1', '#a9a49b', (0.6, 0.6))
        self.wet = tile_material('wet', '#e9e6e0', '#c9c5bd', (0.3, 0.6), roughness=0.18)
        self.skirt = material('skirt', '#f7f5f1', 0.4)
        self.oak = material('oak', texture='laminate_floor_03', size=2.4, tint='#b98d5f', keep=0.8, bump=0.25)
        self.walnut = material('walnut', texture='laminate_floor_03', size=2.4, tint='#6f4d35', keep=0.8, bump=0.25)
        self.white = material('white', '#f4f2ee', 0.35)
        self.front = material('front', '#e8e4dc', 0.45)
        self.green = material('green', '#6f7f74', 0.42)
        self.dark = material('dark', '#23282a', 0.35)
        self.steel = material('steel', '#c9ccce', 0.25, metallic=1)
        self.black_metal = material('black_metal', '#1c1e20', 0.4, metallic=0.6)
        self.brass = material('brass', '#b78d52', 0.28, metallic=1)
        self.ceramic = material('ceramic', '#fbfbfa', 0.08, coat=0.6)
        self.pvc = material('pvc', '#f3f3f1', 0.35)
        self.counter = tile_material('counter', '#dcd8d0', '#dcd8d0', (9, 9), roughness=0.22)
        self.sofa = material('sofa', texture='hessian_230', size=0.32, tint='#a9a79f', keep=0.1, bump=0.6, sheen=0.3)
        self.accent = material('accent', texture='hessian_230', size=0.3, tint='#b0623c', keep=0.3, bump=0.6, sheen=0.3)
        self.sage = material('sage', texture='hessian_230', size=0.3, tint='#77877a', keep=0.2, bump=0.6, sheen=0.3)
        self.linen = material('linen', texture='cotton_jersey', size=0.6, tint='#f0ece4', keep=0.2, bump=0.5, sheen=0.2)
        self.cover = material('cover', texture='cotton_jersey', size=0.6, tint='#8b9a90', keep=0.2, bump=0.6, sheen=0.3)
        self.rug = material('rug', texture='curly_teddy_natural', size=0.9, tint='#d9cfbf', keep=0.6, bump=1.4, sheen=0.4)
        self.headboard = material('headboard', texture='hessian_230', size=0.3, tint='#c9bca8', keep=0.3, bump=0.5, sheen=0.2)
        self.sheer = material('sheer', '#f6f3ec', 0.9, translucent=0.55)
        self.drape = material('drape', '#b9ab97', 0.95, translucent=0.2, sheen=0.3)
        self.screen = material('screen', '#07090a', 0.12, coat=0.5)
        self.mirror = material('mirror', '#f2f4f4', 0.02, metallic=1)
        self.door_look = material('door', '#efece5', 0.45)
        self.entrance_look = material('entrance', texture='laminate_floor_03', size=2.4, tint='#59402f', keep=0.7, bump=0.3)
        self.water = material('water', '#cfe3e6', 0.03, coat=1)
        self.bulb = material('bulb', '#ffd9a6', 1, emission=9)
        self.art = [material(f'art{i}', color, 0.9) for i, color in enumerate(('#c98d63', '#2f4447', '#d9c6a5', '#8c9d92', '#e9e2d4'))]
        self.paper = material('paper', '#f4efe5', 0.9)
        self.glass = glass()
        self.books = [material(f'book{i}', color, 0.7) for i, color in enumerate(('#31474a', '#b06a45', '#d8cdb9', '#7d8f84', '#e7e1d5', '#8a5a3c', '#46505a'))]

    # --- shell ---------------------------------------------------------------------------------

    def build_shell(self, ceiling):
        kit, plan = self.kit, self.plan
        for room in plan['rooms']:
            kit.slab(self.stone if room['kind'] in TILED else self.wood, room['polygon'], -0.02, 0.02, 'floor')
        kit.slab(self.outside, plan['polygon'], -0.28, 0.255, 'base')
        if ceiling:
            kit.slab(self.plaster, plan['polygon'], HEIGHT, 0.2, 'ceiling')
        # Faces that lie in one plane fight in the render, so every wall is a hair thicker than the previous one.
        for number, wall in enumerate(plan['walls']):
            normal = (-wall['direction'][1], wall['direction'][0])
            kit.at(frame(wall['center'], normal))
            kit.box(self.wall, 0, 0, 0, wall['size'], wall['thickness'] + number * 0.0002, HEIGHT + number * 0.0001, bevel=0)

    def build_finish(self, room):
        kit = self.kit
        kit.group = 'shell'
        wet = room['kind'] in WET
        for surface in room['surfaces']:
            (ox, oy), (dx, dy), normal = surface['origin'], surface['direction'], surface['normal']

            def strip(look, start, end, bottom, height, depth):
                middle = (start + end) / 2
                kit.at(frame((ox + dx * middle, oy + dy * middle), normal))
                kit.box(look, 0, depth / 2, bottom, end - start, depth, height, bevel=0.0015 if not wet else 0, segments=1)

            for start, end in surface['parts']:
                strip(self.wet if wet else self.skirt, start, end, 0, HEIGHT if wet else 0.08, 0.008 if wet else 0.014)
            for gap in surface['gaps']:
                start, end = gap['span']
                if wet:
                    top = {'window': HEAD, 'balcony': HEAD}.get(gap['type'], DOOR + 0.06)
                    strip(self.wet, start, end, top, HEIGHT - top, 0.008)

    def build_opening(self, opening):
        kit, kind, width, thick = self.kit, opening['type'], opening['length'], opening['thickness']
        if kind in ('window', 'balcony'):
            kit.at(frame(opening['center'], [-value for value in opening['outward']]))
            bottom = SILL if kind == 'window' else 0
            if bottom:
                kit.box(self.wall, 0, 0, 0, width, thick, SILL, bevel=0)
                kit.box(self.white, 0, thick / 2 - 0.02, SILL, width + 0.1, 0.32, 0.03, bevel=0.01, segments=3)
            kit.box(self.wall, 0, 0, HEAD, width, thick, HEIGHT - HEAD, bevel=0)
            self.sash(width, bottom + (0.03 if bottom else 0), HEAD, doors=not bottom)
            if kind == 'balcony':
                self.balcony(width)
            return
        kit.at(frame(opening['center'], (-opening['direction'][1], opening['direction'][0])))
        top = DOOR + 0.06
        kit.box(self.wall, 0, 0, top, width, thick, HEIGHT - top, bevel=0)
        if kind == 'passage':
            return
        look = self.entrance_look if kind == 'entrance' else self.door_look
        for side in (-1, 1):
            kit.box(look, side * (width / 2 - 0.015), 0, 0, 0.03, thick + 0.004, top)
            for face in (-1, 1):
                kit.box(look, side * (width / 2 + 0.02), face * (thick / 2 + 0.006), 0, 0.075, 0.012, top + 0.045)
        kit.box(look, 0, 0, top - 0.03, width, thick + 0.004, 0.03)
        for face in (-1, 1):
            kit.box(look, 0, face * (thick / 2 + 0.006), top - 0.02, width + 0.115, 0.012, 0.075)
        self.leaf(opening, look)

    def leaf(self, opening, look):
        """The door itself: hinged at the first point of the line."""
        kit, width = self.kit, opening['length'] - 0.07
        (ax, ay), (dx, dy), swing = opening['line'][0], opening['direction'], opening['swing']
        nx, ny = -dy * swing, dx * swing
        angle = 0 if opening['type'] == 'entrance' else self.doors
        along = dx * math.cos(angle) + nx * math.sin(angle), dy * math.cos(angle) + ny * math.sin(angle)
        # The leaf hangs on the side of the wall it opens to.
        edge = opening['thickness'] / 2 - 0.02
        start = ax + dx * 0.035 + nx * edge, ay + dy * 0.035 + ny * edge
        center = start[0] + along[0] * width / 2, start[1] + along[1] * width / 2
        kit.at(frame(center, (-along[1], along[0])))
        # Local x may run from the hinge or to it.
        hinge = 1 if (Vector((along[0], -along[1], 0)) - kit.matrix.to_3x3() @ Vector((1, 0, 0))).length < 0.01 else -1
        kit.box(look, 0, 0, 0.008, width, 0.042, DOOR, bevel=0.003)
        for face in (-1, 1):
            if opening['type'] != 'entrance':
                for low, high in ((0.16, 0.92), (1.06, DOOR - 0.14)):
                    for x in (-1, 1):
                        kit.box(look, x * (width / 2 - 0.13), face * 0.0215, low, 0.018, 0.008, high - low, bevel=0.003)
                    for z in (low, high - 0.018):
                        kit.box(look, 0, face * 0.0215, z, width - 0.26, 0.008, 0.018, bevel=0.003)
            x = hinge * (width / 2 - 0.06)
            metal = self.black_metal
            kit.cylinder(metal, 0, 0, 0, 0.026, 0.008, matrix=Matrix.Translation((x, face * 0.021, 1.0)) @ Matrix.Rotation(-face * math.pi / 2, 4, 'X'))
            kit.rod(metal, (x, face * 0.021, 1.0), (x, face * 0.066, 1.0), 0.008)
            kit.rod(metal, (x + hinge * 0.006, face * 0.066, 1.0), (x - hinge * 0.12, face * 0.066, 1.0), 0.009)

    def sash(self, width, bottom, top, doors=False):
        """A white plastic window with two or three parts, seen from the room."""
        kit = self.kit
        kit.group = 'shell'
        height, deep, y = top - bottom, 0.07, -0.05
        count = 2 if width < 1.9 else 3
        part = width / count
        for side in (-1, 1):
            kit.box(self.pvc, side * (width / 2 - 0.03), y, bottom, 0.06, deep, height, bevel=0.005)
        for z in (bottom, top - 0.06):
            kit.box(self.pvc, 0, y, z, width - 0.002, deep - 0.003, 0.06, bevel=0.005)
        for index in range(count):
            x = -width / 2 + part * (index + 0.5)
            for side in (-1, 1):
                kit.box(self.pvc, x + side * (part / 2 - 0.05), y + 0.015, bottom + 0.05, 0.065, deep, height - 0.1, bevel=0.006)
            for z in (bottom + 0.045, top - 0.11):
                kit.box(self.pvc, x, y + 0.015, z, part - 0.05, deep - 0.003, 0.065, bevel=0.006)
            kit.group = 'glass'
            kit.box(self.glass, x, y + 0.01, bottom + 0.1, part - 0.14, 0.006, height - 0.2, bevel=0)
            kit.group = 'shell'
            if index == 0:
                z = 1.05 if doors else bottom + height * 0.42
                kit.box(self.pvc, x + part / 2 - 0.05, y + 0.055, z, 0.028, 0.012, 0.07)
                kit.box(self.pvc, x + part / 2 - 0.05, y + 0.078, z - 0.07, 0.02, 0.014, 0.12, bevel=0.006)

    def balcony(self, width):
        kit = self.kit
        wide, deep, wall = width + 0.8, 1.2, 0.18
        kit.box(self.outside, 0, -wall - deep / 2, -0.2, wide, deep, 0.18, bevel=0.01)
        kit.box(self.stone, 0, -wall - deep / 2, -0.02, wide - 0.04, deep - 0.04, 0.012, bevel=0)
        for x, y, w, d in ((0, -wall - deep + 0.03, wide - 0.06, 0.012), (-wide / 2 + 0.03, -wall - deep / 2, 0.012, deep - 0.06), (wide / 2 - 0.03, -wall - deep / 2, 0.012, deep - 0.06)):
            kit.group = 'glass'
            kit.box(self.glass, x, y, 0.04, w, d, 0.98, bevel=0)
            kit.group = 'shell'
            for z in (0.0, 1.02):
                kit.box(self.black_metal, x, y, z, max(w, 0.045), max(d, 0.045), 0.04)
        for x in (-1, 1):
            kit.box(self.black_metal, x * (wide / 2 - 0.03), -wall - deep + 0.03, 0, 0.045, 0.045, 1.04)

    # --- furniture: x runs along the wall, y goes from the wall (-deep / 2) into the room ------

    def make_sofa(self, w, d, room, number):
        kit, fabric = self.kit, self.sofa
        back, arm, seat = 0.2, 0.16, 0.42
        for x in (-1, 1):
            for y in (-1, 1):
                kit.cylinder(self.walnut, x * (w / 2 - 0.12), y * (d / 2 - 0.1), 0, 0.016, 0.13, top=0.024)
        kit.cushion(fabric, 0, 0, 0.12, w, d, 0.16, radius=0.03, puff=0.004, wrinkle=0.001)
        kit.cushion(fabric, 0, -d / 2 + back / 2, 0.14, w, back, 0.6, radius=0.07, puff=0.012, wrinkle=0.002)
        for side in (-1, 1):
            kit.cushion(fabric, side * (w / 2 - arm / 2), 0, 0.14, arm, d, 0.44, radius=0.06, puff=0.012, wrinkle=0.002, seed=side)
        inner = w - arm * 2 - 0.01
        count = 2 if inner < 2.2 else 3
        for i in range(count):
            x = -inner / 2 + inner / count * (i + 0.5)
            kit.cushion(fabric, x, back / 2 + 0.01, 0.27, inner / count - 0.006, d - back - 0.0, 0.17, radius=0.05, puff=0.022, wrinkle=0.004, seed=i)
            lean = Matrix.Translation((x, -d / 2 + back + 0.085, seat)) @ Matrix.Rotation(math.radians(13), 4, 'X')
            kit.cushion(fabric, 0, 0, 0, inner / count - 0.01, 0.15, 0.42, radius=0.06, puff=0.035, wrinkle=0.006, seed=i + 4, matrix=lean)
        for x, look, turn, size in ((-inner / 2 + 0.24, self.accent, 0.25, 0.44), (inner / 2 - 0.26, self.sage, -0.2, 0.46), (inner / 2 - 0.56, self.linen, -0.05, 0.38)):
            if abs(x) > inner / 2:
                continue
            place = Matrix.Translation((x, -d / 2 + back + 0.27, seat + size * 0.47)) @ Matrix.Rotation(turn, 4, 'Z') @ Matrix.Rotation(math.radians(66), 4, 'X') @ Matrix.Rotation(turn * 0.5, 4, 'Z')
            kit.pillow(look, size, size, 0.17, place, seed=int(x * 10))
        # A rug and a coffee table in front, when the room allows it.
        kit.group = 'furniture'
        kit.cushion(self.rug, 0, d / 2 + 0.35, 0.0, min(w * 0.95, 2.2), 1.45, 0.028, radius=0.012, puff=0.0, wrinkle=0.004)
        kit.model('modern_coffee_table_01', 0, d / 2 + 0.48, 0.02, turn=math.pi / 2, scale=0.72)
        kit.model('ceramic_vase_03', -0.18, d / 2 + 0.46, 0.3, scale=0.6, limit=3000)
        for i, look in enumerate((self.books[1], self.books[4])):
            kit.box(look, 0.16, d / 2 + 0.5, 0.302 + i * 0.026, 0.24 - i * 0.03, 0.17, 0.024, bevel=0.002)

    def make_tv(self, w, d, room, number):
        kit = self.kit
        scale = w / 2.44
        kit.model('modern_wooden_cabinet', 0, -0.02, 0, turn=math.pi if False else 0, scale=scale, limit=12000)
        top = 0.68 * scale
        width = min(1.45, w * 0.8)
        kit.box(self.dark, 0, -d / 2 + 0.05, top + 0.28, width, 0.035, width * 0.5625, bevel=0.006)
        kit.box(self.screen, 0, -d / 2 + 0.0685, top + 0.288, width - 0.016, 0.003, width * 0.5625 - 0.016, bevel=0)
        self.herb(w / 2 - 0.16, 0, top, 0.9)
        kit.model('ceramic_vase_01', -w / 2 + 0.2, 0, top, scale=0.62, limit=3000)

    def make_shelf(self, w, d, room, number):
        kit, look = self.kit, self.oak
        height, deep = 2.1, min(d, 0.36)
        y = -d / 2 + deep / 2
        columns = max(1, round(w / 0.75))
        for i in range(columns + 1):
            kit.box(look, -w / 2 + 0.011 + (w - 0.022) / columns * i, y, 0, 0.022, deep, height, bevel=0.0015)
        kit.box(look, 0, -d / 2 + 0.005, 0.02, w, 0.008, height - 0.03, bevel=0)
        levels = [0.05, 0.42, 0.78, 1.12, 1.46, 1.8, height - 0.024]
        for z in levels:
            kit.box(look, 0, y, z, w - 0.005, deep - 0.004, 0.024, bevel=0.0015)
        cell = (w - 0.022) / columns
        for i in range(columns):
            left = -w / 2 + 0.03 + cell * i
            for n, z in enumerate(levels[:-1]):
                kind = (i * 2 + n + number) % 4
                if n == 0:
                    for part in (0, 1):
                        size = (cell - 0.05) / 2
                        kit.box(self.linen, left + size * (part + 0.5) + 0.005 * part, y + 0.01, z + 0.025, size - 0.012, deep - 0.05, 0.27, bevel=0.012, segments=3)
                elif kind in (0, 2):
                    x = left
                    while x < left + cell * (0.72 if kind else 0.5):
                        thick, tall = self.random.uniform(0.018, 0.042), self.random.uniform(0.19, 0.265)
                        kit.box(self.random.choice(self.books), x + thick / 2, y + 0.02, z + 0.024, thick - 0.002, 0.16, tall, bevel=0.0015)
                        x += thick
                elif kind == 1:
                    kit.model('ceramic_vase_01', left + cell * 0.35, y + 0.03, z + 0.024, scale=0.6, limit=3000)
                else:
                    self.herb(left + cell * 0.5, y + 0.03, z + 0.024, 0.85)

    def make_wardrobe(self, w, d, room, number):
        kit, height = self.kit, 2.45
        look = self.front if room['kind'] != 'hall' else self.oak
        kit.box(look, 0, -0.012, 0.06, w, d - 0.024, height - 0.06, bevel=0.002)
        kit.box(self.dark, 0, -0.04, 0, w - 0.04, d - 0.08, 0.06)
        count = max(2, round(w / 0.5))
        for i in range(count):
            x, size = -w / 2 + w / count * (i + 0.5), w / count - 0.004
            mirror = room['kind'] == 'hall' and i == count - 1
            kit.box(self.mirror if mirror else look, x, d / 2 - 0.012, 0.065, size, 0.02, height - 0.075, bevel=0.0015)
            side = 1 if i % 2 == 0 else -1
            handle, tall = (self.black_metal, 0.42) if room['kind'] == 'hall' else (self.oak, 0.16)
            kit.box(handle, x + side * (size / 2 - 0.035), d / 2 + 0.014, 1.0, 0.012, 0.022, tall, bevel=0.003)

    def make_bed(self, w, d, room, number):
        kit = self.kit
        kit.box(self.headboard, 0, -d / 2 + 0.05, 0.05, w + 0.06, 0.09, 1.05, bevel=0.03, segments=4)
        for i in range(1, 4):
            kit.box(self.headboard, 0, -d / 2 + 0.1, 0.28 * i - 0.08, w + 0.02, 0.02, 0.262, bevel=0.009, segments=3)
        kit.box(self.headboard, 0, 0.03, 0.08, w + 0.04, d - 0.08, 0.22, bevel=0.02, segments=3)
        for x in (-1, 1):
            kit.cylinder(self.walnut, x * (w / 2 - 0.08), d / 2 - 0.1, 0, 0.022, 0.09)
        kit.cushion(self.linen, 0, 0.04, 0.28, w - 0.04, d - 0.13, 0.24, radius=0.06, puff=0.012, wrinkle=0.002)
        kit.blanket(self.cover, w - 0.02, d - 0.13, 0.535, 0.27, y=0.04, seed=number)
        double = w > 1.2
        for x in ((-w / 4, w / 4) if double else (0,)):
            for layer, (look, tilt, y, size) in enumerate(((self.linen, 40, 0.3, 0.5), (self.linen, 26, 0.44, 0.46))):
                place = Matrix.Translation((x, -d / 2 + y, 0.68 - layer * 0.035)) @ Matrix.Rotation(math.radians(tilt), 4, 'X') @ Matrix.Rotation(0.03 * (1 if x > 0 else -1), 4, 'Z')
                kit.pillow(look, 0.68 if double else 0.6, size, 0.18, place, seed=layer + int(x * 9))
        if double:
            place = Matrix.Translation((0.05, -d / 2 + 0.62, 0.68)) @ Matrix.Rotation(math.radians(38), 4, 'X') @ Matrix.Rotation(0.06, 4, 'Z')
            kit.pillow(self.accent, 0.56, 0.34, 0.15, place, seed=5)
        # Bedside tables stand only where the wall leaves room for them.
        for side in (-1, 1):
            x = side * (w / 2 + 0.3)
            if self.free(x, -d / 2 + 0.22, 0.44, 0.4, room, number):
                kit.box(self.oak, x, -d / 2 + 0.22, 0.12, 0.42, 0.36, 0.34, bevel=0.004)
                kit.box(self.dark, x, -d / 2 + 0.401, 0.285, 0.4, 0.004, 0.006, bevel=0)
                for i, j in ((-1, -1), (1, -1), (-1, 1), (1, 1)):
                    kit.cylinder(self.black_metal, x + i * 0.17, -d / 2 + 0.22 + j * 0.14, 0, 0.01, 0.12)
                self.lamp(x, -d / 2 + 0.2, 0.46)
                self.lights.append((kit.matrix @ Vector((x, -d / 2 + 0.2, 0.75)), 1.5))

    def herb(self, x, y, z, scale):
        group, self.kit.group = self.kit.group, 'plants'
        self.kit.model('potted_plant_04', x, y, z, scale=scale)
        self.kit.group = group

    def lamp(self, x, y, z):
        kit = self.kit
        kit.lathe(self.ceramic, x, y, z, [(0.0, 0), (0.05, 0), (0.075, 0.03), (0.08, 0.08), (0.05, 0.15), (0.015, 0.18), (0.012, 0.24)])
        kit.lathe(self.sheer, x, y, z + 0.2, [(0.125, 0), (0.095, 0.17)])

    def make_desk(self, w, d, room, number):
        kit = self.kit
        kit.box(self.oak, 0, 0, 0.71, w, d, 0.028, bevel=0.003)
        for x in (-1, 1):
            for y in (-1, 1):
                kit.box(self.black_metal, x * (w / 2 - 0.03), y * (d / 2 - 0.03), 0, 0.03, 0.03, 0.71)
            kit.box(self.black_metal, x * (w / 2 - 0.03), 0, 0.68, 0.03, d - 0.06, 0.03)
        kit.box(self.steel, -0.05, 0, 0.738, 0.32, 0.22, 0.014, bevel=0.005)
        kit.box(self.dark, 0, 0, 0, 0.32, 0.01, 0.21, bevel=0.004, matrix=Matrix.Translation((-0.05, -0.11, 0.75)) @ Matrix.Rotation(math.radians(18), 4, 'X'))
        kit.model('desk_lamp_arm_01', w / 2 - 0.2, -d / 2 + 0.3, 0.738, turn=2.4, scale=0.75, limit=6000)
        for i in range(4):
            kit.box(self.books[i], -w / 2 + 0.09 + i * 0.035, -d / 2 + 0.12, 0.738, 0.03, 0.16, 0.22 + 0.01 * (i % 2), bevel=0.0015)
        kit.model('modern_arm_chair_01', 0, d / 2 + 0.18, 0, turn=math.pi, scale=0.82)

    def make_counter(self, w, d, room, number):
        """A kitchen: built-in fridge, base units with a sink and a hob, wall units and a tiled splashback."""
        kit = self.kit
        kit.group = 'furniture'
        tall = 0.6 if w >= 2.4 else 0
        run, left = w - tall, -w / 2
        work, y = 0.9, 0
        if tall:
            x = w / 2 - tall / 2
            kit.box(self.green, x, -0.012, 0.08, tall - 0.002, d - 0.024, 2.27, bevel=0.002)
            kit.box(self.dark, x, -0.04, 0, tall - 0.02, d - 0.1, 0.08)
            for low, high in ((0.085, 0.78), (0.784, 2.345)):
                kit.box(self.green, x, d / 2 - 0.012, low, tall - 0.006, 0.02, high - low, bevel=0.0015)
            kit.box(self.brass, x - tall / 2 + 0.04, d / 2 + 0.014, 0.95, 0.012, 0.022, 0.5, bevel=0.003)
            kit.box(self.brass, x - tall / 2 + 0.04, d / 2 + 0.014, 0.42, 0.012, 0.022, 0.3, bevel=0.003)
        centre = left + run / 2
        kit.box(self.green, centre, -0.02, 0.1, run - 0.002, d - 0.04, work - 0.14, bevel=0.002)
        kit.box(self.dark, centre, -0.05, 0, run, d - 0.12, 0.1)
        count = max(2, round(run / 0.6))
        size = run / count
        sink, hob = 0, min(count - 1, 2)
        for i in range(count):
            x = left + size * (i + 0.5)
            if i == hob:
                kit.box(self.dark, x, d / 2 - 0.012, 0.13, size - 0.004, 0.022, 0.6, bevel=0.003)
                kit.box(self.screen, x, d / 2 + 0.0, 0.2, size - 0.07, 0.004, 0.36, bevel=0)
                kit.rod(self.steel, (x - size * 0.38, d / 2 + 0.035, 0.63), (x + size * 0.38, d / 2 + 0.035, 0.63), 0.009)
                kit.box(self.green, x, d / 2 - 0.012, 0.735, size - 0.004, 0.02, 0.12, bevel=0.0015)
                continue
            for low, high in (((0.105, 0.855),) if i % 2 == 0 else ((0.105, 0.35), (0.354, 0.6), (0.604, 0.855))):
                kit.box(self.green, x, d / 2 - 0.012, low, size - 0.004, 0.02, high - low, bevel=0.0015)
                kit.box(self.brass, x, d / 2 + 0.014, high - 0.045, size * 0.42, 0.02, 0.01, bevel=0.003)
        kit.box(self.counter, centre, 0.005, work - 0.035, run, d + 0.01, 0.035, bevel=0.003)
        x = left + size * (sink + 0.5)
        kit.box(self.steel, x, 0.02, work, 0.46, 0.38, 0.003, bevel=0.001)
        kit.box(self.black_metal, x, 0.02, work + 0.001, 0.41, 0.33, 0.003, bevel=0.001)
        self.tap(x, -0.2, work, 0.3)
        x = left + size * (hob + 0.5)
        kit.box(self.screen, x, 0.01, work, min(0.56, size - 0.02), 0.5, 0.006, bevel=0.002)
        for i, j, r in ((-1, -1, 0.07), (1, -1, 0.09), (-1, 1, 0.09), (1, 1, 0.07)):
            kit.cylinder(self.dark, x + i * 0.13, 0.01 + j * 0.12, work + 0.006, r, 0.0006, bevel=0)
        kit.lathe(self.steel, x - 0.13, 0.12, work + 0.007, [(0, 0), (0.095, 0), (0.1, 0.01), (0.1, 0.11), (0.104, 0.112), (0.0, 0.125)])
        # Everything on the wall.
        wall = -d / 2
        kit.box(self.counter, centre, wall + 0.006, work, run, 0.012, 0.55, bevel=0)
        for i in range(count):
            x = left + size * (i + 0.5)
            low = 1.45 if i != hob else 1.62
            kit.box(self.front, x, wall + 0.165, low, size - 0.002, 0.33, 2.35 - low, bevel=0.002)
            kit.box(self.front, x, wall + 0.34, low + 0.003, size - 0.005, 0.019, 2.343 - low, bevel=0.0015)
            if i == hob:
                kit.box(self.steel, x, wall + 0.2, low - 0.05, size - 0.02, 0.38, 0.05)
        kit.box(self.bulb, centre, wall + 0.3, 1.443, run - 0.1, 0.012, 0.006, bevel=0)
        self.herb(left + run - 0.14, -0.15, work, 0.9)
        board = Matrix.Translation((left + size * 1.5, wall + 0.05, work)) @ Matrix.Rotation(math.radians(9), 4, 'X')
        kit.box(self.oak, 0, 0, 0, 0.26, 0.018, 0.38, bevel=0.006, segments=3, matrix=board)
        kit.lathe(self.ceramic, left + size * 1.5 + 0.22, -0.12, work, [(0, 0), (0.04, 0), (0.045, 0.01), (0.045, 0.13), (0.04, 0.13), (0.04, 0.02), (0, 0.02)])

    def tap(self, x, y, z, height):
        kit, look = self.kit, self.steel
        kit.cylinder(look, x, y, z, 0.024, 0.03)
        kit.rod(look, (x, y, z), (x, y, z + height), 0.012)
        points = [(x, y + 0.075 - 0.075 * math.cos(a), z + height + 0.075 * math.sin(a)) for a in (i * math.pi / 10 for i in range(11))]
        for start, end in zip(points, points[1:]):
            kit.rod(look, start, end, 0.012)
        kit.rod(look, points[-1], (x, y + 0.15, z + height - 0.05), 0.012)
        kit.rod(look, (x, y, z + 0.06), (x + 0.075, y, z + 0.085), 0.007)

    def make_dining(self, w, d, room, number):
        kit = self.kit
        kit.box(self.oak, 0, 0, 0.72, w, d, 0.03, bevel=0.006, segments=3)
        for x in (-1, 1):
            for y in (-1, 1):
                kit.cylinder(self.oak, x * (w / 2 - 0.09), y * (d / 2 - 0.09), 0, 0.017, 0.72, top=0.028)
        for x in ((-w / 4, w / 4) if w > 1.05 else (0,)):
            for side in (-1, 1):
                if side < 0 or w > 0:
                    y = side * (d / 2 + 0.12)
                    if self.free(x, y, 0.42, 0.5, room, number, own='dining'):
                        self.chair(x, y, math.pi if side > 0 else 0)
        kit.lathe(self.ceramic, 0.05, 0, 0.75, [(0, 0), (0.06, 0), (0.13, 0.05), (0.15, 0.085), (0.143, 0.085), (0.12, 0.05), (0, 0.012)])
        for i in range(4):
            fruit = kit.lathe(self.accent, 0.05 + 0.05 * math.cos(i * 1.7), 0.05 * math.sin(i * 1.7), 0.775, [(0, 0), (0.028, 0.012), (0.036, 0.036), (0.028, 0.06), (0, 0.066)], sides=20)
            fruit['solid'] = False
        self.pendant = kit.matrix @ Vector((0, 0, 0))
        saved = kit.matrix
        kit.model('modern_ceiling_lamp_01', 0, 0, HEIGHT - 0.95)
        kit.at(saved)
        self.lights.append((kit.matrix @ Vector((0, 0, HEIGHT - 1.1)), 4))

    def chair(self, x, y, turn):
        """A light chair with an upholstered seat; it looks along +y before the turn."""
        kit, saved = self.kit, self.kit.matrix
        kit.at(saved @ Matrix.Translation((x, y, 0)) @ Matrix.Rotation(turn, 4, 'Z'))
        for side in (-1, 1):
            kit.rod(self.oak, (side * 0.2, 0.19, 0), (side * 0.175, 0.17, 0.44), 0.014)
            kit.rod(self.oak, (side * 0.205, -0.24, 0), (side * 0.18, -0.18, 0.44), 0.014)
            kit.rod(self.oak, (side * 0.18, -0.18, 0.44), (side * 0.17, -0.24, 0.8), 0.013)
        kit.cushion(self.sage, 0, 0, 0.42, 0.44, 0.43, 0.055, radius=0.026, puff=0.012, wrinkle=0.001)
        lean = Matrix.Translation((0, -0.225, 0.6)) @ Matrix.Rotation(math.radians(9), 4, 'X')
        kit.cushion(self.sage, 0, 0, 0, 0.42, 0.04, 0.23, radius=0.019, puff=0.006, wrinkle=0.001, matrix=lean)
        kit.at(saved)

    def make_tub(self, w, d, room, number):
        kit, wall = self.kit, 0.045
        kit.box(self.wet, 0, d / 2 - 0.012, 0, w, 0.024, 0.53, bevel=0)
        for side in (-1, 1):
            kit.box(self.wet, side * (w / 2 - 0.012), 0, 0, 0.024, d - 0.05, 0.53, bevel=0)
        # The rim and the bowl: rings of a rounded rectangle that get smaller towards the bottom.
        import bmesh
        from kit import finish, metre_uv
        bm, rings = bmesh.new(), []
        for inset, z, corner in ((0.0, 0.53, 0.02), (0.0, 0.565, 0.02), (wall, 0.567, 0.12), (wall + 0.012, 0.55, 0.14), (wall + 0.06, 0.25, 0.18), (wall + 0.12, 0.15, 0.2), (wall + 0.2, 0.135, 0.12)):
            a, b, ring = w / 2 - inset, d / 2 - inset, []
            r = min(corner, b * 0.95)
            for cx, cy, start in ((a - r, b - r, 0), (-a + r, b - r, 90), (-a + r, -b + r, 180), (a - r, -b + r, 270)):
                for i in range(9):
                    angle = math.radians(start + i * 11.25)
                    ring.append(bm.verts.new((cx + r * math.cos(angle), cy + r * math.sin(angle), z)))
            rings.append(ring)
        for low, high in zip(rings, rings[1:]):
            for i in range(len(low)):
                j = (i + 1) % len(low)
                bm.faces.new((low[i], low[j], high[j], high[i]))
        bm.faces.new(rings[-1])
        bmesh.ops.recalc_face_normals(bm, faces=bm.faces[:])
        metre_uv(bm)
        kit.add('tub', finish(bm), self.ceramic, smooth=50, solid=False)
        self.tap(-w / 2 + 0.12, -d / 2 + 0.08, 0.565, 0.08)
        kit.rod(self.steel, (-w / 2 + 0.3, -d / 2 + 0.03, 1.0), (-w / 2 + 0.3, -d / 2 + 0.03, 2.05), 0.01)
        kit.cylinder(self.steel, -w / 2 + 0.3, -d / 2 + 0.16, 2.0, 0.1, 0.012)
        kit.rod(self.steel, (-w / 2 + 0.3, -d / 2 + 0.03, 2.05), (-w / 2 + 0.3, -d / 2 + 0.16, 2.02), 0.009)
        kit.group = 'glass'
        kit.box(self.glass, -w / 2 + 0.4, d / 2 - 0.02, 0.57, 0.8, 0.008, 1.45, bevel=0)
        kit.group = 'furniture'

    def make_sink(self, w, d, room, number):
        kit = self.kit
        kit.box(self.oak, 0, 0, 0.32, w, d, 0.46, bevel=0.003)
        kit.box(self.dark, 0, d / 2, 0.548, w - 0.01, 0.004, 0.008, bevel=0)
        kit.box(self.white, 0, 0, 0.78, w + 0.01, d + 0.01, 0.025, bevel=0.005)
        kit.lathe(self.ceramic, 0, 0.02, 0.805, [(0, 0), (0.12, 0), (0.18, 0.05), (0.2, 0.115), (0.192, 0.117), (0.165, 0.05), (0.03, 0.022), (0, 0.022)], squash=min(1, (d - 0.04) / 0.4))
        self.tap(0, -d / 2 + 0.05, 0.8, 0.16)
        kit.cylinder(self.black_metal, 0, 0, 0, min(0.3, w * 0.48), 0.015, sides=72, matrix=Matrix.Translation((0, -d / 2 - 0.0, 1.5)) @ Matrix.Rotation(-math.pi / 2, 4, 'X'))
        kit.cylinder(self.mirror, 0, 0, 0, min(0.3, w * 0.48) - 0.012, 0.018, sides=72, matrix=Matrix.Translation((0, -d / 2 - 0.0, 1.5)) @ Matrix.Rotation(-math.pi / 2, 4, 'X'))

    def make_toilet(self, w, d, room, number):
        kit = self.kit
        kit.box(self.wet, 0, -d / 2 + 0.08, 0, w + 0.12, 0.16, 1.12, bevel=0.001)
        kit.box(self.white, 0, -d / 2 + 0.165, 0.92, 0.23, 0.008, 0.15, bevel=0.004)
        length = d - 0.17
        y = -d / 2 + 0.17 + length / 2
        shape = length / 0.36
        for look, profile in ((self.ceramic, [(0, 0.1), (0.09, 0.1), (0.125, 0.16), (0.165, 0.28), (0.18, 0.37), (0.178, 0.385), (0, 0.385)]), (self.white, [(0, 0.388), (0.18, 0.388), (0.184, 0.396), (0.182, 0.412), (0.17, 0.42), (0, 0.424)])):
            kit.lathe(look, 0, y, 0, profile, squash=shape)
        kit.box(self.ceramic, 0, y - length / 4, 0.14, 0.27, length / 2, 0.246, bevel=0.04, segments=5)

    def make_washer(self, w, d, room, number):
        kit = self.kit
        kit.box(self.white, 0, 0, 0.01, w - 0.01, d - 0.03, 0.84, bevel=0.01, segments=3)
        kit.box(self.dark, 0.08, d / 2 - 0.012, 0.755, w - 0.24, 0.006, 0.06)
        ring = Matrix.Translation((0, d / 2 - 0.02, 0.42)) @ Matrix.Rotation(-math.pi / 2, 4, 'X')
        kit.cylinder(self.steel, 0, 0, 0, 0.2, 0.03, matrix=ring, bevel=0.01)
        kit.cylinder(self.screen, 0, 0, 0.02, 0.155, 0.02, matrix=ring, bevel=0.008)
        kit.cushion(self.linen, 0, -0.05, 0.85, 0.36, 0.28, 0.07, radius=0.03, puff=0.01)
        kit.cushion(self.cover, 0, -0.05, 0.92, 0.35, 0.27, 0.06, radius=0.028, puff=0.01, seed=3)

    # --- small things --------------------------------------------------------------------------

    def free(self, x, y, w, d, room, number, own=None):
        """Whether a small thing in local coordinates stands inside the room and touches neither furniture nor a doorway."""
        points = [self.kit.matrix @ Vector((x + i * w / 2, y + j * d / 2, 0)) for i in (-1, 0, 1) for j in (-1, 0, 1)]
        for point in points:
            px, py = point.x, -point.y
            if not inside(room['polygon'], px, py):
                return False
            for piece in room['furniture']:
                if piece['name'] == own:
                    continue
                cx, cy = px - piece['center'][0], py - piece['center'][1]
                a = cx * piece['direction'][0] + cy * piece['direction'][1]
                b = cx * piece['normal'][0] + cy * piece['normal'][1]
                if abs(a) < piece['along'] / 2 and abs(b) < piece['deep'] / 2 and (own or True):
                    return False
            for opening in self.plan['openings']:
                if opening['type'] in ('window',):
                    continue
                cx, cy = px - opening['center'][0], py - opening['center'][1]
                a = cx * opening['direction'][0] + cy * opening['direction'][1]
                b = -cx * opening['direction'][1] + cy * opening['direction'][0]
                if abs(a) < opening['length'] / 2 and abs(b) < 0.8:
                    return False
        for surface in room['surfaces']:
            for point in points:
                cx, cy = point.x - surface['origin'][0], -point.y - surface['origin'][1]
                if cx * surface['normal'][0] + cy * surface['normal'][1] < -0.001:
                    # Behind this wall face; an L-shaped room may still have floor there.
                    along = cx * surface['direction'][0] + cy * surface['direction'][1]
                    if any(start - 0.01 <= along <= end + 0.01 for start, end in surface['parts']) and cx * surface['normal'][0] + cy * surface['normal'][1] > -0.25:
                        return False
        return True

    def decorate(self, room):
        kit, kind = self.kit, room['kind']
        kit.group = 'furniture'
        living = kind in ('living', 'kitchen_living')
        if living or kind in ('bedroom', 'kids'):
            for surface in room['surfaces']:
                for gap in surface['gaps']:
                    if gap['type'] in ('window', 'balcony'):
                        self.curtains(surface, gap, self.drape)
        for piece in room['furniture']:
            if piece['name'] in ('sofa', 'bed') and (piece['name'] == 'sofa' or piece['along'] > 1):
                self.picture(piece, 1.22 if piece['name'] == 'bed' else 1.2)
        if living or kind == 'bedroom':
            self.plant(room)

    def curtains(self, surface, gap, look):
        kit = self.kit
        start, end = gap['span']
        lows = [value for part in surface['parts'] for value in part]
        first, last = min(lows) + 0.04, max(lows) - 0.04
        left, right = max(first, start - 0.32), min(last, end + 0.32)
        middle = (left + right) / 2
        origin, direction = surface['origin'], surface['direction']
        kit.at(frame((origin[0] + direction[0] * middle, origin[1] + direction[1] * middle), surface['normal']))
        half = (right - left) / 2
        kit.rod(self.black_metal, (-half, 0.13, 2.6), (half, 0.13, 2.6), 0.011)
        for side in (-1, 1):
            kit.lathe(self.black_metal, side * half, 0.13, 2.58, [(0, 0), (0.018, 0.006), (0.022, 0.02), (0.018, 0.034), (0, 0.04)], sides=20)
            kit.rod(self.black_metal, (side * (half - 0.08), 0, 2.6), (side * (half - 0.08), 0.13, 2.6), 0.007)
            kit.curtain(look, side * (half - 0.01), side * (half - 0.36), 0.13, 0.015, 2.595, seed=side + 2)

    def picture(self, piece, low):
        kit = self.kit
        matrix = frame(piece['center'], piece['normal'])
        kit.at(matrix)
        y = -piece['deep'] / 2 - 0.02
        for index, x in enumerate((-0.36, 0.36)):
            if piece['along'] < 1.5:
                x, index = 0, 0
            kit.box(self.oak, x, y + 0.016, low, 0.54, 0.028, 0.74, bevel=0.002)
            kit.box(self.paper, x, y + 0.031, low + 0.018, 0.504, 0.002, 0.704, bevel=0)
            tone = self.art
            disc = Matrix.Translation((x, y + 0.0325, low + 0.37)) @ Matrix.Rotation(-math.pi / 2, 4, 'X')
            if index == 0:
                kit.cylinder(tone[0], 0.03, -0.1, 0, 0.12, 0.001, matrix=disc, bevel=0)
                kit.box(tone[1], x, y + 0.0335, low + 0.12, 0.34, 0.001, 0.18, bevel=0)
                kit.box(tone[2], x - 0.06, y + 0.0345, low + 0.12, 0.2, 0.001, 0.26, bevel=0)
            else:
                kit.box(tone[3], x + 0.05, y + 0.0335, low + 0.13, 0.22, 0.001, 0.42, bevel=0)
                kit.cylinder(tone[1], -0.06, 0.02, 0.001, 0.1, 0.001, matrix=disc, bevel=0)
                kit.cylinder(tone[0], 0.06, 0.1, 0.002, 0.055, 0.001, matrix=disc, bevel=0)
            if piece['along'] < 1.5:
                break

    def plant(self, room):
        """A big plant in the free corner that is closest to a window."""
        kit = self.kit
        windows = [o['center'] for o in self.plan['openings'] if o['type'] in ('window', 'balcony') and any(g['number'] == n for n, x in enumerate(self.plan['openings']) if x is o for s in room['surfaces'] for g in s['gaps'])]
        best = None
        for surface in room['surfaces']:
            for start, end in surface['parts']:
                for along in (start + 0.42, end - 0.42):
                    point = [surface['origin'][i] + surface['direction'][i] * along for i in (0, 1)]
                    kit.at(frame(point, surface['normal']))
                    if not self.free(0, 0.38, 0.5, 0.5, room, 0):
                        continue
                    score = min([math.dist(point, window) for window in windows] or [9])
                    if best is None or score < best[0]:
                        best = score, kit.matrix.copy()
        if best:
            kit.at(best[1])
            name, scale = ('potted_plant_01', 1.0) if room['kind'] != 'bedroom' else ('potted_plant_02', 0.8)
            kit.group = 'plants'
            kit.model(name, 0, 0.36, 0, scale=scale, limit=30000)


def inside(polygon, x, y):
    result = False
    for (ax, ay), (bx, by) in zip(polygon, polygon[1:] + polygon[:1]):
        if (ay > y) != (by > y) and x < (bx - ax) * (y - ay) / (by - ay) + ax:
            result = not result
    return result
