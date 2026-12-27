import {
    BoxGeometry, CanvasTexture, CylinderGeometry, DirectionalLight, DoubleSide, Group, HemisphereLight, Mesh, MeshBasicMaterial, MeshStandardMaterial, PlaneGeometry,
    RepeatWrapping, ShadowMaterial, SRGBColorSpace, TextureLoader, Vector3,
} from 'three';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { bounds, edges, labelPoint } from './geometry.js';
import { furnish } from './furniture.js';
import { extrude, paint, Stage } from './stage.js';
import { axis, solidParts, wallKind, wallPieces, wallThickness } from './walls.js';

/** Walls are cut at this height, as on a plan: every room is visible from above. */
const CUT = 1.5;
const SILL = 0.85;
const TILED = ['bath', 'toilet', 'kitchen', 'hall', 'loggia'];

const canvasTexture = (size, metres, draw) => {
    const canvas = Object.assign(document.createElement('canvas'), { width: size, height: size });
    draw(canvas.getContext('2d'), size);
    const texture = new CanvasTexture(canvas);
    texture.colorSpace = SRGBColorSpace;
    texture.wrapS = texture.wrapT = RepeatWrapping;
    // Floors are mapped in metres.
    texture.repeat.set(1 / metres, 1 / metres);
    texture.anisotropy = 8;

    return texture;
};

const planks = () => canvasTexture(512, 1.6, (context, size) => {
    const row = size / 8;
    const tones = ['#c39b70', '#bb9268', '#caa379', '#c0976c', '#b88f65'];
    for (let i = 0; i < 8; i++) {
        const shift = ((i * 5) % 8) * (size / 8);
        [0, 1].forEach((half) => {
            context.fillStyle = tones[(i * 3 + half * 2) % tones.length];
            const x = (shift + (half * size) / 2) % size;
            [x, x - size].forEach((left) => context.fillRect(left + 1, i * row + 1, size / 2 - 2, row - 2));
        });
    }
});

const tiles = () => canvasTexture(256, 1.2, (context, size) => {
    context.fillStyle = '#9fa8a4';
    context.fillRect(0, 0, size, size);
    const side = size / 2;
    ['#bcc5c1', '#b5bfbb', '#b8c1bd', '#bfc8c4'].forEach((color, i) => {
        context.fillStyle = color;
        context.fillRect((i % 2) * side + 1, Math.floor(i / 2) * side + 1, side - 2, side - 2);
    });
});

/** One apartment as an architectural model: rooms, cut walls, windows and simple furniture. */
export class ApartmentScene extends Stage {
    /** shape: { polygon, rooms, openings }; outline: the floor outline in the same coordinates. */
    constructor(container, shape, { onHover, onPick, lit = null } = {}) {
        super(container, { alpha: true });
        this.shape = shape;
        this.onHover = onHover;
        this.onPick = onPick;
        this.view = 'side';
        this.floors = [];
        this.box = bounds(shape.polygon);
        this.camera.far = 200;
        this.controls.maxPolarAngle = Math.PI * 0.42;
        this.unitCube = new BoxGeometry(1, 1, 1);
        this.materials = {
            wall: paint('#f4f2ec', 0.95), cap: paint('#17292b', 0.9), base: paint('#d9d7cf', 0.95),
            wood: paint('#ffffff', 0.7, { map: planks() }), tile: paint('#ffffff', 0.5, { map: tiles() }), active: paint('#ffc46b', 0.8),
            glass: paint('#a9c8d0', 0.08, { transparent: true, opacity: 0.45 }), frame: paint('#33393a', 0.5), door: paint('#a9764f', 0.7), entrance: paint('#4c3a30', 0.6),
            oak: paint('#b98a5e', 0.7), white: paint('#fbfaf7', 0.4), textile: paint('#7d9488', 1), linen: paint('#e9e4d9', 1), dark: paint('#39444a', 0.5), rug: paint('#d8cdbb', 1),
        };

        this.model = new Group();
        this.model.position.set(-(this.box.minX + this.box.maxX) / 2, 0, -(this.box.minY + this.box.maxY) / 2);
        this.scene.add(this.model);
        if (lit) this.buildLit(lit);
        else this.buildSimple();
        this.bindPointer();
        this.watchSize();
    }

