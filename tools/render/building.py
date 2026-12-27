"""Blender entry: photos of the buildings and their model for the browser.

blender -b --python building.py -- scene.json output-folder photos|model [quality] [only]
"""
import json
import math
import os
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import bpy
import numpy as np
from mathutils import Matrix, Vector

import kit
from facade import LEAN, Facade, Yard, tree_meshes

source, folder, mode, *rest = sys.argv[sys.argv.index('--') + 1:]
quality = float(rest[0]) if rest else 1.0
only = rest[1] if len(rest) > 1 else None
data = json.load(open(source, encoding='utf-8'))
os.makedirs(folder, exist_ok=True)

for block in data['blocks']:
    block['matrix'] = Matrix.Translation((block['position'][0], -block['position'][1], 0)) @ Matrix.Rotation(-math.radians(block['rotation']), 4, 'Z') \
        @ Matrix.Translation((block['offset'][0], -block['offset'][1], 0))
    outline = data['plans'][str(block['floors'][0]['plan'])]['outline']
    world = [block['matrix'] @ Vector((x, -y, 0)) for x, y in outline]
    block['corners'] = [[p.x, -p.y] for p in world]
    block['center'] = [sum(p[i] for p in block['corners']) / len(world) for i in (0, 1)]
    block['top'] = len(block['floors']) * block['height']


def join(items, name):
    bpy.ops.object.select_all(action='DESELECT')
    for item in items:
        item.select_set(True)
    bpy.context.view_layer.objects.active = items[0]
    bpy.ops.object.join()
    whole = bpy.context.view_layer.objects.active
    bpy.ops.object.transform_apply(location=True, rotation=True, scale=True)
    whole.name = name
    return whole


def module(build, name):
    """Runs a builder and returns its parts joined by group, in plan coordinates."""
    before = set(bpy.data.objects)
    build()
    fresh = [o for o in bpy.data.objects if o not in before]
    # Joining deletes objects, so they are sorted before that.
    groups = {}
    for item in fresh:
        groups.setdefault(item['group'], []).append(item)
    return {group: join(items, f'{name}-{group}') for group, items in groups.items()}


def repeat(parts, matrix):
    for part in parts.values():
        copy = bpy.data.objects.new(part.name, part.data)
        copy.matrix_world = matrix
        bpy.context.scene.collection.objects.link(copy)


