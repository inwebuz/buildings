"""Materials and primitives for Blender scenes that are built from floor plans.

Plan coordinates are metres, x goes right and y goes down; Blender gets (x, -y, z).
"""
import math
import os
import time

import bmesh
import bpy
import numpy as np
from mathutils import Matrix, Vector, noise

ASSETS = os.environ.get('RENDER_ASSETS') or os.path.join(os.path.dirname(__file__), '..', '..', 'storage', 'app', 'private', 'assets3d')
ASSETS = os.path.abspath(ASSETS)


def rgb(value):
    """'#rrggbb' as linear colour."""
    parts = [int(value[i:i + 2], 16) / 255 for i in (1, 3, 5)]
    return [p / 12.92 if p <= 0.04045 else ((p + 0.055) / 1.055) ** 2.4 for p in parts]


def setup(samples, width, height):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    scene = bpy.context.scene
    preferences = bpy.context.preferences.addons['cycles'].preferences
    scene.render.engine = 'CYCLES'
    for kind in ('CUDA', 'OPTIX'):
        preferences.compute_device_type = kind
        preferences.get_devices()
        devices = [device for device in preferences.devices if device.type == kind]
        if devices:
            for device in preferences.devices:
                device.use = device.type == kind
            scene.cycles.device = 'GPU'
            break
    # Leaves a part of the processor to the person at the computer.
    scene.render.threads_mode, scene.render.threads = 'FIXED', max(2, (os.cpu_count() or 4) - 2)
    scene.cycles.samples = samples
    scene.cycles.adaptive_threshold = 0.02
    scene.cycles.use_denoising = True
    scene.cycles.max_bounces = 10
    scene.cycles.diffuse_bounces = 6
    scene.cycles.sample_clamp_indirect = 6
    scene.cycles.caustics_reflective = scene.cycles.caustics_refractive = False
    scene.render.use_persistent_data = True
    scene.render.resolution_x, scene.render.resolution_y = width, height
    scene.view_settings.view_transform = 'AgX'
    scene.view_settings.look = 'AgX - Medium High Contrast'
    return scene


