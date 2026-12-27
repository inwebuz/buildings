import gsap from 'gsap';
import {
    BoxGeometry, CanvasTexture, CircleGeometry, Color, DirectionalLight, DoubleSide, Fog, Group, HemisphereLight, IcosahedronGeometry, InstancedMesh,
    Matrix4, Mesh, MeshBasicMaterial, MeshStandardMaterial, PlaneGeometry, Quaternion, Raycaster, Vector2, Vector3,
} from 'three';
import { bounds, edges, exteriorWalls, facadeWindows, labelPoint } from './geometry.js';
import { extrude, paint, Stage, UP } from './stage.js';

const SLAB = 0.32;
const LIFT = 70;

/** A copy of a room block whose outer walls lean inwards towards the top. */
const lean = (geometry, outline, distance, height) => {
    const copy = geometry.clone();
    const points = copy.getAttribute('position');
    const walls = exteriorWalls(outline, outline);
    for (let i = 0; i < points.count; i++) {
        const [x, y, z] = [points.getX(i), points.getY(i), points.getZ(i)];
        const near = walls.filter(({ start, direction, normal, length }) => {
            const [along, away] = [(x - start[0]) * direction[0] + (z - start[1]) * direction[1], (x - start[0]) * normal[0] + (z - start[1]) * normal[1]];

            return Math.abs(away) < 0.02 && along > -0.02 && along < length + 0.02;
        });
        const move = (distance * (y + SLAB)) / (height + SLAB);
        points.setXYZ(i, near.reduce((sum, { normal }) => sum - normal[0] * move, x), y, near.reduce((sum, { normal }) => sum - normal[1] * move, z));
    }

    return copy;
};

export class BuildingScene extends Stage {
    constructor(container, data, { statusColors, onHover, onPick, lit = null }) {
        super(container);
        this.data = data;
        this.lit = lit;
        this.onHover = onHover;
        this.onPick = onPick;
        this.blocks = new Map();
        this.pickables = [];
        this.geometryCache = new Map();
        this.leaning = new Map();
        this.selection = {};
        this.unitBox = new BoxGeometry(1, 1, 1);

        this.scene.background = new Color('#dfe6e6');
        this.scene.fog = lit ? new Fog('#dfe6e6', 170, 430) : new Fog('#dfe6e6', 220, 560);

        this.materials = {
            wall: paint('#ebe6dc'), base: paint('#7c7a74', 0.7), slab: paint('#f7f5f0'), panel: paint('#b27a56', 0.8),
            glass: paint('#3d5058', 0.12, { metalness: 0.55 }), frame: paint('#33393a', 0.5),
            rail: paint('#a9c0c4', 0.1, { transparent: true, opacity: 0.42 }), roof: paint('#8d918d', 0.95),
            common: paint('#c9cbc6', 0.95), hover: paint('#f0c869', 0.7), match: paint('#57a883', 0.75), dim: paint('#dcdcd7', 0.95),
            status: Object.fromEntries(Object.entries(statusColors).map(([status, color]) => [status, paint(color, 0.75)])),
            muted: Object.fromEntries(Object.entries(statusColors).map(([status, color]) => [status, paint(new Color(color).lerp(new Color('#e6e6e2'), 0.82), 0.9)])),
            selected: paint('#f0c869', 0.6),
        };
        if (lit) this.prepareLit();

        this.build();
        this.bindPointer();
        this.watchSize();
    }

    /** Materials of the model with ready light. `baked` are the ones that evening darkens. */
    prepareLit() {
        this.baked = [];
        this.litLooks = new Map([...this.lit.maps].map(([key, map]) => [key, this.bakedLook({ map })]));
        this.glass = new MeshStandardMaterial({
            color: '#a9bfc2', metalness: 0.9, roughness: 0.04, envMap: this.lit.reflection, transparent: true, opacity: 0.38, depthWrite: false,
        });
        const veil = (color, opacity) => new MeshBasicMaterial({
            color, opacity, transparent: true, depthWrite: false, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2,
        });
        // The rooms are solid shapes behind the facade: unseen, but they catch the pointer and carry the highlight.
        this.veils = { rest: new MeshBasicMaterial({ visible: false }), hover: veil('#ffc24d', 0.5), match: veil('#22a06b', 0.55), dim: veil('#e8ebe8', 0.62) };
    }

