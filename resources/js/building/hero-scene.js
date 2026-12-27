import gsap from 'gsap';
import { BackSide, BoxGeometry, Color, InstancedMesh, Matrix4, Mesh, MeshStandardMaterial, Quaternion, ShaderMaterial, SphereGeometry, Vector3 } from 'three';
import { BuildingScene } from './scene.js';

const mix = (from, to, t) => new Color(from).lerp(new Color(to), t);
const smooth = (from, to, value) => {
    const t = Math.min(1, Math.max(0, (value - from) / (to - from)));

    return t * t * (3 - 2 * t);
};

const DAY = { top: '#b9d0d8', horizon: '#eef1ec', sun: '#fff1dc', hemi: '#eef6f8' };
const DUSK = { top: '#16243a', horizon: '#87606c', sun: '#ff9a6c', hemi: '#7f93bd' };

/** The same building as in the explorer, shot as a scene: a slow camera, dusk, and light in free apartments. */
export class HeroScene extends BuildingScene {
    constructor(container, data, options) {
        super(container, data, options);
        this.isLit = options.isLit;
        this.controls.enabled = false;
        this.progress = 0;
        this.sway = { x: 0 };

        this.sky = new Mesh(new SphereGeometry(10, 32, 16), new ShaderMaterial({
            side: BackSide, depthWrite: false, depthTest: false, fog: false,
            uniforms: { top: { value: new Color() }, horizon: { value: new Color() } },
            vertexShader: 'varying float h; void main() { h = normalize(position).y; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
            fragmentShader: `uniform vec3 top; uniform vec3 horizon; varying float h;
                void main() { gl_FragColor = vec4(mix(horizon, top, smoothstep(0.0, 0.26, h)), 1.0);
                #include <colorspace_fragment>
                }`,
        }));
        // Drawn first and carried along with the camera, so it is never cut off by the far plane.
        this.sky.renderOrder = -1;
        this.sky.frustumCulled = false;
        this.scene.add(this.sky);
        this.buildCity();
        this.buildLamps();

        container.addEventListener('pointermove', (event) => {
            if (event.pointerType !== 'mouse') return;
            gsap.to(this.sway, { x: event.clientX / innerWidth - 0.5, duration: 1.4, ease: 'power3.out', overwrite: true, onUpdate: () => this.place() });
        });
        this.setProgress(0);
    }

    /** How far to the left of the building a point is, as the camera sees it. The text stands there. */
    leftness(angle, distance) {
        return (-0.88 * Math.cos(angle) + 0.48 * Math.sin(angle)) * distance;
    }

    keepsTree(angle, distance) {
        return this.leftness(angle, distance) < this.world.radius * 0.75;
    }

    /** Pale neighbours that give the building a scale and a horizon. */
    buildCity() {
        const { center, radius } = this.world;
        const boxes = [];
        for (let i = 0; i < 70; i++) {
            const angle = i * 2.39996;
            const away = radius + 130 + ((i * 53) % 190);
            const [x, z] = [Math.cos(angle) * away, Math.sin(angle) * away];
            // Leaves the space in front of the camera open.
            if (x * 0.45 + z * 0.89 > -away * 0.35 || this.leftness(angle, away) > 80) continue;
            const height = 7 + ((i * 29) % 20);
            boxes.push(new Matrix4().compose(
                new Vector3(center.x + x, height / 2, center.z + z), new Quaternion().setFromAxisAngle(new Vector3(0, 1, 0), (i % 4) * 0.4),
                new Vector3(14 + ((i * 7) % 18), height, 13 + ((i * 11) % 10)),
            ));
        }
        const city = new InstancedMesh(new BoxGeometry(1, 1, 1), new MeshStandardMaterial({ color: '#cfd6d4', roughness: 1 }), boxes.length);
        boxes.forEach((matrix, index) => city.setMatrixAt(index, matrix));
        this.scene.add(city);
    }