    /** Everything the lit model needs from the server. The light is already in its pictures. */
    static async load({ model, shell, furniture, shadow }) {
        const draco = new DRACOLoader();
        const textures = new TextureLoader();
        const [file, ...maps] = await Promise.all([
            new GLTFLoader().setDRACOLoader(draco).loadAsync(model), ...[shell, furniture, shadow].map((url) => textures.loadAsync(url)),
        ]);
        draco.dispose();
        maps.forEach((map, index) => {
            map.colorSpace = SRGBColorSpace;
            map.flipY = index === 2;
            map.anisotropy = 8;
        });

        return { scene: file.scene, shell: maps[0], furniture: maps[1], shadow: maps[2] };
    }

    buildSimple() {
        const { shape } = this;
        this.buildFloors();
        this.buildWalls();
        shape.openings.forEach((opening) => this.buildOpening(opening));
        shape.rooms.forEach((room) => furnish(room, shape.openings, shape.polygon, shape.outline).forEach((piece) => this.buildPiece(piece)));
        this.buildLight();
    }

    /** A model whose light was computed in Blender: nothing is lit here, so it is quick even on a phone. */
    buildLit({ scene, shell, furniture, shadow, ground }) {
        const plain = (options) => new MeshBasicMaterial({ toneMapped: false, ...options });
        const looks = {
            shell: plain({ map: shell }), furniture: plain({ map: furniture, side: DoubleSide }), plants: plain({ vertexColors: true, side: DoubleSide }),
            glass: new MeshStandardMaterial({ color: '#dfeceb', roughness: 0.04, metalness: 0.1, transparent: true, opacity: 0.22, depthWrite: false }),
        };
        scene.traverse((object) => {
            if (object.isMesh) object.material = looks[object.name] ?? looks.shell;
        });
        this.scene.environmentIntensity = 1;
        this.model.add(scene);

        const floor = new Mesh(new PlaneGeometry(ground, ground), plain({ map: shadow, transparent: true, depthWrite: false }));
        floor.rotation.x = -Math.PI / 2;
        floor.position.set((this.box.minX + this.box.maxX) / 2, -0.29, (this.box.minY + this.box.maxY) / 2);
        this.model.add(floor);

        const active = plain({ color: '#ffb84d', transparent: true, opacity: 0.42, depthWrite: false });
        this.shape.rooms.forEach((room) => {
            const mesh = new Mesh(extrude(room.polygon, 0.002), active);
            mesh.position.y = 0.004;
            mesh.visible = false;
            const [x, y] = labelPoint(room.polygon);
            this.floors.push({ mesh, tint: true, label: new Vector3(x, 0.4, y) });
            this.model.add(mesh);
        });
        this.radius = Math.hypot(this.box.maxX - this.box.minX, this.box.maxY - this.box.minY) / 2 + 0.9;
    }

    /** A box by its centre on the plan, with its width running along the given direction. */
    addBox(material, [x, z], bottom, direction, [width, height, depth], parent = this.model) {
        const mesh = new Mesh(this.unitCube, this.materials[material]);
        mesh.scale.set(width, height, depth);
        mesh.position.set(x, bottom + height / 2, z);
        mesh.rotation.y = -Math.atan2(direction[1], direction[0]);
        mesh.castShadow = material !== 'glass';
        mesh.receiveShadow = true;
        parent.add(mesh);

        return mesh;
    }

    buildFloors() {
        const base = new Mesh(extrude(this.shape.polygon, 0.24), this.materials.base);
        base.position.y = -0.26;
        base.receiveShadow = true;
        this.model.add(base);
        this.shape.rooms.forEach((room, index) => {
            const material = TILED.includes(room.kind) ? this.materials.tile : this.materials.wood;
            const mesh = new Mesh(extrude(room.polygon, 0.02), material);
            mesh.position.y = -0.02;
            mesh.receiveShadow = true;
            mesh.userData = { index, material };
            const [x, y] = labelPoint(room.polygon);
            this.floors.push({ mesh, label: new Vector3(x, 0.4, y) });
            this.model.add(mesh);
        });
    }

