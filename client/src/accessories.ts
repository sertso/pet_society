// Dress-up sprites (art/blender/pack_accessories.py): one sprite per item, body type and direction,
// rendered at the cat's rest pose with its head anchor. The game moves and turns the sprite from that
// rest anchor to each animation frame's head anchor (same math as art/blender/compose_accessory.py).
import Phaser from 'phaser';

export type Anchor = { x: number; y: number; angle: number };
export type AccMeta = { cell: number; cats: Record<string, string>; items: Record<string, Record<string, Record<'S' | 'W', Anchor>>> };
export const SLOTS = ['head', 'neck'] as const;
export type Slot = (typeof SLOTS)[number];
export const SLOT_TYPE: Record<Slot, string> = { head: 'accessory', neck: 'clothing' };

export const accKey = (item: string, body: string, dir: string) => `acc:${item}_${body}_${dir}`;

/** Queue the json in preload(); the sprites load once it is there (see loadAccessorySprites). */
export function preloadAccessories(scene: Phaser.Scene) {
  scene.load.json('accessories', 'assets/accessories/accessories.json');
  for (const item of ['hat_beanie', 'hat_bow', 'hat_flowers', 'hat_crown', 'neck_collar', 'neck_bandana', 'neck_scarf', 'neck_bowtie']) {
    scene.load.image(`icon:${item}`, `assets/accessories/icon_${item}.webp`);
  }
}

export function loadAccessorySprites(scene: Phaser.Scene): Promise<AccMeta> {
  const meta = scene.cache.json.get('accessories') as AccMeta;
  let queued = 0;
  for (const [item, bodies] of Object.entries(meta.items)) {
    for (const body of Object.keys(bodies)) {
      for (const dir of ['S', 'W']) {
        const key = accKey(item, body, dir);
        if (scene.textures.exists(key)) continue;
        scene.load.image(key, `assets/accessories/${item}_${body}_${dir}.webp`);
        queued++;
      }
    }
  }
  if (!queued) return Promise.resolve(meta);
  return new Promise((resolve) => {
    scene.load.once(Phaser.Loader.Events.COMPLETE, () => resolve(meta));
    scene.load.start();
  });
}

/**
 * Where an accessory goes on one frame: position of its rest anchor inside the cat cell (pixels),
 * rotation (radians, clockwise) and its origin. Accessory sprites can have another cell size than the cat
 * (`accCell`): both cells show the same area, so draw the accessory scaled by cell / accCell.
 */
export function placeOnFrame(frameAnchor: Anchor, rest: Anchor, cell: number, flip: boolean, accCell = cell) {
  const fx = flip ? cell - frameAnchor.x : frameAnchor.x;
  const fa = flip ? -frameAnchor.angle : frameAnchor.angle;
  const ra = flip ? -rest.angle : rest.angle;
  return {
    x: fx,
    y: frameAnchor.y,
    rotation: Phaser.Math.DegToRad(fa - ra),
    originX: (flip ? accCell - rest.x : rest.x) / accCell,
    originY: rest.y / accCell,
  };
}
