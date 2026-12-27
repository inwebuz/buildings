"""Blender entry: photos of the rooms and the model of the whole apartment.

blender -b --python apartment.py -- scene.json output-folder photos|top|model [quality]
"""
import json
import math
import os
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import bmesh
import bpy
import numpy as np
from mathutils import Vector

import kit
from interior import HEIGHT, Interior, inside

source, folder, mode, *rest = sys.argv[sys.argv.index('--') + 1:]
quality = float(rest[0]) if rest else 1.0
plan = json.load(open(source, encoding='utf-8'))
os.makedirs(folder, exist_ok=True)


def camera(position, target, hfov, near=0.05):
    data = bpy.data.cameras.new('camera')
    data.sensor_fit, data.angle, data.clip_start = 'HORIZONTAL', math.radians(hfov), near
    item = bpy.data.objects.new('camera', data)
    item.location = position
    item.rotation_euler = (Vector(target) - Vector(position)).to_track_quat('-Z', 'Y').to_euler()
    bpy.context.scene.collection.objects.link(item)
    bpy.context.scene.camera = item
    return item


def shoot(name, aim=0.68):
    """Measures the light on a tiny picture first, as a photographer does, and then takes the real one."""
    started = time.time()
    scene = bpy.context.scene
    size, samples = scene.render.resolution_percentage, scene.cycles.samples
    probe = os.path.join(folder, 'probe.exr')
    scene.render.resolution_percentage, scene.cycles.samples = 10, 48
    scene.render.image_settings.file_format, scene.render.filepath = 'OPEN_EXR', probe
    scene.view_settings.exposure = 0
    bpy.ops.render.render(write_still=True)
    image = bpy.data.images.load(probe)
    pixels = np.array(image.pixels[:]).reshape(-1, 4)[:, :3] @ np.array([0.2126, 0.7152, 0.0722])
    bpy.data.images.remove(image)
    os.remove(probe)
    middle = float(np.exp(np.log(np.clip(pixels, 0.001, None)).mean()))
    scene.view_settings.exposure = math.log2((aim * 0.72 if name.startswith('bath') else aim) / middle)
    scene.render.resolution_percentage, scene.cycles.samples = size, samples
    scene.render.image_settings.file_format, scene.render.filepath = 'PNG', os.path.join(folder, name + '.png')
    bpy.ops.render.render(write_still=True)
    kit.save_web(scene.render.filepath, os.path.join(folder, name), 1600)
    os.remove(scene.render.filepath)
    print('SHOT', name, round(time.time() - started), 's', 'exposure', round(scene.view_settings.exposure, 2), flush=True)


def window_light(openings, power=34):
    """Large soft lights outside the windows. The sky alone gives the same picture, only with a lot more noise."""
    for opening in openings:
        if opening['type'] not in ('window', 'balcony'):
            continue
        data = bpy.data.lights.new('daylight', 'AREA')
        height = 1.5 if opening['type'] == 'window' else 2.3
        data.shape, data.size, data.size_y = 'RECTANGLE', opening['length'], height
        data.energy, data.color = power * opening['length'] * height, kit.rgb('#e9f1ff')
        item = bpy.data.objects.new('daylight', data)
        ox, oy = opening['outward']
        item.location = (opening['center'][0] + ox * 0.3, -opening['center'][1] - oy * 0.3, 1.62 if opening['type'] == 'window' else 1.2)
        item.rotation_euler = Vector((ox, -oy, 0)).to_track_quat('Z', 'Y').to_euler()
        item.visible_camera = item.visible_glossy = False
        bpy.context.scene.collection.objects.link(item)