    buildWalls() {
        const { rooms, polygon, outline, openings } = this.shape;
        for (const piece of wallPieces(rooms.map((room) => room.polygon), polygon, outline)) {
            const { direction } = axis(piece.line);
            for (const { middle, size } of solidParts(piece, openings)) {
                const center = [0, 1].map((i) => piece.line[0][i] + direction[i] * middle);
                this.addBox('wall', center, 0, direction, [size, CUT, piece.thickness]);
                this.addBox('cap', center, CUT, direction, [size, 0.02, piece.thickness]);
            }
        }
    }

    buildOpening({ type, line, swing }) {
        const { polygon, outline } = this.shape;
        const { direction, length } = axis(line);
        const thickness = wallThickness(line, polygon, outline);
        const center = [0, 1].map((i) => (line[0][i] + line[1][i]) / 2);
        const normal = [-direction[1] * swing, direction[0] * swing];

        if (type === 'window') {
            this.addBox('wall', center, 0, direction, [length, SILL, thickness]);
            this.addBox('white', center, SILL, direction, [length, 0.04, thickness + 0.08]);
            this.addBox('glass', center, SILL + 0.04, direction, [length, CUT - SILL - 0.04, 0.05]);
            [-0.5, 0, 0.5].forEach((part) => this.addBox('frame', [0, 1].map((i) => center[i] + direction[i] * part * (length - 0.05)), SILL + 0.04, direction, [0.05, CUT - SILL - 0.02, 0.08]));
        } else if (type === 'balcony') {
            this.addBox('glass', center, 0.05, direction, [length, CUT - 0.05, 0.05]);
            [-0.5, 0, 0.5].forEach((part) => this.addBox('frame', [0, 1].map((i) => center[i] + direction[i] * part * (length - 0.05)), 0, direction, [0.06, CUT + 0.02, 0.09]));
            this.addBox('frame', center, 0, direction, [length, 0.05, 0.12]);
            this.buildBalcony(center, direction, length);
        } else if (type !== 'passage') {
            const kind = wallKind(line, polygon, outline);
            // The leaf stands half open, the entrance is closed.
            const angle = type === 'entrance' ? 0 : 1.15;
            const leaf = [0, 1].map((i) => direction[i] * Math.cos(angle) + normal[i] * Math.sin(angle));
            const middle = [0, 1].map((i) => line[0][i] + (leaf[i] * length) / 2);
            this.addBox(type, middle, 0.01, leaf, [length - 0.04, CUT, kind === 'inner' ? 0.045 : 0.07]);
        }
    }

    buildBalcony(center, direction, length) {
        const deep = 1.2;
        const width = length + 0.8;
        const middle = [(this.box.minX + this.box.maxX) / 2, (this.box.minY + this.box.maxY) / 2];
        let normal = [-direction[1], direction[0]];
        if ((center[0] - middle[0]) * normal[0] + (center[1] - middle[1]) * normal[1] < 0) normal = normal.map((value) => -value);
        const at = (along, out) => [0, 1].map((i) => center[i] + direction[i] * along + normal[i] * (0.18 + out));
        this.addBox('base', at(0, deep / 2), -0.18, direction, [width, 0.16, deep]);
        this.addBox('glass', at(0, deep), -0.02, direction, [width, 1.05, 0.03]);
        this.addBox('frame', at(0, deep), 1.03, direction, [width, 0.05, 0.06]);
        [-1, 1].forEach((side) => {
            this.addBox('glass', at((side * width) / 2, deep / 2), -0.02, normal, [deep, 1.05, 0.03]);
            this.addBox('frame', at((side * width) / 2, deep / 2), 1.03, normal, [deep, 0.05, 0.06]);
        });
    }