    bakedLook(options) {
        const look = new MeshBasicMaterial({ toneMapped: false, ...options });
        this.baked.push(look);

        return look;
    }

    /** The look of a closed floor, or its highlight: rest, hover, match or dim. */
    closedLook(item, state) {
        if (item.isLit) return this.veils[state];

        return state === 'rest' ? this.materials[item.number === 1 ? 'base' : 'wall'] : this.materials[state];
    }

    moduleOf(block, floor) {
        return this.lit?.modules.find((part) => part.block === block && part.floors.includes(floor));
    }

    litParts(key, parent) {
        const add = (name, look) => {
            const shape = this.lit.shapes.get(`${key}-${name}`);
            if (shape) parent.add(new Mesh(shape, look));
        };
        add('shell', this.litLooks.get(key));
        add('glass', this.glass);
    }

    build() {
        for (const block of this.data.blocks) this.buildBlock(block);

        this.world = { center: new Vector3(), radius: 30, height: 30 };
        const tops = [...this.blocks.values()];
        if (tops.length) {
            const center = tops.reduce((sum, block) => sum.add(block.group.position), new Vector3()).divideScalar(tops.length);
            const radius = Math.max(...tops.map((block) => block.group.position.distanceTo(center) + block.radius));
            this.world = { center, radius, height: Math.max(...tops.map((block) => block.top)) };
        }

        this.buildSurroundings();
        this.applyMaterials();
    }

    buildBlock(block) {
        if (!block.floors.length) return;
        const firstPlan = this.data.plans[block.floors[0].plan];
        const box = bounds(firstPlan.outline);
        const offset = [-(box.minX + box.maxX) / 2, -(box.minY + box.maxY) / 2];
        const group = new Group();
        group.position.set(block.position[0], 0, block.position[1]);
        group.rotation.y = (-block.rotation * Math.PI) / 180;

        const aboveGround = block.floors.filter(({ number }) => number > 0);
        const entry = {
            id: block.id, group, floors: new Map(), top: aboveGround.length * block.floorHeight,
            radius: Math.hypot(box.maxX - box.minX, box.maxY - box.minY) / 2, height: block.floorHeight,
        };

        for (const floor of block.floors) {
            const plan = this.data.plans[floor.plan];
            // Floor 1 stands on the ground, floor -1 is right below it.
            const level = (floor.number > 0 ? floor.number - 1 : floor.number) * block.floorHeight;
            const floorGroup = new Group();
            floorGroup.position.set(offset[0], level, offset[1]);
            floorGroup.visible = floor.number > 0;
            const item = { number: floor.number, level, plan, group: floorGroup, units: new Map(), common: [], windows: new Map(), facade: new Group() };

            const ref = { block: block.id, floor: floor.number };
            const wallHeight = block.floorHeight - SLAB;
            const add = (shape, key) => {
                const mesh = new Mesh(this.cached(`${floor.plan}:${wallHeight}:${key}`, () => extrude(shape.polygon, wallHeight)), this.materials.wall);
                mesh.position.y = SLAB;
                mesh.castShadow = mesh.receiveShadow = true;
                floorGroup.add(mesh);
                this.pickables.push(mesh);
                const module = this.moduleOf(block.id, floor.number);
                if (module?.lean) {
                    // The attic: its highlight leans together with the wall, the opened plan stays as it is.
                    const open = mesh.geometry;
                    mesh.geometry = this.cached(`${floor.plan}:${wallHeight}:${key}:lean`, () => lean(open, plan.outline, module.lean, wallHeight));
                    this.leaning.set(mesh, { open, closed: mesh.geometry });
                }

                return mesh;
            };
            plan.units.forEach((unit) => {
                const mesh = add(unit, unit.code);
                mesh.userData = { ...ref, code: unit.code };
                item.units.set(unit.code, { mesh, label: labelPoint(unit.polygon) });
            });
            plan.common.forEach((shape, index) => {
                const mesh = add(shape, `common${index}`);
                mesh.userData = ref;
                item.common.push(mesh);
            });

            const slab = new Mesh(this.cached(`${floor.plan}:slab`, () => extrude(plan.outline, SLAB)), this.materials.slab);
            slab.castShadow = slab.receiveShadow = true;
            floorGroup.add(slab);
            item.slab = slab;
            const module = this.moduleOf(block.id, floor.number);
            if (module) {
                item.isLit = true;
                slab.visible = false;
                this.litParts(module.key, item.facade);
                this.markWindows(item);
            } else this.buildFacade(item, wallHeight, floor.number === 1);
            floorGroup.add(item.facade);
            group.add(floorGroup);
            entry.floors.set(floor.number, item);
        }

        this.buildRoof(entry, offset, aboveGround);
        this.scene.add(group);
        this.blocks.set(block.id, entry);
    }