def viewpoint(room):
    """A corner from which the longest part of the room is seen, with a window in the picture when possible."""
    best = None
    polygon = room['polygon']
    for (x, y) in polygon:
        for sx in (-1, 1):
            for sy in (-1, 1):
                point = x + sx * 0.34, y + sy * 0.34
                if not inside(polygon, *point) or not inside(polygon, x + sx * 0.02, y + sy * 0.02):
                    continue
                target = room['label']
                blocked = 0
                for piece in room['furniture']:
                    cx, cy = point[0] - piece['center'][0], point[1] - piece['center'][1]
                    a = abs(cx * piece['direction'][0] + cy * piece['direction'][1]) - piece['along'] / 2
                    b = abs(cx * piece['normal'][0] + cy * piece['normal'][1]) - piece['deep'] / 2
                    gap = max(a, b)
                    tall = piece['name'] in ('shelf', 'wardrobe', 'counter')
                    blocked += (6 if gap < 0.05 else 5 if gap < 0.6 else 1 if gap < 1 else 0) if tall else (1.5 if gap < 0.05 and piece['name'] != 'dining' else 0)
                view = Vector((target[0] - point[0], target[1] - point[1]))
                score = view.length - blocked
                for opening in plan['openings']:
                    if opening['type'] in ('window', 'balcony') and any(math.dist(opening['center'], [s['origin'][i] + s['direction'][i] * sum(g['span']) / 2 for i in (0, 1)]) < 0.4 for s in room['surfaces'] for g in s['gaps']):
                        look = Vector((opening['center'][0] - point[0], opening['center'][1] - point[1]))
                        score += 1.6 * max(0, look.normalized().dot(view.normalized()) - 0.5) * 2
                if best is None or score > best[0]:
                    best = score, point, target
    return best[1], best[2]


if mode == 'photos':
    scene = kit.setup(int(160 * quality), 1920, 1280)
    scene.render.resolution_percentage = int(100 * min(1, quality ** 0.5))
    started = time.time()
    home = Interior(plan)
    print('BUILT', round(time.time() - started), 's', flush=True)
    scene.view_settings.look = 'AgX - Medium High Contrast'
    kit.sky('quadrangle_sunny', 4, turn=1.1, seen=22)
    window_light(plan['openings'])
    side = next((o['outward'] for o in plan['openings'] if o['type'] in ('window', 'balcony')), (0, 1))
    kit.sun((side[0] * 1.0 - side[1] * 0.75, -side[1] * 1.0 - side[0] * 0.75, 0.95), 9)
    for position, power in home.lights:
        data = bpy.data.lights.new('lamp', 'POINT')
        data.energy, data.shadow_soft_size, data.color = power, 0.06, kit.rgb('#ffcf96')
        item = bpy.data.objects.new('lamp', data)
        item.location = position
        scene.collection.objects.link(item)
    wanted = [r for r in plan['rooms'] if r['kind'] in ('living', 'kitchen_living', 'bedroom', 'kitchen', 'kids', 'bath')]
    only = rest[1] if len(rest) > 1 else None
    seen = {}
    for room in wanted:
        kind = room['kind']
        seen[kind] = seen.get(kind, 0) + 1
        name = kind if seen[kind] == 1 else f'{kind}{seen[kind]}'
        if only and only != name:
            continue
        point, target = viewpoint(room)
        view = camera((point[0], -point[1], 1.35), (target[0], -target[1], 1.05), 78)
        lift = None
        if kind == 'bath':
            # A room without windows is lit by its ceiling.
            data = bpy.data.lights.new('ceiling', 'AREA')
            data.energy, data.size, data.color = 45, 0.9, kit.rgb('#fff0dc')
            lift = bpy.data.objects.new('ceiling', data)
            lift.location = (room['label'][0], -room['label'][1], HEIGHT - 0.03)
            scene.collection.objects.link(lift)
        shoot(name)
        bpy.data.objects.remove(view)
        if lift:
            bpy.data.objects.remove(lift)


CUT = 1.5


