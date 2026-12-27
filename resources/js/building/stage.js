import gsap from 'gsap';
import {
    ACESFilmicToneMapping, ExtrudeGeometry, MeshStandardMaterial, PCFShadowMap, PerspectiveCamera, PMREMGenerator, Scene, Shape, Vector2, Vector3, WebGLRenderer,
} from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';

export const UP = new Vector3(0, 1, 0);

export const paint = (color, roughness = 0.85, extra = {}) => new MeshStandardMaterial({ color, roughness, ...extra });

export const extrude = (polygon, height) => {
    const shape = new Shape(polygon.map(([x, y]) => new Vector2(x, y)));
    const geometry = new ExtrudeGeometry(shape, { depth: height, bevelEnabled: false });
    // Plan y becomes world z; the solid stands on y = 0.
    geometry.rotateX(Math.PI / 2);
    geometry.translate(0, height, 0);

    return geometry;
};

/** Renderer, camera and controls that every 3D view on the site shares. Subclasses fill the scene and call watchSize(). */
export class Stage {
    constructor(container, { alpha = false } = {}) {
        this.container = container;
        this.duration = matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 0.9;

        this.renderer = new WebGLRenderer({ antialias: true, alpha });
        this.renderer.setPixelRatio(Math.min(devicePixelRatio, 2));
        this.renderer.shadowMap.enabled = true;
        this.renderer.shadowMap.type = PCFShadowMap;
        this.renderer.shadowMap.autoUpdate = false;
        this.renderer.toneMapping = ACESFilmicToneMapping;
        container.prepend(this.renderer.domElement);

        this.scene = new Scene();
        const pmrem = new PMREMGenerator(this.renderer);
        this.scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
        this.scene.environmentIntensity = 0.32;
        pmrem.dispose();

        this.camera = new PerspectiveCamera(32, 1, 0.5, 900);
        this.controls = new OrbitControls(this.camera, this.renderer.domElement);
        this.controls.enableDamping = true;
        this.controls.enablePan = false;
        this.controls.maxPolarAngle = Math.PI * 0.485;
        // One finger turns the model sideways; a vertical swipe still scrolls the page.
        this.renderer.domElement.style.touchAction = 'pan-y';
        // The wheel scrolls the page; Ctrl + wheel, a pinch and the buttons zoom.
        container.addEventListener('wheel', (event) => { this.controls.enableZoom = event.ctrlKey; }, { capture: true, passive: true });
        container.addEventListener('pointerdown', () => { this.controls.enableZoom = true; }, { capture: true });
        this.controls.addEventListener('change', () => this.invalidate());
    }

    watchSize() {
        this.resizeObserver = new ResizeObserver(() => this.resize());
        this.resizeObserver.observe(this.container);
        this.resize();
    }

    resize() {
        const { clientWidth: width, clientHeight: height } = this.container;
        if (!width || !height) return;
        this.renderer.setSize(width, height);
        this.camera.aspect = width / height;
        this.camera.updateProjectionMatrix();
        this.frameView();
        this.refreshShadows();
    }

    /** Half of the narrower field of view, in radians. */
    get narrowAngle() {
        const vertical = (this.camera.fov * Math.PI) / 360;

        return Math.min(vertical, Math.atan(Math.tan(vertical) * this.camera.aspect));
    }

    /** Moves the camera so that it looks at the target from the given side. */
    moveCamera(target, direction, distance, duration) {
        const position = target.clone().add(direction.normalize().multiplyScalar(distance));
        this.controls.minDistance = distance * 0.35;
        this.controls.maxDistance = distance * 1.7;

        gsap.killTweensOf([this.camera.position, this.controls.target]);
        const options = { duration: duration * 1.25, ease: 'power3.inOut', onUpdate: () => this.invalidate() };
        gsap.to(this.camera.position, { x: position.x, y: position.y, z: position.z, ...options });
        gsap.to(this.controls.target, { x: target.x, y: target.y, z: target.z, ...options });
    }

    zoom(factor) {
        const { target, minDistance, maxDistance } = this.controls;
        const offset = this.camera.position.clone().sub(target);
        offset.setLength(Math.min(maxDistance, Math.max(minDistance, offset.length() * factor)));
        const { x, y, z } = offset.add(target);
        gsap.to(this.camera.position, { x, y, z, duration: this.duration / 2, ease: 'power2.out', overwrite: true, onUpdate: () => this.invalidate() });
    }

    /** Where a point of the model is on the screen, in CSS pixels. */
    toScreen(point) {
        const { clientWidth, clientHeight } = this.container;
        const { x, y } = point.project(this.camera);

        return { x: ((x + 1) / 2) * clientWidth, y: ((1 - y) / 2) * clientHeight };
    }

    refreshShadows() {
        this.renderer.shadowMap.needsUpdate = true;
        this.invalidate();
    }

    /** Draws only when something changed, so an idle page does not use the GPU. */
    invalidate() {
        this.frame ??= requestAnimationFrame(() => {
            this.frame = undefined;
            this.controls.update();
            this.renderer.render(this.scene, this.camera);
            this.onRender?.();
        });
    }
}
