import Phaser from 'phaser';
import { CAT_ORTHO, facing } from './iso';
import { AccMeta, Anchor, Slot, accKey, placeOnFrame } from './accessories';

type AnimMeta = { fps: number; loop: boolean; frames: number; dirs?: Record<string, { head_anchor: Anchor[] }> };
export type CatMeta = { cat: string; cell: number; origin: [number, number]; anims: Record<string, AnimMeta> };

/** Loads a cat atlas on demand and registers its animations: `${cat}:${anim}:${dir}`. */
export function loadCat(scene: Phaser.Scene, slug: string): Promise<CatMeta> {
  const ready = () => {
    const meta = (scene.textures.get(slug).customData as { meta: { porchlings: CatMeta } }).meta.porchlings;
    for (const [name, a] of Object.entries(meta.anims)) {
      for (const dir of a.dirs ? Object.keys(a.dirs) : ['S', 'W']) {
        const key = `${slug}:${name}:${dir}`;
        if (scene.anims.exists(key)) continue;
        scene.anims.create({
          key,
          frames: Array.from({ length: a.frames }, (_, i) => ({ key: slug, frame: `${name}_${dir}_${String(i).padStart(2, '0')}` })),
          frameRate: a.fps,
          repeat: a.loop ? -1 : 0,
        });
      }
    }
    return meta;
  };
  if (scene.textures.exists(slug)) return Promise.resolve(ready());
  return new Promise((resolve, reject) => {
    scene.load.atlas(slug, `assets/cats/${slug}.webp`, `assets/cats/${slug}.json`);
    scene.load.once(Phaser.Loader.Events.COMPLETE, () => (scene.textures.exists(slug) ? resolve(ready()) : reject(new Error('missing ' + slug))));
    scene.load.start();
  });
}

/** A cat on the yard: knows its world position and plays the shared animations. */
export class CatActor {
  sprite: Phaser.GameObjects.Sprite;
  wx: number;
  wy: number;
  /** Draw order for a world position (the yard puts cats outside the gate above the front fence). */
  depthOf: (wx: number, wy: number, screenY: number) => number = (_x, _y, sy) => sy;
  /** Called after every move, e.g. to keep a name tag above the cat. */
  onMove: (() => void) | null = null;
  /** Screen pixels the cat is raised above its ground point (lying on a bed's cushion). */
  lift = 0;

  /** Worn head / neck items drawn over the cat, following its head on every frame. */
  private worn = new Map<Slot, { item: string; body: string; img: Phaser.GameObjects.Image; rest: Record<'S' | 'W', Anchor>; cell: number }>();
  private followWorn = () => this.updateWorn();

  constructor(
    private scene: Phaser.Scene,
    public slug: string,
    private meta: CatMeta,
    private toScreen: (x: number, y: number) => { x: number; y: number },
    pxPerUnit: number,
    x: number,
    y: number,
  ) {
    this.wx = x;
    this.wy = y;
    const p = toScreen(x, y);
    this.sprite = scene.add.sprite(p.x, p.y, slug);
    this.sprite.setOrigin(meta.origin[0] / meta.cell, meta.origin[1] / meta.cell);
    this.sprite.setScale(pxPerUnit / (meta.cell / CAT_ORTHO));
    this.sprite.setDepth(p.y);
  }

  private tween: Phaser.Tweens.Tween | null = null;

  play(anim: string, dir: 'S' | 'W' = 'S', flip = false) {
    if (!this.sprite.active) return;
    this.sprite.setFlipX(flip);
    this.sprite.play(`${this.slug}:${anim}:${dir}`, true);
  }

  /** Play a one-shot animation and resolve when it ends. */
  once(anim: string, dir: 'S' | 'W' = 'S', flip = false): Promise<void> {
    return new Promise((resolve) => {
      let done = false;
      const finish = () => {
        if (done) return;
        done = true;
        resolve();
      };
      this.play(anim, dir, flip);
      this.sprite.once(Phaser.Animations.Events.ANIMATION_COMPLETE, finish);
      // Fallback: never hang if the animation is interrupted or missing.
      this.scene.time.delayedCall(6000, finish);
    });
  }

  /** Walk along world-space waypoints at `speed` units/second. */
  async walk(points: { x: number; y: number }[], speed = 0.9, anim = 'walk'): Promise<void> {
    for (const pt of points) {
      const dx = pt.x - this.wx;
      const dy = pt.y - this.wy;
      const dist = Math.hypot(dx, dy);
      if (!this.sprite.active) return;
      if (dist < 1e-3) continue;
      const f = facing(dx, dy);
      this.play(anim, f.dir, f.flip);
      const from = { x: this.wx, y: this.wy };
      await new Promise<void>((resolve) => {
        this.tween = this.scene.tweens.addCounter({
          from: 0,
          to: 1,
          duration: (dist / speed) * 1000,
          onUpdate: (tw) => {
            const t = tw.getValue() ?? 0;
            this.wx = from.x + dx * t;
            this.wy = from.y + dy * t;
            const p = this.toScreen(this.wx, this.wy);
            this.sprite.setPosition(p.x, p.y - this.lift).setDepth(this.depthOf(this.wx, this.wy, p.y));
            this.onMove?.();
          },
          onComplete: () => resolve(),
          onStop: () => resolve(),
        });
      });
    }
  }