    /** One mesh per block; windows are ordered by apartment, so raising the count lights homes one by one. */
    buildLamps() {
        this.lampMaterial = new MeshStandardMaterial({ color: '#2a1c0c', emissive: '#ff9d33', emissiveIntensity: 1.7, roughness: 0.6 });
        this.lamps = [];
        const swell = new Matrix4().makeScale(0.97, 0.97, 1.25);
        for (const entry of this.blocks.values()) {
            const homes = [];
            for (const item of entry.floors.values()) {
                item.windows.forEach((matrices, code) => {
                    if (!this.isLit({ block: entry.id, floor: item.number, code })) return;
                    const shift = new Matrix4().makeTranslation(item.group.position.x, item.level, item.group.position.z);
                    homes.push(matrices.map((matrix) => shift.clone().multiply(matrix).multiply(swell)));
                });
            }
            homes.sort((a, b) => ((a[0].elements[13] * 91 + a[0].elements[12] * 37) % 17) - ((b[0].elements[13] * 91 + b[0].elements[12] * 37) % 17));
            const all = homes.flat();
            if (!all.length) continue;
            const mesh = new InstancedMesh(this.unitBox, this.lampMaterial, all.length);
            all.forEach((matrix, index) => mesh.setMatrixAt(index, matrix));
            entry.group.add(mesh);
            this.lamps.push({ mesh, total: all.length });
        }
    }

    setProgress(progress) {
        this.progress = progress;
        const dusk = smooth(0.12, 0.62, progress);
        const horizon = mix(DAY.horizon, DUSK.horizon, dusk);
        this.sky.material.uniforms.top.value.copy(mix(DAY.top, DUSK.top, dusk));
        this.sky.material.uniforms.horizon.value.copy(horizon);
        this.scene.fog.color.copy(horizon);
        this.scene.environmentIntensity = 0.32 - 0.27 * dusk;
        this.sun.color.copy(mix(DAY.sun, DUSK.sun, dusk));
        this.sun.intensity = 3 - 2.72 * dusk;
        this.hemisphere.color.copy(mix(DAY.hemi, DUSK.hemi, dusk));
        this.hemisphere.intensity = 0.55 - 0.12 * dusk;
        const lit = smooth(0.34, 0.86, progress);
        this.lamps.forEach(({ mesh, total }) => {
            mesh.count = Math.round(total * lit);
            mesh.visible = mesh.count > 0;
        });
        this.place();
    }

    place() {
        const { clientWidth: width, clientHeight: height } = this.container;
        if (!width || !height) return;
        const { center, radius, height: top } = this.world;
        const t = smooth(0, 1, this.progress ?? 0);
        const tall = width / height < 1;
        const angle = 0.72 - 0.42 * t + (this.sway?.x ?? 0) * 0.09;
        const vertical = (this.camera.fov * Math.PI) / 360;
        const narrow = Math.min(vertical, Math.atan(Math.tan(vertical) * this.camera.aspect));
        const distance = (Math.hypot(radius, top / 2) / Math.sin(narrow)) * ((tall ? 0.94 : 0.86) - 0.12 * t);
        const rise = 0.2 - 0.07 * t;
        this.camera.position.set(
            center.x + Math.sin(angle) * distance * Math.cos(rise), top * 0.4 + Math.sin(rise) * distance, center.z + Math.cos(angle) * distance * Math.cos(rise),
        );
        this.sky?.position.copy(this.camera.position);
        // On a phone the camera stands further away: the haze has to start behind the building all the same.
        Object.assign(this.scene.fog, { near: distance + radius, far: distance + 440 });
        this.camera.far = distance + 700;
        // The text stands on the left (above on a phone), the building keeps to the free side.
        this.camera.setViewOffset(width, height, tall ? 0 : -width * 0.19, tall ? -height * 0.2 : -height * 0.07, width, height);
        this.controls.target.set(center.x, top * 0.4, center.z);
        this.camera.lookAt(this.controls.target);
        this.invalidate();
    }

    flyTo() {
        this.place();
    }

    applyMaterials() {
        for (const entry of this.blocks.values()) {
            for (const item of entry.floors.values()) {
                const base = item.number === 1 ? this.materials.base : this.materials.wall;
                item.units.forEach(({ mesh }, code) => {
                    const hovered = this.hovered?.block === entry.id && this.hovered.floor === item.number && this.hovered.code === code;
                    mesh.material = hovered ? this.materials.hover : base;
                });
                item.common.forEach((mesh) => {
                    mesh.material = base;
                });
            }
        }
        this.invalidate();
    }

    invalidate() {
        if (!this.paused) super.invalidate();
    }
}