    /** Furniture from plain boxes: enough to feel the size of a room. */
    buildPiece({ name, center, direction, normal, along, deep }) {
        // a and d are shares of the size: -0.5 is the left end or the wall side.
        const at = (a, d) => [0, 1].map((i) => center[i] + direction[i] * a * along + normal[i] * d * deep);
        const box = (material, a, d, bottom, width, height, depth) => this.addBox(material, at(a, d), bottom, direction, [width, height, depth]);
        const round = (material, a, d, bottom, radius, height) => {
            const mesh = new Mesh(new CylinderGeometry(radius, radius, height, 28), this.materials[material]);
            const [x, z] = at(a, d);
            mesh.position.set(x, bottom + height / 2, z);
            mesh.castShadow = mesh.receiveShadow = true;
            this.model.add(mesh);
        };

        ({
            bed: () => {
                box('oak', 0, 0, 0.08, along, 0.22, deep);
                box('oak', 0, -0.5 + 0.03 / deep, 0, along, 0.95, 0.06);
                box('white', 0, 0.02, 0.3, along - 0.08, 0.2, deep - 0.12);
                box('textile', 0, 0.16, 0.44, along - 0.02, 0.1, deep * 0.64);
                (along > 1.2 ? [-0.25, 0.25] : [0]).forEach((a) => box('linen', a, -0.36, 0.5, along > 1.2 ? along * 0.4 : along * 0.7, 0.12, 0.42));
            },
            sofa: () => {
                box('textile', 0, 0, 0.1, along, 0.32, deep);
                box('textile', 0, -0.38, 0.4, along, 0.42, deep * 0.24);
                [-1, 1].forEach((side) => box('textile', side * (0.5 - 0.09 / along), 0, 0.4, 0.18, 0.2, deep));
                [-0.21, 0.21].forEach((a) => box('linen', a, -0.16, 0.42, along * 0.36, 0.28, 0.14));
            },
            tv: () => {
                box('oak', 0, 0, 0.1, along, 0.36, deep);
                box('dark', 0, -0.1, 0.52, along * 0.72, 0.68, 0.05);
            },
            shelf: () => {
                box('oak', 0, 0, 0, along, CUT - 0.08, deep);
                [0.35, 0.8].forEach((y) => box('linen', 0, 0.06, y, along - 0.1, 0.34, deep));
            },
            wardrobe: () => {
                box('white', 0, 0, 0, along, CUT - 0.04, deep);
                box('dark', 0, 0.5, 0.05, 0.02, CUT - 0.14, 0.012);
            },
            desk: () => {
                box('oak', 0, 0, 0.7, along, 0.05, deep);
                [-1, 1].forEach((side) => box('dark', side * 0.46, 0, 0, 0.05, 0.7, deep * 0.9));
                box('dark', 0, -0.2, 0.75, 0.55, 0.36, 0.04);
            },
            counter: () => {
                box('white', 0, 0, 0, along, 0.86, deep);
                box('oak', 0, 0, 0.86, along, 0.04, deep + 0.02);
                box('white', 0.5 - 0.3 / along, 0, 0, 0.6, CUT - 0.03, deep);
                box('dark', -0.5 + 0.85 / along, 0, 0.9, 0.56, 0.015, deep * 0.8);
                box('dark', -0.5 + 0.3 / along, 0, 0.9, 0.4, 0.01, 0.36);
            },
            dining: () => {
                box('oak', 0, 0, 0.7, along, 0.05, deep);
                [[-0.42, -0.38], [0.42, -0.38], [-0.42, 0.38], [0.42, 0.38]].forEach(([a, d]) => box('dark', a, d, 0, 0.05, 0.7, 0.05));
                round('white', 0, 0, 0.75, 0.13, 0.08);
            },
            tub: () => {
                box('white', 0, 0, 0, along, 0.52, deep);
                box('glass', 0, 0, 0.5, along - 0.16, 0.03, deep - 0.16);
            },
            sink: () => {
                box('oak', 0, 0, 0.1, along, 0.68, deep);
                box('white', 0, 0, 0.78, along, 0.1, deep);
                round('dark', 0, 0.05, 0.875, 0.05, 0.01);
            },
            toilet: () => {
                box('white', 0, -0.36, 0, along, 0.85, deep * 0.28);
                box('white', 0, 0.12, 0, along * 0.6, 0.38, deep * 0.55);
                round('white', 0, 0.16, 0.38, along * 0.47, 0.06);
            },
            washer: () => {
                box('white', 0, 0, 0, along, 0.85, deep);
                box('dark', 0, 0.5, 0.25, 0.34, 0.34, 0.02);
            },
        })[name]();
    }