    /** Where the windows of every unit are in the lit model: evening light stands right behind the glass. */
    markWindows(item) {
        item.plan.units.filter((unit) => unit.windows).forEach((unit) => facadeWindows(unit, item.plan.outline).forEach(({ wall, along, width, balcony }) => {
            const [low, top] = [SLAB + (balcony ? 0.02 : 0.86), SLAB + 2.42];
            const position = new Vector3(wall.start[0] + wall.direction[0] * along - wall.normal[0] * 0.27, (low + top) / 2, wall.start[1] + wall.direction[1] * along - wall.normal[1] * 0.27);
            const turn = new Quaternion().setFromAxisAngle(UP, Math.atan2(wall.normal[0], wall.normal[1]));
            item.windows.set(unit.code, [...(item.windows.get(unit.code) ?? []), new Matrix4().compose(position, turn, new Vector3(width, top - low, 1))]);
        }));
    }

    /** Windows, brick panels and balconies placed along the outer walls of every unit. */
    buildFacade(item, wallHeight, isBase) {
        const parts = { glass: [], frame: [], panel: [], slab: [], rail: [] };
        const place = (type, wall, along, out, y, size, code = null) => {
            const position = new Vector3(
                wall.start[0] + wall.direction[0] * along + wall.normal[0] * out, y,
                wall.start[1] + wall.direction[1] * along + wall.normal[1] * out,
            );
            const turn = new Quaternion().setFromAxisAngle(UP, Math.atan2(wall.normal[0], wall.normal[1]));
            const matrix = new Matrix4().compose(position, turn, new Vector3(...size));
            parts[type].push(matrix);
            if (code) item.windows.set(code, [...(item.windows.get(code) ?? []), matrix]);
        };

        const middle = SLAB + wallHeight / 2;
        item.plan.units.forEach((unit) => {
            // The ground floor is glazed all over, unless its rooms are marked.
            const shopfront = isBase && !unit.windows;
            facadeWindows(unit, item.plan.outline, shopfront ? 3.6 : 3.1).forEach(({ wall, along, bay, width, balcony }) => {
                if (shopfront) {
                    place('frame', wall, along, 0.01, middle, [bay - 0.5, wallHeight - 0.3, 0.1]);
                    place('glass', wall, along, 0.04, middle, [bay - 0.66, wallHeight - 0.46, 0.1], unit.code);

                    return;
                }
                const height = balcony ? wallHeight - 0.3 : 1.75;
                const y = balcony ? SLAB + height / 2 : middle + 0.12;
                place('frame', wall, along, 0.02, y, [width + 0.14, height + 0.14, 0.12]);
                place('glass', wall, along, 0.05, y, [width, height, 0.12], unit.code);
                const side = along + width / 2 + 0.6 < wall.length ? 1 : -1;
                place('panel', wall, along + side * (width / 2 + 0.36), 0.01, middle, [0.42, wallHeight, 0.08]);
                if (balcony) {
                    const span = Math.min(3, bay - 0.1);
                    place('slab', wall, along, 0.65, SLAB / 2, [span, 0.18, 1.3]);
                    place('rail', wall, along, 1.27, 0.8, [span, 1, 0.05]);
                }
            });
        });
        item.plan.common.forEach((shape) => {
            exteriorWalls(shape.polygon, item.plan.outline).filter((wall) => wall.length > 1.8).forEach((wall) => {
                place('glass', wall, wall.length / 2, 0.03, middle, [Math.min(1.8, wall.length - 0.8), wallHeight, 0.1]);
            });
        });

        Object.entries(parts).forEach(([type, matrices]) => {
            if (!matrices.length) return;
            const mesh = new InstancedMesh(this.unitBox, this.materials[type], matrices.length);
            matrices.forEach((matrix, index) => mesh.setMatrixAt(index, matrix));
            mesh.castShadow = type === 'slab';
            mesh.receiveShadow = true;
            item.facade.add(mesh);
        });
    }