def cut(top):
    """Removes everything above the cut and closes the sections."""
    cap = kit.material('cap', '#1d2b2d', 0.9)
    for item in [o for o in bpy.context.scene.objects if o.type == 'MESH']:
        mesh = item.data
        heights = [(item.matrix_world @ v.co).z for v in mesh.vertices]
        if not heights or min(heights) >= top - 0.002:
            bpy.data.objects.remove(item)
            continue
        if max(heights) <= top:
            continue
        bm = bmesh.new()
        bm.from_mesh(mesh)
        bm.transform(item.matrix_world)
        result = bmesh.ops.bisect_plane(bm, geom=bm.verts[:] + bm.edges[:] + bm.faces[:], plane_co=(0, 0, top), plane_no=(0, 0, 1), clear_outer=True)
        rims = [e for e in result['geom_cut'] if isinstance(e, bmesh.types.BMEdge)]
        if item.get('solid') and rims:
            faces = bmesh.ops.holes_fill(bm, edges=rims, sides=0)['faces']
            if item['group'] == 'shell':
                mesh.materials.append(cap)
                for face in faces:
                    face.material_index = len(mesh.materials) - 1
        bm.transform(item.matrix_world.inverted())
        bm.to_mesh(mesh)
        bm.free()


def trim_leaves():
    """A baked picture has no holes, so the transparent parts of leaf cards are removed as geometry."""
    masks = {}
    for look in bpy.data.materials:
        shader = look.node_tree and look.node_tree.nodes.get('Principled BSDF')
        links = shader.inputs['Alpha'].links if shader else ()
        node = links[0].from_node if links else None
        while node and node.type != 'TEX_IMAGE':
            node = next((i.links[0].from_node for i in node.inputs if i.links), None)
        if node:
            image = node.image
            masks[look.name] = np.array(image.pixels[:]).reshape(image.size[1], image.size[0], 4)[:, :, 3]
            look.node_tree.links.remove(links[0])
            shader.inputs['Alpha'].default_value = 1
    for item in [o for o in bpy.context.scene.objects if o.type == 'MESH' and any(s.material and s.material.name in masks for s in o.material_slots)]:
        bm = bmesh.new()
        bm.from_mesh(item.data)
        uv, holes = bm.loops.layers.uv.active, []
        for face in bm.faces:
            mask = masks.get(item.material_slots[face.material_index].material.name)
            if mask is None:
                continue
            u, v = (sum(loop[uv].uv[i] for loop in face.loops) / len(face.loops) % 1 for i in (0, 1))
            if mask[int(v * (mask.shape[0] - 1)), int(u * (mask.shape[1] - 1))] < 0.5:
                holes.append(face)
        bmesh.ops.delete(bm, geom=holes, context='FACES')
        bm.to_mesh(item.data)
        bm.free()


def join(group):
    items = [o for o in bpy.context.scene.objects if o.type == 'MESH' and o.get('group') == group]
    bpy.ops.object.select_all(action='DESELECT')
    for item in items:
        item.select_set(True)
    bpy.context.view_layer.objects.active = items[0]
    bpy.ops.object.join()
    whole = bpy.context.view_layer.objects.active
    whole.name = whole.data.name = group
    bpy.ops.object.transform_apply(location=True, rotation=True, scale=True)
    return whole


def drop_hidden(item):
    """Undersides nobody can see would only take space on the picture."""
    bm = bmesh.new()
    bm.from_mesh(item.data)
    bm.normal_update()
    hidden = [f for f in bm.faces if (f.normal.z < -0.9 and f.calc_center_median().z < 0.05) or (f.normal.z > 0.9 and -0.1 < f.calc_center_median().z < -0.021)]
    bmesh.ops.delete(bm, geom=hidden, context='FACES')
    bm.to_mesh(item.data)
    bm.free()


def unwrap(item, margin):
    layer = item.data.uv_layers.new(name='atlas')
    item.data.uv_layers.active = layer
    bpy.ops.object.select_all(action='DESELECT')
    item.select_set(True)
    bpy.context.view_layer.objects.active = item
    bpy.ops.object.mode_set(mode='EDIT')
    bpy.ops.mesh.select_all(action='SELECT')
    bpy.ops.uv.smart_project(angle_limit=math.radians(60), island_margin=margin, scale_to_bounds=False, correct_aspect=False)
    bpy.ops.object.mode_set(mode='OBJECT')