    buildLight() {
        const reach = Math.hypot(this.box.maxX - this.box.minX, this.box.maxY - this.box.minY) / 2 + 2;
        const sun = new DirectionalLight('#fff1dc', 2.6);
        sun.position.set(-7, 13, 6);
        sun.castShadow = true;
        sun.shadow.mapSize.set(2048, 2048);
        Object.assign(sun.shadow.camera, { left: -reach, right: reach, top: reach, bottom: -reach, near: 1, far: 40 });
        sun.shadow.bias = -0.0004;
        sun.shadow.normalBias = 0.02;
        sun.shadow.radius = 3;
        this.scene.add(sun, new HemisphereLight('#f4f8f8', '#cbbfa9', 0.9));
        this.scene.environmentIntensity = 0.45;

        const ground = new Mesh(new PlaneGeometry(80, 80), new ShadowMaterial({ opacity: 0.16 }));
        ground.rotation.x = -Math.PI / 2;
        ground.position.y = -0.27;
        ground.receiveShadow = true;
        this.scene.add(ground);
        this.radius = reach - 1.1;
    }

    bindPointer() {
        const canvas = this.renderer.domElement;
        let down = null;
        canvas.addEventListener('pointerdown', (event) => { down = [event.clientX, event.clientY]; });
        canvas.addEventListener('pointerup', (event) => {
            if (down && Math.hypot(event.clientX - down[0], event.clientY - down[1]) < 6 && event.button === 0) this.onPick?.(this.roomAt(event));
            down = null;
        });
        canvas.addEventListener('pointermove', (event) => {
            if (event.pointerType === 'mouse' && !event.buttons) this.onHover?.(this.roomAt(event));
        });
        canvas.addEventListener('pointerleave', () => this.onHover?.(null));
        canvas.style.cursor = 'grab';
    }

    /** Index of the room under the pointer: the point where the ray meets the floor, whatever stands on it. */
    roomAt(event) {
        const box = this.renderer.domElement.getBoundingClientRect();
        const point = new Vector3(((event.clientX - box.left) / box.width) * 2 - 1, -((event.clientY - box.top) / box.height) * 2 + 1, 0.5).unproject(this.camera);
        const ray = point.sub(this.camera.position);
        const hit = this.camera.position.clone().addScaledVector(ray, -this.camera.position.y / ray.y).sub(this.model.position);
        const index = this.shape.rooms.findIndex((room) => {
            let inside = false;
            for (const [a, b] of edges(room.polygon)) {
                if (a[1] > hit.z !== b[1] > hit.z && hit.x < ((b[0] - a[0]) * (hit.z - a[1])) / (b[1] - a[1]) + a[0]) inside = !inside;
            }

            return inside;
        });

        return index < 0 ? null : index;
    }

    highlight(index) {
        this.floors.forEach(({ mesh, tint }, position) => {
            if (tint) mesh.visible = position === index;
            else mesh.material = position === index ? this.materials.active : mesh.userData.material;
        });
        this.invalidate();
    }

    setView(view) {
        this.view = view;
        this.frameView(this.duration);
    }

    frameView(duration = 0) {
        const { aspect } = this.camera;
        const direction = this.view === 'top' ? new Vector3(0, 1, 0.001) : new Vector3(0.42, 1.12, 1);
        this.moveCamera(new Vector3(0, 0, 0.2), direction, (this.radius / Math.sin(this.narrowAngle)) * (aspect < 1 ? 1.02 : 0.94), duration);
    }

    labels() {
        return this.floors.map(({ label }) => this.toScreen(label.clone().add(this.model.position)));
    }
}