def build_blocks(evening=False, light=False):
    """Every storey is one of a few modules. The first use of a module stays editable: it is the one that gets baked."""
    facade, modules = Facade(evening, light), {}
    kinds = {}
    for tone, block in enumerate(data['blocks']):
        floors = block['floors']
        attic = len(floors) if len(floors) < 3 else len(floors) - 1
        for index, floor in enumerate(floors):
            plan = str(floor['plan'])
            if index == 0:
                style, variant = 'ground', 0
            elif index >= attic:
                style, variant = 'mansard', 0
            else:
                # Storeys go in pairs; one left without a pair stands on its own.
                style = ('low' if index % 2 else 'high') if index % 2 == 0 or index + 1 < attic else 'single'
                variant = (index - 1) // 2 % (2 if evening else 1)
            key = f"{block['id']}-{plan}-{style}{variant or ''}"
            matrix = block['matrix'] @ Matrix.Translation((0, 0, index * block['height']))
            kinds.setdefault(key, []).append((matrix, floor['number'], block, plan, style, tone))
        kinds[f"{block['id']}-roof"] = [(block['matrix'] @ Matrix.Translation((0, 0, block['top'])), None, block, str(floors[-1]['plan']), 'roof', tone)]
    for number, (key, uses) in enumerate(kinds.items()):
        _, _, block, plan, style, tone = uses[0]
        if style == 'roof':
            parts = module(lambda: facade.roof(data['plans'][plan]), key)
        else:
            parts = module(lambda: facade.storey(data['plans'][plan], block['height'], style, number * 7 + 1, tone), key)
        # A storey in the middle of the building has typical light.
        main = uses[len(uses) // 2]
        for use in uses:
            if use is not main:
                repeat(parts, use[0])
        for part in parts.values():
            part.matrix_world = main[0]
        modules[key] = {'parts': parts, 'matrix': main[0], 'floors': [use[1] for use in uses if use[1]], 'block': block['id'], 'roof': style == 'roof', 'lean': LEAN if style == 'mansard' else 0}
    return modules


def camera(position, target, hfov, tall=False):
    view = bpy.data.cameras.new('camera')
    view.sensor_fit, view.angle, view.clip_end = 'HORIZONTAL', math.radians(hfov), 2000
    item = bpy.data.objects.new('camera', view)
    item.location = position
    item.rotation_euler = (Vector(target) - Vector(position)).to_track_quat('-Z', 'Y').to_euler()
    bpy.context.scene.collection.objects.link(item)
    bpy.context.scene.camera = item


def shoot(name):
    scene = bpy.context.scene
    started = time.time()
    path = os.path.join(folder, name + '.png')
    scene.render.image_settings.file_format, scene.render.filepath = 'PNG', path
    bpy.ops.render.render(write_still=True)
    kit.save_web(path, os.path.join(folder, name), 1920)
    os.remove(path)
    print('SHOT', name, round(time.time() - started), 's', flush=True)


if mode == 'photos':
    scene = kit.setup(int(128 * quality), 1920, 1200)
    scene.render.resolution_percentage = int(100 * min(1, quality ** 0.5))
    started = time.time()
    evening = only == 'evening'
    build_blocks(evening)
    yard = Yard(data['blocks'])
    yard.build(kit.Kit())
    tree, _ = tree_meshes(leaves=0)
    for x, y, size, turn in yard.trees:
        item = bpy.data.objects.new('tree', tree)
        item.matrix_world = Matrix.Translation((x, -y, -0.03)) @ Matrix.Rotation(turn * 6, 4, 'Z') @ Matrix.Scale(size, 4)
        scene.collection.objects.link(item)
    # A belt of trees hides the end of the lawn.
    for i in range(150):
        angle, distance = i * 2.39996, yard.reach * (1.12 + (i * 37 % 34) / 100)
        x, y = yard.center[0] + math.cos(angle) * distance, yard.center[1] + math.sin(angle) * distance
        if abs(y - yard.road) < 8:
            continue
        item = bpy.data.objects.new('tree', tree)
        item.matrix_world = Matrix.Translation((x, -y, -0.1)) @ Matrix.Rotation(i, 4, 'Z') @ Matrix.Scale(2.2 + (i * 13 % 10) / 10, 4)
        scene.collection.objects.link(item)
    print('BUILT', round(time.time() - started), 's', flush=True)
    top = max(block['top'] for block in data['blocks'])
    cx, cy = yard.center
    if evening:
        kit.dusk(0.55)
        kit.sun((-0.9, -0.5, 0.16), 0.35, color='#ffa070', angle=8)
        for x, y, z in yard.lights:
            lamp = bpy.data.lights.new('street', 'POINT')
            lamp.energy, lamp.color, lamp.shadow_soft_size = 260, kit.rgb('#ffc98a')[:3], 0.15
            item = bpy.data.objects.new('street', lamp)
            item.location = (x, -y, z)
            scene.collection.objects.link(item)
        scene.view_settings.exposure = 1.15
    else:
        kit.sky('kloofendal_48d_partly_cloudy_puresky', 0.95, turn=2.2, seen=1.7)
        kit.sun((-0.62, -0.62, 0.62), 3.0, angle=0.6)
        scene.view_settings.exposure = -0.1
    r = yard.radius
    views = {
        'day': ((cx - r * 0.95, -(cy + r * 1.75), 9), (cx + 2, -cy, top * 0.43), 52),
        'air': ((cx - r * 1.75, -(cy + r * 2.3), top * 1.9), (cx, -cy, top * 0.42), 46),
        'evening': ((cx - r * 0.95, -(cy + r * 1.75), 9), (cx + 2, -cy, top * 0.43), 52),
    }
    for name in ([only] if only else ['day', 'air']):
        camera(*views[name])
        shoot(name)


def unwrap(item):
    layer = item.data.uv_layers.new(name='atlas')
    item.data.uv_layers.active = layer
    bpy.ops.object.select_all(action='DESELECT')
    item.select_set(True)
    bpy.context.view_layer.objects.active = item
    bpy.ops.object.mode_set(mode='EDIT')
    bpy.ops.mesh.select_all(action='SELECT')
    bpy.ops.uv.smart_project(angle_limit=math.radians(60), island_margin=0.0012, scale_to_bounds=False, correct_aspect=False)
    bpy.ops.object.mode_set(mode='OBJECT')


if mode == 'model':
    samples = int(only) if only else 24
    scene = kit.setup(samples, 64, 64)
    modules = build_blocks(light=True)
    yard = Yard(data['blocks'])
    lawn = module(lambda: yard.build(kit.Kit()), 'yard')
    full, small = tree_meshes()
    for x, y, size, turn in yard.trees:
        item = bpy.data.objects.new('tree-full', full)
        item.matrix_world = Matrix.Translation((x, -y, -0.03)) @ Matrix.Rotation(turn, 4, 'Z') @ Matrix.Scale(size, 4)
        scene.collection.objects.link(item)
    kit.sky('kloofendal_48d_partly_cloudy_puresky', 1.1, turn=2.2)
    kit.sun((-0.62, -0.62, 0.62), 2.8, angle=1.2)
    for look in bpy.data.materials:
        shader = look.node_tree and look.node_tree.nodes.get('Principled BSDF')
        if shader:
            shader.inputs['Metallic'].default_value = 0
    settings, keep = scene.render.image_settings, []
    settings.color_mode = 'RGB'

    def picture(item, name, size):
        image = kit.bake(item, size, samples)
        settings.file_format, settings.quality = 'WEBP', 84
        for suffix, width in (('', size), ('-small', size // 2)):
            image.scale(width, width)
            image.save_render(os.path.join(folder, name + suffix + '.webp'), scene=scene)
        bpy.data.images.remove(image)

    for key, item in modules.items():
        shell = item['parts']['shell']
        # Storeys share their mesh with the copies above and below; the copies stay as they are and give the right light.
        shell.data = shell.data.copy()
        unwrap(shell)
        picture(shell, key, int((1024 if item['roof'] else 2048) * quality))
        for part in item['parts'].values():
            keep.append(part)

    # The yard is a flat picture seen from above.
    site = lawn['site']
    layer = site.data.uv_layers.new(name='atlas')
    site.data.uv_layers.active = layer
    reach = yard.reach
    for loop in site.data.loops:
        p = site.data.vertices[loop.vertex_index].co
        layer.data[loop.index].uv = ((p.x - yard.center[0]) / reach / 2 + 0.5, (p.y + yard.center[1]) / reach / 2 + 0.5)
    import bmesh
    bm = bmesh.new()
    bm.from_mesh(site.data)
    bmesh.ops.delete(bm, geom=[f for f in bm.faces if f.normal.z < 0.5], context='FACES')
    bm.to_mesh(site.data)
    bm.free()
    kit.bake_shot(site, os.path.join(folder, 'site'), yard.center, reach, int(4096 * quality), samples)

    kit.bake_corners(lawn['props'], folder, samples)
    keep.append(lawn['props'])
    tree = bpy.data.objects.new('tree', small)
    # The sample tree stands apart, on a sunny place.
    spot = Matrix.Translation((yard.center[0] - reach * 1.2, -yard.center[1] + reach * 0.4, 0))
    tree.matrix_world = spot
    scene.collection.objects.link(tree)
    kit.bake_corners(tree, folder, samples * 2)
    keep.append(tree)

    # The sky behind the house and in the glass.
    sky = bpy.data.images.load(os.path.join(kit.ASSETS, 'hdris', 'kloofendal_48d_partly_cloudy_puresky.hdr'))
    scene.view_settings.exposure, settings.file_format, settings.quality = 0.75, 'WEBP', 80
    for suffix, width in (('', 4096), ('-small', 1024)):
        sky.scale(width, width // 2)
        sky.save_render(os.path.join(folder, 'sky' + suffix + '.webp'), scene=scene)
    scene.view_settings.exposure = 0

    bpy.ops.object.select_all(action='DESELECT')
    for part in keep:
        # The shape is already in the coordinates of its plan; only its place on the site goes away.
        part.matrix_world = Matrix()
        part.data.materials.clear()
        layers = part.data.uv_layers
        if 'atlas' in layers:
            layers.remove(layers['UVMap'])
        else:
            while layers:
                layers.remove(layers[0])
        part.select_set(True)
    lawn['props'].name = 'props'
    bpy.ops.export_scene.gltf(filepath=os.path.join(folder, 'model.glb'), use_selection=True, export_materials='NONE', export_normals=False,
                              export_vertex_color='ACTIVE', export_active_vertex_color_when_no_material=True,
                              export_draco_mesh_compression_enable=True, export_draco_mesh_compression_level=7, export_draco_position_quantization=14, export_draco_texcoord_quantization=13)
    json.dump({
        'modules': [{'key': key, 'block': item['block'], 'roof': item['roof'], 'lean': item['lean'], 'floors': item['floors']} for key, item in modules.items()],
        'site': {'center': yard.center, 'reach': reach}, 'trees': yard.trees,
    }, open(os.path.join(folder, 'model.json'), 'w'))