if mode in ('model', 'top'):
    scene = kit.setup(96, 1600, 1100)
    home = Interior(plan, ceiling=False, doors=1.2)
    cut(CUT)
    kit.sky('kloofendal_48d_partly_cloudy_puresky', 1.15, turn=2.2)
    kit.sun((-7, -6, 13), 2.6, angle=4)
    scene.view_settings.exposure = 0.15
    scene.render.film_transparent = True
    # Metal has no colour of its own, and a baked picture has no reflections: paint it instead.
    for look in bpy.data.materials:
        shader = look.node_tree and look.node_tree.nodes.get('Principled BSDF')
        if shader and shader.inputs['Metallic'].default_value > 0 and mode == 'model':
            shader.inputs['Metallic'].default_value = 0
    x, y = (plan['box']['minX'] + plan['box']['maxX']) / 2, -(plan['box']['minY'] + plan['box']['maxY']) / 2
    span = max(plan['box']['maxX'] - plan['box']['minX'], plan['box']['maxY'] - plan['box']['minY'])

if mode == 'top':
    bpy.ops.mesh.primitive_plane_add(size=60, location=(x, y, -0.285))
    bpy.context.object.is_shadow_catcher = True
    scene.render.resolution_percentage = int(100 * min(1, quality))
    camera((x + span * 0.9, y - span * 2.1, span * 2.35), (x, y - 0.2, 0), 32)
    scene.render.filepath = os.path.join(folder, 'model.png')
    scene.render.image_settings.color_mode = 'RGBA'
    bpy.ops.render.render(write_still=True)

if mode == 'model':
    size, samples = int(4096 * quality), int(rest[1]) if len(rest) > 1 else 32
    trim_leaves()
    parts = [join(group) for group in ('shell', 'furniture')]
    window, plants = join('glass'), join('plants')
    for part in parts:
        drop_hidden(part)
    kit.bake_corners(plants, folder, samples)
    for part in parts:
        unwrap(part, 0.0015)
        image = kit.bake(part, size, samples)
        scene.render.image_settings.file_format = 'WEBP'
        scene.render.image_settings.color_mode = 'RGB'
        scene.render.image_settings.quality = 86
        image.save_render(os.path.join(folder, part.name + '.webp'), scene=scene)

    bpy.ops.mesh.primitive_plane_add(size=span + 8, location=(x, y, -0.29))
    ground = bpy.context.object
    ground.name = 'ground'
    ground.data.materials.append(kit.material('ground', '#ffffff', 1))
    image = kit.bake(ground, 512, samples * 2)
    light = np.array(image.pixels[:]).reshape(-1, 4)
    level = light[:, :3].mean(axis=1)
    # Open ground is transparent, and the shadow fades out before the picture ends.
    rows, columns = np.mgrid[-1:1:512j, -1:1:512j]
    edge = np.clip((1 - np.maximum(abs(rows), abs(columns))) / 0.35, 0, 1).ravel()
    shade = np.clip(1.04 - level / np.median(level[edge < 0.2]) - 0.08, 0, 1) * 0.62 * edge * edge * (3 - 2 * edge)
    light[:, :3], light[:, 3] = 0, shade
    shadow = bpy.data.images.new('shadow', 512, 512, alpha=True)
    shadow.alpha_mode = 'STRAIGHT'
    shadow.pixels = light.ravel()
    shadow.filepath_raw, shadow.file_format = os.path.join(folder, 'shadow.png'), 'PNG'
    shadow.save()

    for part in [*parts, window, plants, ground]:
        part.data.materials.clear()
        for layer in [layer for layer in part.data.uv_layers if layer.name == 'UVMap' and len(part.data.uv_layers) > 1]:
            part.data.uv_layers.remove(layer)
    bpy.ops.object.select_all(action='DESELECT')
    for part in [*parts, window, plants]:
        part.select_set(True)
    bpy.ops.export_scene.gltf(filepath=os.path.join(folder, 'model.glb'), use_selection=True, export_materials='NONE', export_normals=False, export_vertex_color='ACTIVE', export_active_vertex_color_when_no_material=True,
                              export_draco_mesh_compression_enable=True, export_draco_mesh_compression_level=7, export_draco_position_quantization=14, export_draco_texcoord_quantization=13)
    json.dump({'ground': span + 8}, open(os.path.join(folder, 'model.json'), 'w'))
