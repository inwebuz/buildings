import { EquirectangularReflectionMapping, SRGBColorSpace, TextureLoader } from 'three';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';

const readModel = async (url) => {
    const draco = new DRACOLoader();
    try {
        return (await new GLTFLoader().setDRACOLoader(draco).loadAsync(url)).scene;
    } finally {
        draco.dispose();
    }
};

const readTexture = async (url, { flipY = false } = {}) => {
    const texture = await new TextureLoader().loadAsync(url);
    texture.colorSpace = SRGBColorSpace;
    texture.flipY = flipY;
    texture.anisotropy = 8;

    return texture;
};

/**
 * The buildings with light computed in Blender. Returns null when there is no such model or it did not load:
 * the scene then draws the simple one.
 */
export async function loadBuildings(render, { sky = false } = {}) {
    if (!render) return null;
    try {
        // A phone gets textures of half the size.
        const size = Math.min(innerWidth, innerHeight) < 700 ? 'small' : 'url';
        const keys = render.modules.map(({ key }) => key);
        const [scene, site, reflection, backdrop, ...maps] = await Promise.all([
            readModel(render.model),
            readTexture(render.textures.site[size], { flipY: true }),
            readTexture(render.textures.sky.small, { flipY: true }),
            sky ? readTexture(render.textures.sky[size], { flipY: true }) : null,
            ...keys.map((key) => readTexture(render.textures[key][size])),
        ]);
        reflection.mapping = EquirectangularReflectionMapping;
        const shapes = new Map();
        scene.traverse((object) => object.isMesh && shapes.set(object.name, object.geometry));

        return { ...render, shapes, site, reflection, backdrop, center: render.site.center, reach: render.site.reach, maps: new Map(keys.map((key, index) => [key, maps[index]])) };
    } catch (error) {
        console.warn('The detailed model is not available', error);

        return null;
    }
}