    buildRoof(entry, offset, floors) {
        const roof = new Group();
        roof.position.set(offset[0], entry.top, offset[1]);
        entry.roof = roof;
        entry.group.add(roof);
        const module = this.lit?.modules.find((part) => part.block === entry.id && part.roof);
        if (module) {
            this.litParts(module.key, roof);

            return;
        }
        const plan = this.data.plans[floors.at(-1)?.plan ?? Object.keys(this.data.plans)[0]];
        const deck = new Mesh(extrude(plan.outline, 0.35), this.materials.slab);
        const cover = new Mesh(extrude(plan.outline, 0.02), this.materials.roof);
        cover.position.y = 0.35;
        roof.add(deck, cover);
        plan.common.forEach((shape) => {
            const box = new Mesh(extrude(shape.polygon, 2.2), this.materials.wall);
            box.position.y = 0.35;
            box.castShadow = true;
            roof.add(box);
        });
        deck.castShadow = true;
    }

    buildSurroundings() {
        if (this.lit) this.buildLitYard();
        else this.buildYard();
        this.buildSun();
    }

    /** The ground is one picture with the shadows of the houses and trees on it. */
    buildLitYard() {
        const { site, center: [x, z], reach, shapes } = this.lit;
        const { center } = this.world;
        const trees = this.lit.trees.filter(([left, top]) => this.keepsTree(Math.atan2(top - center.z, left - center.x), Math.hypot(left - center.x, top - center.z)));
        this.yard = new Group();
        this.ground = new Mesh(new CircleGeometry(900, 64), this.bakedLook({ color: '#8d9a62' }));
        this.ground.rotation.x = -Math.PI / 2;
        this.ground.position.set(x, -0.6, z);

        const canvas = Object.assign(document.createElement('canvas'), { width: 256, height: 256 });
        const context = canvas.getContext('2d');
        const fade = context.createRadialGradient(128, 128, 92, 128, 128, 127);
        fade.addColorStop(0, '#fff');
        fade.addColorStop(1, '#000');
        context.fillStyle = fade;
        context.fillRect(0, 0, 256, 256);
        const lawn = new Mesh(new PlaneGeometry(reach * 2, reach * 2), this.bakedLook({ map: site, alphaMap: new CanvasTexture(canvas), transparent: true }));
        lawn.rotation.x = -Math.PI / 2;
        lawn.position.set(x, -0.02, z);
        lawn.renderOrder = -0.5;

        const props = new Mesh(shapes.get('props'), this.bakedLook({ vertexColors: true, side: DoubleSide }));
        // Real leaves let the sun through, these few large ones do not.
        const leaves = this.bakedLook({ vertexColors: true, side: DoubleSide, color: new Color(1.7, 1.65, 1.5) });
        const crowns = new InstancedMesh(shapes.get('tree'), leaves, trees.length);
        trees.forEach(([left, top, size, turn], index) => crowns.setMatrixAt(index, new Matrix4().compose(
            new Vector3(left, -0.03, top), new Quaternion().setFromAxisAngle(UP, turn), new Vector3(size, size, size),
        )));
        this.yard.add(lawn, props, crowns);
        this.scene.add(this.ground, this.yard);
    }

    buildYard() {
        const { center, radius } = this.world;
        this.ground = new Mesh(new CircleGeometry(600, 64), paint('#cdd6cc', 1));
        this.ground.rotation.x = -Math.PI / 2;
        this.ground.position.y = -0.05;
        this.ground.receiveShadow = true;
        const plaza = new Mesh(new CircleGeometry(radius + 9, 80), paint('#e4e2da', 1));
        plaza.rotation.x = -Math.PI / 2;
        plaza.position.set(center.x, -0.02, center.z);
        plaza.receiveShadow = true;
        this.scene.add(this.ground, plaza);

        const count = 46;
        const crowns = new InstancedMesh(new IcosahedronGeometry(1.9, 2), paint('#7f9a76', 1), count);
        const trunks = new InstancedMesh(new BoxGeometry(0.22, 2.4, 0.22), paint('#7a6a5a', 1), count);
        for (let i = 0; i < count; i++) {
            const angle = i * 2.39996;
            const distance = radius + 12 + ((i * 37) % 34);
            const size = this.keepsTree(angle, distance) ? 0.8 + ((i * 13) % 10) / 14 : 0;
            const x = center.x + Math.cos(angle) * distance;
            const z = center.z + Math.sin(angle) * distance;
            const scale = new Vector3(size, size, size);
            trunks.setMatrixAt(i, new Matrix4().compose(new Vector3(x, 1.2 * size, z), new Quaternion(), scale));
            crowns.setMatrixAt(i, new Matrix4().compose(new Vector3(x, 3.9 * size, z), new Quaternion(), new Vector3(size, size * 1.2, size)));
        }
        crowns.castShadow = true;
        this.scene.add(crowns, trunks);
    }