  /** Glide to a world point while the lift changes (hopping into or out of a bed). */
  hop(to: { x: number; y: number }, lift: number, ms = 450): Promise<void> {
    const from = { x: this.wx, y: this.wy, lift: this.lift };
    return new Promise<void>((resolve) => {
      if (!this.sprite.active) return resolve();
      this.tween = this.scene.tweens.addCounter({
        from: 0,
        to: 1,
        duration: ms,
        ease: 'Sine.inOut',
        onUpdate: (tw) => {
          const t = tw.getValue() ?? 0;
          this.wx = from.x + (to.x - from.x) * t;
          this.wy = from.y + (to.y - from.y) * t;
          // A little arc on top of the straight change of height.
          this.lift = from.lift + (lift - from.lift) * t;
          const p = this.toScreen(this.wx, this.wy);
          this.sprite.setPosition(p.x, p.y - this.lift - Math.sin(t * Math.PI) * 10).setDepth(this.depthOf(this.wx, this.wy, p.y));
          this.onMove?.();
        },
        onComplete: () => resolve(),
        onStop: () => resolve(),
      });
    });
  }

  /** Put the cat at a world point (and lift) right away. */
  place(x: number, y: number, lift = 0) {
    this.wx = x;
    this.wy = y;
    this.lift = lift;
    const p = this.toScreen(x, y);
    this.sprite.setPosition(p.x, p.y - lift).setDepth(this.depthOf(x, y, p.y));
    this.onMove?.();
  }

  /** Re-apply depth after depthOf changed. */
  layout() {
    this.sprite.setDepth(this.depthOf(this.wx, this.wy, this.sprite.y));
    this.onMove?.();
  }

  /** Dress the cat (null takes an item off). Needs the accessory sprites loaded. */
  dress(items: Partial<Record<Slot, string | null>>, acc: AccMeta) {
    const body = acc.cats[this.slug] ?? 'standard';
    for (const [slot, item] of Object.entries(items) as [Slot, string | null][]) {
      const cur = this.worn.get(slot);
      if (cur?.item === item) continue;
      cur?.img.destroy();
      this.worn.delete(slot);
      const rest = item ? acc.items[item]?.[body] : undefined;
      if (!item || !rest || !this.scene.textures.exists(accKey(item, body, 'S'))) continue;
      const img = this.scene.add.image(this.sprite.x, this.sprite.y, accKey(item, body, 'S'));
      this.worn.set(slot, { item, body, img, rest, cell: acc.cell });
    }
    this.scene.events.off('postupdate', this.followWorn);
    if (this.worn.size) this.scene.events.on('postupdate', this.followWorn);
    this.updateWorn();
  }

  private updateWorn() {
    if (!this.worn.size) return;
    const name = String(this.sprite.frame?.name ?? '');
    const m = /^(.+)_([SW])_(\d+)$/.exec(name);
    const anchor = m ? this.meta.anims[m[1]]?.dirs?.[m[2]]?.head_anchor[Number(m[3])] : undefined;
    const dir = (m?.[2] ?? 'S') as 'S' | 'W';
    const k = this.sprite.scaleX;
    const left = this.sprite.x - this.sprite.originX * this.meta.cell * k;
    const top = this.sprite.y - this.sprite.originY * this.meta.cell * k;
    for (const [slot, w] of this.worn) {
      if (!anchor || !this.sprite.visible) {
        w.img.setVisible(false);
        continue;
      }
      const p = placeOnFrame(anchor, w.rest[dir], this.meta.cell, this.sprite.flipX, w.cell);
      w.img
        .setTexture(accKey(w.item, w.body, dir))
        .setVisible(true)
        .setFlipX(this.sprite.flipX)
        .setOrigin(p.originX, p.originY)
        .setRotation(p.rotation)
        .setScale((k * this.meta.cell) / w.cell)
        .setAlpha(this.sprite.alpha)
        .setPosition(left + p.x * k, top + p.y * k)
        .setDepth(this.sprite.depth + (slot === 'head' ? 0.02 : 0.01));
    }
  }

  destroy() {
    this.tween?.stop();
    this.tween = null;
    this.scene.events.off('postupdate', this.followWorn);
    for (const w of this.worn.values()) w.img.destroy();
    this.worn.clear();
    this.sprite.destroy();
  }
}