def save_web(source, target, width, quality=84):
    """The finished picture as WebP in two sizes: `target`.webp and `target`-small.webp."""
    scene = bpy.context.scene
    view, output = scene.view_settings, scene.render.image_settings
    before = view.view_transform, view.look, view.exposure, output.file_format
    view.view_transform, view.look, view.exposure = 'Standard', 'None', 0
    output.file_format, output.quality = 'WEBP', quality
    picture = bpy.data.images.load(source)
    ratio = picture.size[1] / picture.size[0]
    for suffix, size in (('', width), ('-small', width // 2)):
        picture.scale(size, round(size * ratio))
        picture.save_render(target + suffix + '.webp', scene=scene)
    bpy.data.images.remove(picture)
    view.view_transform, view.look, view.exposure, output.file_format = before


def sky(name, strength=1.0, turn=0.0, seen=None):
    """`seen` is the brightness of the view itself, when it differs from the light it gives."""
    world = bpy.data.worlds.new('sky')
    bpy.context.scene.world = world
    world.use_nodes = True
    nodes, links = world.node_tree.nodes, world.node_tree.links
    background = nodes['Background']
    background.inputs['Strength'].default_value = strength
    image = nodes.new('ShaderNodeTexEnvironment')
    image.image = bpy.data.images.load(os.path.join(ASSETS, 'hdris', name + '.hdr'), check_existing=True)
    mapping, coordinates = nodes.new('ShaderNodeMapping'), nodes.new('ShaderNodeTexCoord')
    mapping.inputs['Rotation'].default_value[2] = turn
    links.new(coordinates.outputs['Generated'], mapping.inputs['Vector'])
    links.new(mapping.outputs['Vector'], image.inputs['Vector'])
    links.new(image.outputs['Color'], background.inputs['Color'])
    if seen:
        path, choose = nodes.new('ShaderNodeLightPath'), nodes.new('ShaderNodeMapRange')
        choose.inputs['To Min'].default_value, choose.inputs['To Max'].default_value = strength, seen
        links.new(path.outputs['Is Camera Ray'], choose.inputs['Value'])
        links.new(choose.outputs['Result'], background.inputs['Strength'])
    return world


def dusk(strength=1.0):
    """A clear sky just after sunset: warm at the horizon, deep blue above."""
    world = bpy.data.worlds.new('dusk')
    bpy.context.scene.world = world
    world.use_nodes = True
    nodes, links = world.node_tree.nodes, world.node_tree.links
    nodes['Background'].inputs['Strength'].default_value = strength
    where, split, ramp = nodes.new('ShaderNodeTexCoord'), nodes.new('ShaderNodeSeparateXYZ'), nodes.new('ShaderNodeValToRGB')
    stops = ramp.color_ramp.elements
    stops[0].position, stops[1].position = 0.0, 0.75
    stops[0].color, stops[1].color = (*rgb('#f0a47c')[:3], 1), (*rgb('#2f4a7c')[:3], 1)
    for position, color in ((0.09, '#d9a3a0'), (0.28, '#7f8bb4')):
        stops.new(position).color = (*rgb(color)[:3], 1)
    links.new(where.outputs['Generated'], split.inputs['Vector'])
    links.new(split.outputs['Z'], ramp.inputs['Fac'])
    links.new(ramp.outputs['Color'], nodes['Background'].inputs['Color'])
    return world


def sun(direction, strength, color='#fff0dc', angle=1.2):
    data = bpy.data.lights.new('sun', 'SUN')
    data.energy, data.angle, data.color = strength, math.radians(angle), rgb(color)
    item = bpy.data.objects.new('sun', data)
    item.rotation_euler = Vector(direction).to_track_quat('Z', 'Y').to_euler()
    bpy.context.scene.collection.objects.link(item)
    return item


# --- materials ---------------------------------------------------------------------------------

_materials = {}


def _mean(image):
    pixels = np.empty(len(image.pixels), dtype=np.float32)
    image.pixels.foreach_get(pixels)
    colour = pixels.reshape(-1, 4)[::97, :3]
    # Pixels are sRGB encoded, shading is linear.
    return np.where(colour <= 0.04045, colour / 12.92, ((colour + 0.055) / 1.055) ** 2.4).mean(axis=0)


def material(name, color='#ffffff', roughness=0.5, metallic=0.0, texture=None, size=1.0, tint=None, keep=1.0, bump=1.0, turn=0.0,
             transmission=0.0, emission=0.0, coat=0.0, sheen=0.0, alpha=1.0, translucent=0.0):
    """`texture` is a Poly Haven set, `size` is how many metres it covers. `tint` recolours it and keeps its pattern."""
    if name in _materials:
        return _materials[name]
    result = bpy.data.materials.new(name)
    result.use_nodes = True
    nodes, links = result.node_tree.nodes, result.node_tree.links
    shader = nodes['Principled BSDF']
    shader.inputs['Base Color'].default_value = [*rgb(color), 1]
    shader.inputs['Roughness'].default_value = roughness
    shader.inputs['Metallic'].default_value = metallic
    shader.inputs['Transmission Weight'].default_value = transmission
    shader.inputs['Coat Weight'].default_value = coat
    shader.inputs['Sheen Weight'].default_value = sheen
    shader.inputs['Alpha'].default_value = alpha
    if emission:
        shader.inputs['Emission Color'].default_value = [*rgb(color), 1]
        shader.inputs['Emission Strength'].default_value = emission
    if texture:
        folder = os.path.join(ASSETS, 'textures', texture)
        coordinates, mapping = nodes.new('ShaderNodeUVMap'), nodes.new('ShaderNodeMapping')
        coordinates.uv_map = 'UVMap'
        mapping.inputs['Scale'].default_value = [1 / size] * 3
        mapping.inputs['Rotation'].default_value[2] = turn
        links.new(coordinates.outputs['UV'], mapping.inputs['Vector'])

        def image(file, data):
            node = nodes.new('ShaderNodeTexImage')
            node.image = bpy.data.images.load(os.path.join(folder, file), check_existing=True)
            if data:
                node.image.colorspace_settings.name = 'Non-Color'
            links.new(mapping.outputs['Vector'], node.inputs['Vector'])
            return node

        diffuse = image('diffuse.jpg', False)
        output = diffuse.outputs['Color']
        if tint:
            tone, multiply = nodes.new('ShaderNodeHueSaturation'), nodes.new('ShaderNodeMix')
            tone.inputs['Saturation'].default_value = keep
            links.new(output, tone.inputs['Color'])
            mean = _mean(diffuse.image)
            grey = mean.max()
            mean = grey + (mean - grey) * keep
            multiply.data_type, multiply.blend_type = 'RGBA', 'MULTIPLY'
            multiply.inputs['Factor'].default_value = 1
            multiply.clamp_factor = False
            links.new(tone.outputs['Color'], multiply.inputs[6])
            multiply.inputs[7].default_value = [*(np.array(rgb(tint)) / np.maximum(mean, 0.01)), 1]
            output = multiply.outputs[2]
        links.new(output, shader.inputs['Base Color'])
        if roughness is None or roughness == 0.5:
            links.new(image('rough.jpg', True).outputs['Color'], shader.inputs['Roughness'])
        normal = nodes.new('ShaderNodeNormalMap')
        normal.uv_map = 'UVMap'
        normal.inputs['Strength'].default_value = bump
        links.new(image('nor_gl.jpg', True).outputs['Color'], normal.inputs['Color'])
        links.new(normal.outputs['Normal'], shader.inputs['Normal'])
    if translucent:
        soft, mix = nodes.new('ShaderNodeBsdfTranslucent'), nodes.new('ShaderNodeMixShader')
        soft.inputs['Color'].default_value = [*rgb(color), 1]
        mix.inputs['Fac'].default_value = translucent
        links.new(shader.outputs['BSDF'], mix.inputs[1])
        links.new(soft.outputs['BSDF'], mix.inputs[2])
        links.new(mix.outputs['Shader'], nodes['Material Output'].inputs['Surface'])
    _materials[name] = result
    return result


def tile_material(name, color, grout, size, roughness=0.25, texture=None, shade=0.03):
    """Large tiles with thin joints; `size` is width and height in metres."""
    if name in _materials:
        return _materials[name]
    result = material(name, color=color, roughness=roughness)
    nodes, links = result.node_tree.nodes, result.node_tree.links
    shader = nodes['Principled BSDF']
    coordinates, brick = nodes.new('ShaderNodeUVMap'), nodes.new('ShaderNodeTexBrick')
    coordinates.uv_map = 'UVMap'
    brick.offset = 0
    base = rgb(color)
    brick.inputs['Color1'].default_value = [*base, 1]
    brick.inputs['Color2'].default_value = [*[c * (1 - shade * 3) for c in base], 1]
    brick.inputs['Mortar'].default_value = [*rgb(grout), 1]
    brick.inputs['Scale'].default_value = 1
    brick.inputs['Mortar Size'].default_value = 0.0018
    brick.inputs['Mortar Smooth'].default_value = 0.2
    brick.inputs['Brick Width'].default_value, brick.inputs['Row Height'].default_value = size
    links.new(coordinates.outputs['UV'], brick.inputs['Vector'])
    # Soft veins, so that the surface does not look like plastic.
    cloud, mix = nodes.new('ShaderNodeTexNoise'), nodes.new('ShaderNodeMix')
    cloud.inputs['Scale'].default_value, cloud.inputs['Detail'].default_value, cloud.inputs['Distortion'].default_value = 2.2, 9, 1.6
    ramp = nodes.new('ShaderNodeMapRange')
    ramp.inputs['To Min'].default_value, ramp.inputs['To Max'].default_value = 0.86, 1.06
    links.new(coordinates.outputs['UV'], cloud.inputs['Vector'])
    links.new(cloud.outputs['Fac'], ramp.inputs['Value'])
    mix.data_type, mix.blend_type = 'RGBA', 'MULTIPLY'
    mix.inputs['Factor'].default_value = 1
    links.new(brick.outputs['Color'], mix.inputs[6])
    links.new(ramp.outputs['Result'], mix.inputs[7])
    links.new(mix.outputs[2], shader.inputs['Base Color'])
    bump = nodes.new('ShaderNodeBump')
    bump.inputs['Strength'].default_value, bump.inputs['Distance'].default_value = 0.4, 0.002
    bump.invert = True
    links.new(brick.outputs['Fac'], bump.inputs['Height'])
    links.new(bump.outputs['Normal'], shader.inputs['Normal'])
    return result


def glass(name='glass', color='#eef5f4'):
    """Thin window glass: reflects, and lets light and shadows through without noise."""
    if name in _materials:
        return _materials[name]
    result = bpy.data.materials.new(name)
    result.use_nodes = True
    nodes, links = result.node_tree.nodes, result.node_tree.links
    nodes.remove(nodes['Principled BSDF'])
    clear, gloss, mix, fresnel = (nodes.new(kind) for kind in ('ShaderNodeBsdfTransparent', 'ShaderNodeBsdfGlossy', 'ShaderNodeMixShader', 'ShaderNodeLayerWeight'))
    clear.inputs['Color'].default_value = [*rgb(color), 1]
    gloss.inputs['Roughness'].default_value = 0.0
    # The same reflection on both faces. A real Fresnel node turns the inner face into a mirror and stops the sun.
    fresnel.inputs['Blend'].default_value = 0.5
    power, scale = nodes.new('ShaderNodeMath'), nodes.new('ShaderNodeMath')
    power.operation, scale.operation = 'POWER', 'MULTIPLY_ADD'
    power.inputs[1].default_value = 5
    scale.inputs[1].default_value, scale.inputs[2].default_value = 0.96, 0.04
    links.new(fresnel.outputs['Facing'], power.inputs[0])
    links.new(power.outputs[0], scale.inputs[0])
    links.new(scale.outputs[0], mix.inputs['Fac'])
    links.new(clear.outputs['BSDF'], mix.inputs[1])
    links.new(gloss.outputs['BSDF'], mix.inputs[2])
    links.new(mix.outputs['Shader'], nodes['Material Output'].inputs['Surface'])
    _materials[name] = result
    return result


# --- geometry ----------------------------------------------------------------------------------

def frame(center, normal, bottom=0.0):
    """Local axes of a thing on the plan: x runs along the wall, y looks into the room, z is up."""
    y = Vector((normal[0], -normal[1], 0)).normalized()
    x = Vector((y.y, -y.x, 0))
    return Matrix.Translation((center[0], -center[1], bottom)) @ Matrix((x, y, (0, 0, 1))).transposed().to_4x4()


class Kit:
    """Adds parts in the current local frame. `group` is stored on every part."""

    def __init__(self):
        self.matrix = Matrix()
        self.group = 'shell'
        self._library = {}

    def at(self, matrix):
        self.matrix = matrix
        return self

    def add(self, name, mesh, look, smooth=None, matrix=None, solid=True):
        item = bpy.data.objects.new(name, mesh)
        if look:
            mesh.materials.append(look)
        if smooth is not None:
            mesh.shade_smooth()
            mesh.set_sharp_from_angle(angle=math.radians(smooth))
        item.matrix_world = self.matrix @ (matrix or Matrix())
        item['group'], item['solid'] = self.group, solid
        bpy.context.scene.collection.objects.link(item)
        return item

    def box(self, look, x, y, z, w, d, h, bevel=0.004, segments=2, matrix=None):
        """x and y are the centre, z is the bottom."""
        bm = bmesh.new()
        bmesh.ops.create_cube(bm, size=1)
        for vertex in bm.verts:
            vertex.co = Vector((vertex.co.x * w, vertex.co.y * d, vertex.co.z * h))
        bevel = min(bevel, w / 2.2, d / 2.2, h / 2.2)
        if bevel > 0.0005:
            bmesh.ops.bevel(bm, geom=bm.edges[:], offset=bevel, segments=segments, profile=0.7, affect='EDGES')
        metre_uv(bm, Vector((x, y, z)))
        mesh = finish(bm)
        place = (matrix or Matrix()) @ Matrix.Translation((x, y, z + h / 2))
        return self.add('box', mesh, look, smooth=40, matrix=place)

    def slab(self, look, polygon, bottom, height, name='slab'):
        """An extruded plan polygon, always in plan coordinates."""
        bm = bmesh.new()
        face = bm.faces.new([bm.verts.new((x, -y, bottom)) for x, y in polygon])
        if face.normal.z == 0:
            face.normal_update()
        top = bmesh.ops.extrude_face_region(bm, geom=[face])
        bmesh.ops.translate(bm, vec=(0, 0, height), verts=[v for v in top['geom'] if isinstance(v, bmesh.types.BMVert)])
        bmesh.ops.recalc_face_normals(bm, faces=bm.faces[:])
        metre_uv(bm)
        saved, self.matrix = self.matrix, Matrix()
        item = self.add(name, finish(bm), look)
        self.matrix = saved
        return item

    def cylinder(self, look, x, y, z, radius, height, top=None, sides=40, matrix=None, bevel=0.003):
        bm = bmesh.new()
        bmesh.ops.create_cone(bm, cap_ends=True, segments=sides, radius1=radius, radius2=radius if top is None else top, depth=height)
        if bevel:
            rims = [edge for edge in bm.edges if abs(edge.verts[0].co.z - edge.verts[1].co.z) < 1e-6]
            bmesh.ops.bevel(bm, geom=rims, offset=min(bevel, radius / 3, height / 3), segments=2, affect='EDGES')
        metre_uv(bm)
        place = (matrix or Matrix()) @ Matrix.Translation((x, y, z + height / 2))
        return self.add('cylinder', finish(bm), look, smooth=40, matrix=place)

    def rod(self, look, start, end, radius, sides=16):
        start, end = Vector(start), Vector(end)
        turn = (end - start).to_track_quat('Z', 'Y').to_matrix().to_4x4()
        return self.cylinder(look, 0, 0, 0, radius, (end - start).length, sides=sides, matrix=Matrix.Translation(start) @ turn, bevel=0)

    def lathe(self, look, x, y, z, profile, sides=48, squash=1.0):
        """Turns a profile [(radius, height), ...] around the vertical axis."""
        bm = bmesh.new()
        rings = []
        for radius, height in profile:
            rings.append([bm.verts.new((math.cos(a) * radius, math.sin(a) * radius * squash, height)) for a in (i * math.tau / sides for i in range(sides))])
        for low, high in zip(rings, rings[1:]):
            for i in range(sides):
                bm.faces.new((low[i], low[(i + 1) % sides], high[(i + 1) % sides], high[i]))
        bmesh.ops.remove_doubles(bm, verts=bm.verts[:], dist=1e-5)
        bmesh.ops.recalc_face_normals(bm, faces=bm.faces[:])
        metre_uv(bm)
        return self.add('lathe', finish(bm), look, smooth=35, matrix=Matrix.Translation((x, y, z)), solid=False)

    def cushion(self, look, x, y, z, w, d, h, radius=0.06, puff=0.03, wrinkle=0.004, matrix=None, seed=0):
        """A rounded, slightly inflated block of foam."""
        bm = bmesh.new()
        bmesh.ops.create_cube(bm, size=2)
        bmesh.ops.subdivide_edges(bm, edges=bm.edges[:], cuts=13, use_grid_fill=True)
        half = Vector((w / 2, d / 2, h / 2))
        radius = min(radius, *(value * 0.98 for value in half))
        inner = half - Vector((radius,) * 3)
        uv = bm.loops.layers.uv.new('UVMap')
        for face in bm.faces:
            axis = max(range(3), key=lambda i: abs(face.normal[i]))
            for loop in face.loops:
                point = Vector([c * s for c, s in zip(loop.vert.co, half)])
                loop[uv].uv = [point[i] for i in range(3) if i != axis]
        for vertex in bm.verts:
            u, v, t = vertex.co
            # Rows of vertices gather near the edges, where the rounding is.
            point = Vector([math.copysign(abs(c) ** 0.7, c) * s for c, s in zip(vertex.co, half)])
            core = Vector([max(-i, min(i, c)) for c, i in zip(point, inner)])
            offset = point - core
            if offset.length > 1e-6:
                point = core + offset.normalized() * radius
            swell = Vector((u * (1 - v ** 4) * (1 - t ** 4) * 0.4, v * (1 - u ** 4) * (1 - t ** 4) * 0.4, t * (1 - u ** 4) * (1 - v ** 4))) * puff
            ripple = noise.noise(Vector((point.x * 5 + seed * 7.3, point.y * 5, point.z * 5))) * wrinkle * 2
            vertex.co = point + swell + point.normalized() * ripple
        place = (matrix or Matrix()) @ Matrix.Translation((x, y, z + h / 2))
        return self.add('cushion', finish(bm), look, smooth=80, matrix=place)

    def pillow(self, look, w, h, thick, matrix, seed=0):
        """Lies in the local xy plane."""
        bm = bmesh.new()
        count = 26
        uv = bm.loops.layers.uv.new('UVMap')
        for side in (1, -1):
            grid = {}
            for i in range(count + 1):
                for j in range(count + 1):
                    u, v = i / count * 2 - 1, j / count * 2 - 1
                    body = max(0, (1 - u ** 4) * (1 - v ** 4)) ** 0.55
                    pinch = 1 - 0.07 * (1 - abs(v) ** 2) * abs(u) ** 3, 1 - 0.07 * (1 - abs(u) ** 2) * abs(v) ** 3
                    fold = noise.noise(Vector((u * 2.4 + seed * 3.1, v * 2.4, side))) * 0.16 * body
                    grid[i, j] = bm.verts.new((u * w / 2 * pinch[0], v * h / 2 * pinch[1], side * thick / 2 * body * (1 + fold)))
            for i in range(count):
                for j in range(count):
                    corners = [(i, j), (i + 1, j), (i + 1, j + 1), (i, j + 1)]
                    face = bm.faces.new([grid[c] for c in (corners if side > 0 else corners[::-1])])
                    for loop, (a, b) in zip(face.loops, corners if side > 0 else corners[::-1]):
                        loop[uv].uv = (a / count * w, b / count * h)
        bmesh.ops.remove_doubles(bm, verts=bm.verts[:], dist=1e-4)
        return self.add('pillow', finish(bm), look, smooth=80, matrix=matrix)

    def curtain(self, look, x0, x1, y, bottom, top, waves=None, depth=0.045, seed=0, detail=(10, 14)):
        """A hanging cloth with folds that get looser towards the floor."""
        width = abs(x1 - x0)
        waves = waves or max(3, round(width / 0.11))
        columns, rows = waves * detail[0], detail[1]
        bm = bmesh.new()
        uv = bm.loops.layers.uv.new('UVMap')
        grid = {}
        for i in range(columns + 1):
            for j in range(rows + 1):
                s, t = i / columns, j / rows
                loose = 1 + 0.5 * (1 - t) * noise.noise(Vector((s * waves * 0.6, seed * 5.7, 0)))
                sway = noise.noise(Vector((s * 6 + seed, t * 1.4, 3))) * 0.02 * (1 - t)
                grid[i, j] = bm.verts.new((x0 + (x1 - x0) * s + sway, y + math.sin(s * waves * math.tau + sway * 20) * depth * loose, bottom + (top - bottom) * t))
        for i in range(columns):
            for j in range(rows):
                corners = [(i, j), (i + 1, j), (i + 1, j + 1), (i, j + 1)]
                face = bm.faces.new([grid[c] for c in corners])
                for loop, (a, b) in zip(face.loops, corners):
                    loop[uv].uv = (a / columns * width * 1.7, b / rows * (top - bottom))
        return self.add('curtain', finish(bm), look, smooth=180, solid=False)

    def model(self, name, x, y, z=0.0, turn=0.0, scale=1.0, parts=None, limit=9000, tint=None):
        """A Poly Haven model by its middle. `parts` picks objects by a piece of the name; heavy meshes are thinned to `limit`."""
        key = (name, parts, limit)
        if key not in self._library:
            before = set(bpy.data.objects)
            bpy.ops.import_scene.gltf(filepath=os.path.join(ASSETS, 'models', name, name + '.gltf'))
            fresh = [item for item in bpy.data.objects if item not in before]
            bpy.context.view_layer.update()
            chosen = []
            for item in fresh:
                if item.type == 'MESH' and (not parts or any(part in item.name for part in parts)):
                    chosen.append((item.name, item.data.copy(), item.matrix_world.copy()))
            for item in fresh:
                bpy.data.objects.remove(item)
            points = [matrix @ vertex.co for _, mesh, matrix in chosen for vertex in mesh.vertices]
            middle = Matrix.Translation((-(min(p.x for p in points) + max(p.x for p in points)) / 2, -(min(p.y for p in points) + max(p.y for p in points)) / 2, -min(p.z for p in points)))
            for index, (_, mesh, matrix) in enumerate(chosen):
                mesh.transform(middle @ matrix)
                for layer in list(mesh.uv_layers)[1:]:
                    mesh.uv_layers.remove(layer)
                if mesh.uv_layers:
                    mesh.uv_layers[0].name = 'UVMap'
                if limit and len(mesh.polygons) > limit:
                    thin(mesh, limit / len(mesh.polygons))
            self._library[key] = [mesh for _, mesh, _ in chosen]
        place = Matrix.Translation((x, y, z)) @ Matrix.Rotation(turn, 4, 'Z') @ Matrix.Scale(scale, 4)
        return [self.add(name, mesh.copy(), None, matrix=place, solid=False) for mesh in self._library[key]]

    def blanket(self, look, w, d, z, hang, x=0.0, y=0.0, lift=0.03, seed=1):
        """A cover that really falls over a block of the size w x d whose top is at z."""
        scene = bpy.context.scene
        matrix, self.matrix = self.matrix, Matrix()
        far = Matrix.Translation((0, 0, 500))
        block = self.box(None, 0, 0, z - 0.6, w, d, 0.6, bevel=0.05, segments=4, matrix=far)
        block.modifiers.new('hit', 'COLLISION')
        block.collision.thickness_outer = 0.012
        block.collision.cloth_friction = 12
        bm = bmesh.new()
        width, depth = w + hang * 2, d * 0.72 + hang
        nx, ny = round(width / 0.032), round(depth / 0.032)
        uv = bm.loops.layers.uv.new('UVMap')
        grid = {}
        for i in range(nx + 1):
            for j in range(ny + 1):
                px, py = (i / nx - 0.5) * width, d / 2 + hang - j / ny * depth
                grid[i, j] = bm.verts.new((px, py, z + 0.05 + 0.03 * noise.noise(Vector((px * 3 + seed, py * 3, 0)))))
        for i in range(nx):
            for j in range(ny):
                corners = [(i, j), (i, j + 1), (i + 1, j + 1), (i + 1, j)]
                face = bm.faces.new([grid[c] for c in corners])
                for loop, (a, b) in zip(face.loops, corners):
                    loop[uv].uv = (a / nx * width, b / ny * depth)
        sheet = self.add('blanket', finish(bm), look, smooth=180, matrix=far)
        cloth = sheet.modifiers.new('cloth', 'CLOTH')
        cloth.settings.quality = 6
        cloth.settings.mass = 0.4
        cloth.settings.tension_stiffness = cloth.settings.compression_stiffness = 12
        cloth.settings.bending_stiffness = 1.4
        cloth.settings.air_damping = 2
        cloth.collision_settings.distance_min = 0.012
        cloth.point_cache.frame_start, cloth.point_cache.frame_end = 1, 45
        for number in range(1, 46):
            scene.frame_set(number)
        shaped = bpy.data.meshes.new_from_object(sheet.evaluated_get(bpy.context.evaluated_depsgraph_get()))
        bpy.data.objects.remove(sheet)
        bpy.data.objects.remove(block)
        scene.frame_set(1)
        self.matrix = matrix
        item = self.add('blanket', shaped, None, smooth=180, matrix=Matrix.Translation((x, y, 0)), solid=False)
        thick = item.modifiers.new('thick', 'SOLIDIFY')
        thick.thickness, thick.offset = lift, 1
        apply_modifiers(item)
        # Soft creases that the coarse simulation cannot show.
        for vertex in item.data.vertices:
            p = vertex.co
            crease = noise.noise(Vector((p.x * 3.2 + seed, p.y * 7, p.z * 5))) * 0.011 + noise.noise(Vector((p.x * 11, p.y * 6 + seed, p.z * 9))) * 0.004
            vertex.co = p + vertex.normal * crease
        return item


def finish(bm):
    mesh = bpy.data.meshes.new('mesh')
    bm.to_mesh(mesh)
    bm.free()
    return mesh


def metre_uv(bm, shift=None):
    """Texture coordinates in metres, projected along the nearest axis. The longer side of a part gets the grain."""
    uv = bm.loops.layers.uv.get('UVMap') or bm.loops.layers.uv.new('UVMap')
    shift = shift or Vector((0, 0, 0))
    shift = Vector((shift.x * 1.37 + shift.y * 0.71, shift.y * 1.13 + shift.z * 0.57, shift.z * 0.91))
    bm.normal_update()
    size = [max(v.co[i] for v in bm.verts) - min(v.co[i] for v in bm.verts) for i in range(3)]
    for face in bm.faces:
        axis = max(range(3), key=lambda i: abs(face.normal[i]))
        first, second = [i for i in range(3) if i != axis]
        if size[second] > size[first] and axis != 2:
            first, second = second, first
        for loop in face.loops:
            point = loop.vert.co + shift
            loop[uv].uv = (point[first], point[second])


def thin(mesh, ratio):
    item = bpy.data.objects.new('thin', mesh)
    bpy.context.scene.collection.objects.link(item)
    item.modifiers.new('thin', 'DECIMATE').ratio = ratio
    result = bpy.data.meshes.new_from_object(item.evaluated_get(bpy.context.evaluated_depsgraph_get()))
    bm = bmesh.new()
    bm.from_mesh(result)
    bm.to_mesh(mesh)
    bm.free()
    bpy.data.objects.remove(item)


def apply_modifiers(item):
    mesh = bpy.data.meshes.new_from_object(item.evaluated_get(bpy.context.evaluated_depsgraph_get()))
    item.modifiers.clear()
    item.data = mesh


# --- baking ------------------------------------------------------------------------------------

# Shine depends on where one looks from, so it cannot be a part of the picture.
PASSES = {'DIRECT', 'INDIRECT', 'DIFFUSE', 'EMIT'}


def bake(item, size, samples):
    """The light on every surface as one picture. Returns the image, still linear."""
    scene = bpy.context.scene
    image = bpy.data.images.new(item.name, size, size, float_buffer=True)
    for slot in item.material_slots:
        nodes = slot.material.node_tree.nodes
        node = nodes.get('bake') or nodes.new('ShaderNodeTexImage')
        node.name, node.image = 'bake', image
        nodes.active = node
    bpy.ops.object.select_all(action='DESELECT')
    item.select_set(True)
    bpy.context.view_layer.objects.active = item
    scene.cycles.samples = samples
    started = time.time()
    bpy.ops.object.bake(type='COMBINED', pass_filter=PASSES, margin=max(3, size // 512), use_clear=True)
    print('BAKED', item.name, size, len(item.data.polygons), 'faces', round(time.time() - started), 's', flush=True)
    return image


def bake_corners(item, folder, samples):
    """Leaves and railings are too small for a picture: every corner keeps its own colour instead."""
    scene, mesh = bpy.context.scene, item.data
    bpy.ops.object.select_all(action='DESELECT')
    item.select_set(True)
    bpy.context.view_layer.objects.active = item
    mesh.color_attributes.active_color = mesh.color_attributes.new('Color', 'FLOAT_COLOR', 'POINT')
    scene.cycles.samples = samples
    bpy.ops.object.bake(type='COMBINED', pass_filter=PASSES, target='VERTEX_COLORS')
    layer = mesh.color_attributes['Color']
    values = np.empty(len(layer.data) * 4, dtype=np.float32)
    layer.data.foreach_get('color', values)
    # The same film look as on the pictures.
    width = 256
    height = -(-len(layer.data) // width)
    image = bpy.data.images.new('plants', width, height, float_buffer=True)
    padded = np.zeros(width * height * 4, dtype=np.float32)
    padded[:len(values)] = values
    padded[3::4] = 1
    image.pixels = padded
    path = os.path.join(folder, 'plants.png')
    scene.render.image_settings.file_format = 'PNG'
    image.save_render(path, scene=scene)
    seen = bpy.data.images.load(path)
    values = np.array(seen.pixels[:len(values)], dtype=np.float32)
    values = np.where(values <= 0.04045, values / 12.92, ((values + 0.055) / 1.055) ** 2.4).astype(np.float32)
    values[3::4] = 1
    layer.data.foreach_set('color', values)
    bpy.data.images.remove(seen)
    os.remove(path)


def bake_shot(item, target, center, reach, size, samples):
    """A flat thing baked with its own top view as the texture coordinates. Saved in two sizes."""
    scene, output = bpy.context.scene, bpy.context.scene.render.image_settings
    image = bake(item, size, samples)
    output.file_format, output.quality = 'WEBP', 55
    for suffix, width in (('', size), ('-small', size // 2)):
        image.scale(width, width)
        image.save_render(target + suffix + '.webp', scene=scene)
    bpy.data.images.remove(image)