    buildSun() {
        const { center, radius } = this.world;
        const sun = new DirectionalLight('#fff1dc', 3);
        sun.position.set(center.x - 40, 75, center.z + 70);
        sun.target.position.copy(center);
        sun.castShadow = true;
        sun.shadow.mapSize.set(2048, 2048);
        const reach = radius + 24;
        Object.assign(sun.shadow.camera, { left: -reach, right: reach, top: reach, bottom: -reach, near: 1, far: 260 });
        sun.shadow.bias = -0.0004;
        sun.shadow.normalBias = 0.05;
        this.sun = sun;
        this.hemisphere = new HemisphereLight('#eef6f8', '#b9b3a4', 0.55);
        this.scene.add(this.hemisphere, sun, sun.target);
    }

    keepsTree() {
        return true;
    }

    cached(key, create) {
        if (!this.geometryCache.has(key)) this.geometryCache.set(key, create());

        return this.geometryCache.get(key);
    }

    /** units: "block:floor:code" -> { status, matches }; filtering: whether any filter is on. */
    setUnits(units, filtering) {
        this.units = units;
        this.filtering = filtering;
        this.applyMaterials();
    }

    select({ block, floor, unit }, instant = false) {
        this.selection = { block, floor, unit };
        const duration = instant ? 0 : this.duration;
        this.walls?.removeFromParent();
        const underground = floor < 0;
        this.ground.visible = !underground;
        if (this.yard) this.yard.visible = !underground;

        for (const entry of this.blocks.values()) {
            const cut = entry.id === block && floor != null;
            for (const item of entry.floors.values()) {
                const lifted = cut && item.number > floor;
                const visible = item.number > 0 || (cut && item.number <= floor);
                this.move(item.group, item.level + (lifted ? LIFT : 0), visible && !lifted, duration);
                const open = cut && item.number === floor;
                item.facade.visible = !open;
                item.slab.visible = open || !item.isLit;
                // An open floor turns into a flat coloured plan with low walls around every unit.
                [...item.units.values()].map(({ mesh }) => mesh).concat(item.common).forEach((mesh) => {
                    mesh.scale.setY(open ? 0.05 : 1);
                    if (this.leaning.has(mesh)) mesh.geometry = this.leaning.get(mesh)[open ? 'open' : 'closed'];
                });
                if (open) this.showWalls(item);
            }
            this.move(entry.roof, entry.top + (cut ? LIFT : 0), !cut, duration);
        }

        this.applyMaterials();
        this.flyTo(block, floor, duration);
    }

    showWalls(item) {
        const seen = new Set();
        const matrices = [];
        [...item.plan.units, ...item.plan.common].flatMap(({ polygon }) => edges(polygon)).forEach(([a, b]) => {
            const key = [a.join(), b.join()].sort().join('|');
            if (seen.has(key)) return;
            seen.add(key);
            const length = Math.hypot(b[0] - a[0], b[1] - a[1]);
            const turn = new Quaternion().setFromAxisAngle(UP, -Math.atan2(b[1] - a[1], b[0] - a[0]));
            const position = new Vector3((a[0] + b[0]) / 2, SLAB + 0.6, (a[1] + b[1]) / 2);
            matrices.push(new Matrix4().compose(position, turn, new Vector3(length + 0.2, 1.2, 0.2)));
        });
        this.walls = new InstancedMesh(this.unitBox, this.materials.slab, matrices.length);
        matrices.forEach((matrix, index) => this.walls.setMatrixAt(index, matrix));
        this.walls.castShadow = this.walls.receiveShadow = true;
        item.group.add(this.walls);
    }

    move(object, y, visible, duration) {
        gsap.killTweensOf(object.position);
        if (visible) object.visible = true;
        gsap.to(object.position, {
            y, duration, ease: visible ? 'power3.out' : 'power2.in', onUpdate: () => this.refreshShadows(),
            onComplete: () => {
                object.visible = visible;
                this.refreshShadows();
            },
        });
    }

    flyTo(blockId, floor, duration) {
        const entry = this.blocks.get(blockId);
        const target = new Vector3();
        let radius;
        let direction;
        if (entry && floor != null) {
            target.copy(entry.group.position).setY(entry.floors.get(floor).level + 1);
            radius = entry.radius;
            direction = new Vector3(0.15, 1.25, 1).applyAxisAngle(UP, entry.group.rotation.y);
        } else {
            const scope = entry ? { center: entry.group.position, radius: entry.radius, height: entry.top } : this.world;
            target.copy(scope.center).setY(scope.height * 0.42);
            radius = Math.hypot(scope.radius, scope.height / 2);
            direction = new Vector3(0.75, 0.42, 1);
        }

        const { aspect } = this.camera;
        const distance = (radius / Math.sin(this.narrowAngle)) * (aspect < 1 ? 1.04 : floor != null && aspect > 1.4 ? 0.86 : 0.98);
        this.moveCamera(target, direction, distance, duration);
    }

    applyMaterials() {
        const { block, floor, unit } = this.selection;
        for (const entry of this.blocks.values()) {
            for (const item of entry.floors.values()) {
                const open = entry.id === block && item.number === floor;
                const hovered = !open && this.hovered?.block === entry.id && this.hovered.floor === item.number;
                item.units.forEach(({ mesh }, code) => {
                    const info = this.units?.get(`${entry.id}:${item.number}:${code}`);
                    if (open) {
                        const active = info && (info.id === unit || (this.hovered?.code === code && this.hovered.floor === floor && this.hovered.block === block));
                        mesh.material = active ? this.materials.selected
                            : info ? this.materials[info.matches ? 'status' : 'muted'][info.status] : this.materials.common;
                    } else mesh.material = this.closedLook(item, hovered ? 'hover' : this.filtering ? (info?.matches ? 'match' : 'dim') : 'rest');
                });
                item.common.forEach((mesh) => {
                    mesh.material = open ? this.materials.common : hovered ? this.closedLook(item, 'hover')
                        : item.isLit || !this.filtering ? this.closedLook(item, 'rest') : this.materials.wall;
                });
            }
        }
        this.invalidate();
    }

    bindPointer() {
        const canvas = this.renderer.domElement;
        const raycaster = new Raycaster();
        const pointer = new Vector2();
        const hit = (event) => {
            const box = canvas.getBoundingClientRect();
            pointer.set(((event.clientX - box.left) / box.width) * 2 - 1, -((event.clientY - box.top) / box.height) * 2 + 1);
            raycaster.setFromCamera(pointer, this.camera);
            const isShown = (object) => object.parent.visible;

            return raycaster.intersectObjects(this.pickables.filter(isShown), false)[0]?.object.userData ?? null;
        };
        let down = null;
        canvas.addEventListener('pointerdown', (event) => {
            down = [event.clientX, event.clientY];
        });
        canvas.addEventListener('pointerup', (event) => {
            const moved = !down || Math.hypot(event.clientX - down[0], event.clientY - down[1]) > 6;
            down = null;
            if (moved || event.button !== 0) return;
            const target = hit(event);
            if (target) this.onPick(target);
        });
        canvas.addEventListener('pointermove', (event) => {
            if (event.pointerType !== 'mouse' || event.buttons) return;
            const target = hit(event);
            canvas.style.cursor = target ? 'pointer' : 'grab';
            this.hover(target, [event.offsetX, event.offsetY]);
        });
        canvas.addEventListener('pointerleave', () => this.hover(null));
    }

    hover(target, position) {
        const changed = JSON.stringify(target) !== JSON.stringify(this.hovered ?? null);
        this.hovered = target;
        if (changed) this.applyMaterials();
        this.onHover(target, position);
    }

    /** Screen positions for the HTML labels of the open floor. */
    labels() {
        const { block, floor } = this.selection;
        const item = this.blocks.get(block)?.floors.get(floor);
        if (!item) return [];

        return [...item.units].map(([code, { label }]) => ({ code, ...this.toScreen(item.group.localToWorld(new Vector3(label[0], 0.5, label[1]))) }));
    }

    frameView() {
        const moving = gsap.isTweening(this.camera.position);
        this.flyTo(this.selection.block, this.selection.floor, moving ? this.duration : 0);
    }
}
