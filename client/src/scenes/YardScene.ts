import Phaser from 'phaser';
import { Api, ApiError, GameState, Visit, serverAddress, setServerAddress } from '../api';
import { CatActor, loadCat } from '../catSprite';
import { askName } from '../nameDialog';
import { GoogleLink, openSettings } from '../settingsDialog';
import { googleAvailable, googleIdToken } from '../googleSignIn';
import { openCatCard, openNoRoom } from '../catCard';
import { LeaveWarning } from '../leaveWarning';
import { ITEM, ITEM_PX_PER_UNIT, YARD, YARD_PX_PER_UNIT, project } from '../iso';
import { rarityColor, rarityLabel } from '../rarity';
import { freeTile, spotForTile } from '../toySpots';
import { openShop } from '../shopDialog';
import { openAlbum } from '../albumDialog';
import { openCraft } from '../craftDialog';
import { openDress } from '../dressDialog';
import { AccMeta, Slot, accKey, loadAccessorySprites, placeOnFrame, preloadAccessories } from '../accessories';
import type { CatMeta } from '../catSprite';
import { Pt, YardLayout, variantKey, yardLayout } from '../yardLayout';
import * as sfx from '../sfx';
import { CANVAS_SIZE, H, RENDER_SCALE, W } from '../resolution';
import { adPrivacyRequired, offerAd, rewardText, showAdPrivacyOptions, watchAd } from '../ads';

const BG_SCALE = 0.28;
const BG_CENTER = { x: W / 2, y: 330 };
const PX = YARD_PX_PER_UNIT * BG_SCALE; // screen px per world unit

const FOODS = ['food_common', 'food_uncommon', 'food_rare', 'food_epic', 'food_legendary'];
const TOYS = ['toy_yarn', 'toy_mouse', 'toy_bell_ball', 'toy_box', 'toy_feather', 'toy_scratch_post'];
const BEDS = ['bed_common', 'bed_uncommon', 'bed_rare', 'bed_epic', 'bed_legendary'];
const TICK_MS = 8000;
const TRAY_BUTTONS_Y = 694;
const FOOD_CARD = { top: 738, h: 100 };
// The front fences + gate (assets/yard/front_*.webp) are drawn over everything inside the yard.
const FRONT_DEPTH = 2000;
const HUD_DEPTH = 5000;
// A press that moves less than this is a tap, more is a drag of the yard (canvas pixels, like the pointer).
const TAP_SLOP = 10 * RENDER_SCALE;
// Two-finger zoom range (owner: zoom, but not too much).
const ZOOM_MIN = 0.8;
const ZOOM_MAX = 1.6;
const BOND_MAX = 10;
const CARD_ANIM = 'happy';
// Resident idle actions: [action, weight]. 'walk' strolls around, 'play' visits a toy, 'sleep' goes to bed.
const IDLE_ACTIONS: [string, number][] = [['sleep', 4], ['sit_idle', 2], ['wash_paw', 2], ['stretch', 1], ['look_around', 1], ['purr', 1], ['walk', 3], ['play', 3]];

type Resident = {
  slug: string;
  actor: CatActor;
  home: Pt;
  timer: Phaser.Time.TimerEvent | null;
  busy: boolean;
  dead: boolean;
  /** Lying in its bed (raised onto the cushion, drawn between the bed and the bed's front). */
  inBed: boolean;
  zz: Phaser.Time.TimerEvent | null;
};

/**
 * How a cat lies in each bed: height of the cushion (world units), an optional sleeping spot offset
 * from the bed centre (the tent's cat sleeps on the mat in front of its door), and whether the bed
 * has a front layer (assets/items/<bed>_front.png, art/blender/render_bed_fronts.py).
 */
const BED_SLEEP: Record<string, { z: number; spot?: Pt; front: boolean }> = {
  bed_common: { z: 0.2, front: true },
  bed_uncommon: { z: 0.22, front: true },
  bed_rare: { z: 0.38, front: true },
  bed_epic: { z: 0.03, spot: { x: 0.6, y: -0.6 }, front: false },
  bed_legendary: { z: 0.34, front: true },
};
// Where a cat stands before hopping into a bed: in front of it, toward the camera.
const BED_APPROACH = { x: 0.8, y: -0.8 };
const BED_SCALE = 1.4; // beds are drawn big enough for a curled-up cat
type Visitor = { visit: Visit; actor: CatActor; ring: Phaser.GameObjects.Graphics; busy: boolean; coin: Phaser.GameObjects.Image | null; collecting: boolean; leaving: boolean };

export class YardScene extends Phaser.Scene {
  private api = new Api();
  private state!: GameState;
  private layout: YardLayout = yardLayout({ left: 0, right: 0 });
  private bg!: Phaser.GameObjects.Image;
  private front!: Phaser.GameObjects.Image;
  private bowls: Phaser.GameObjects.Image[] = [];
  private visitors = new Map<number, Visitor>();
  private arriving = new Set<number>();
  private departed = new Set<number>();
  private selected: number | null = null;
  private ticking = false;
  private goldText!: Phaser.GameObjects.Text;
  private tray!: Phaser.GameObjects.Container;
  private hint!: Phaser.GameObjects.Text;
  private residents = new Map<string, Resident>();
  private residentSync: Promise<void> = Promise.resolve();
  /** Which bed spot (index into layout.bedSpots) each bonded cat calls home. */
  private homeOf = new Map<string, number>();
  private bedImages: Phaser.GameObjects.Image[] = [];
  /** Morning gift boxes by the residents' beds, keyed by cat. */
  private giftImages = new Map<string, Phaser.GameObjects.Image>();
  private claiming = false;
  /** Dress-up sprite metadata; null until loaded (or if missing from this build). */
  private acc: AccMeta | null = null;
  /** Residents already petted this session (the server allows one bonding bump a day). */
  private pettedToday = new Set<string>();
  private toys = new Map<number, { img: Phaser.GameObjects.Image; spot: Pt }>();
  private renaming = false;
  private askedNoRoom = new Set<number>();
  private leaveWarning = new LeaveWarning();
  /** Time of the last pinch-zoom move, so lifting the fingers is not a tap. */
  private lastPinch = -1e9;

  constructor() {
    super('yard');
  }

  preload() {
    this.load.image('album_icon', 'assets/cats/thumbs/calico.webp');
    preloadAccessories(this);
    // Only the smallest yard up front: each variant is a large texture, others load on demand.
    const v0 = variantKey(0, 0);
    this.load.image(`yard_${v0}`, `assets/yard/yard_${v0}.webp`);
    this.load.image(`front_${v0}`, `assets/yard/front_${v0}.webp`);
    for (const slug of [...FOODS, ...TOYS, ...BEDS, 'bowl_empty', 'pickup_coin', 'pickup_gift']) this.load.image(slug, `assets/items/${slug}.png`);
    for (const slug of BEDS.filter((b) => BED_SLEEP[b]?.front)) this.load.image(`${slug}_front`, `assets/items/${slug}_front.png`);
  }

  async create() {
    this.bg = this.add.image(BG_CENTER.x, BG_CENTER.y, 'yard_L0R0').setScale(BG_SCALE).setDepth(-1000);
    this.front = this.add.image(BG_CENTER.x, BG_CENTER.y, 'front_L0R0').setScale(BG_SCALE).setDepth(FRONT_DEPTH);
    this.applyLayout();

    // Every HUD element must use hud() (scroll factor 0): it then stays unzoomed on the HUD camera.
    const hud = <T extends Phaser.GameObjects.Components.ScrollFactor & Phaser.GameObjects.Components.Depth>(o: T, d = HUD_DEPTH + 1): T => {
      o.setScrollFactor(0);
      o.setDepth(d);
      return o;
    };
    hud(this.add.rectangle(W / 2, 34, W - 24, 44, 0xfff8ec, 0.92).setStrokeStyle(2, 0xe0c9a6), HUD_DEPTH);
    hud(this.add.image(34, 17, 'pickup_coin').setScale(0.62)); // the coin sits high in its sprite: level with the number
    this.goldText = hud(this.text(64, 34, '…', 22).setOrigin(0, 0.5));
    const gear = hud(this.text(W - 34, 34, '⚙', 24));
    gear.setInteractive({ useHandCursor: true }).on('pointerdown', async () => {
      if (!this.state) {
        void this.changeServer();
        return;
      }
      const adPrivacy = this.state.ads ? await adPrivacyRequired().catch(() => false) : false;
      openSettings({
        onAdPrivacy: adPrivacy ? showAdPrivacyOptions : undefined,
        playerId: this.state.player.id,
        server: serverAddress(),
        onServer: () => void this.changeServer(),
        onDelete: async () => {
          await this.api.deleteAccount();
          this.time.removeAllEvents();
          window.location.reload(); // starts over as a new guest
        },
        google: googleAvailable()
          ? {
              linked: this.state.player.google_linked,
              onLink: async (): Promise<GoogleLink> => {
                const idToken = await googleIdToken();
                if (!idToken) return { status: 'cancelled' };
                try {
                  await this.api.linkGoogle(idToken);
                } catch (e) {
                  if (e instanceof ApiError && e.code === 'google_account_in_use') return { status: 'in_use' };
                  throw e;
                }
                await this.refresh();
                return { status: 'linked' };
              },
              onSwitch: async () => {
                // A fresh token: the one from the link attempt may have expired (about 1 h).
                const idToken = await googleIdToken();
                if (!idToken) throw new Error('Sign-in was cancelled.');
                await this.api.logout().catch(() => undefined); // the guest yard left behind keeps no live token
                await this.api.signInGoogle(idToken);
                this.time.removeAllEvents();
                window.location.reload();
              },
            }
          : undefined,
      });
    });
    this.hint = hud(this.text(W / 2, 640, 'Waiting for a visitor…', 16));
    this.tray = this.add.container(0, 0).setDepth(HUD_DEPTH + 1).setScrollFactor(0);

    // Browsers start audio only after a gesture.
    this.input.on('pointerdown', () => sfx.unlockAudio());
    document.addEventListener('pointerdown', () => sfx.unlockAudio(), { once: true });
    // Drag to see the whole yard once it is bigger than the screen; pinch (or wheel) to zoom.
    this.setupCameraControls();

    if (import.meta.env.DEV) {
      // Test hooks for scripts/screenshots-*.mjs (dev builds only).
      const onPage = (o: { x: number; y: number }) => {
        const cam = this.cameras.main;
        return this.toPage((o.x - cam.worldView.x) * cam.zoom, (o.y - cam.worldView.y) * cam.zoom);
      };
      const residentAt = () => {
        const r = this.residents.values().next().value;
        return r ? onPage({ x: r.actor.sprite.x, y: r.actor.sprite.y - 20 }) : null;
      };
      (window as unknown as { __porchlings: unknown }).__porchlings = {
        resident: residentAt,
        residentLabel: residentAt,
        visitor: () => {
          const v = this.visitors.values().next().value;
          return v ? onPage({ x: v.actor.sprite.x, y: v.actor.sprite.y - 20 }) : null;
        },
        accLoaded: () => !!this.acc,
        gift: () => {
          const g = this.giftImages.values().next().value;
          return g ? onPage(g) : null;
        },
        scrollTo: (x: number) => this.cameras.main.centerOn(x + W / 2, H / 2),
        zoom: (z: number) => this.setZoom(z),
        coin: () => {
          const v = [...this.visitors.values()].find((x) => x.coin);
          return v?.coin ? onPage(v.coin) : null;
        },
      };
    }
    this.events.once('shutdown', () => {
      for (const r of this.residents.values()) this.dropResident(r);
      this.residents.clear();
    });

    this.acc = await loadAccessorySprites(this).catch((e) => {
      console.warn('accessories not loaded', e);
      return null;
    });
    try {
      await this.api.ensureSession();
      await this.refresh();
      if (this.state.decay.left.length) {
        const names = this.state.decay.left.map((slug) => this.catName(slug)).join(', ');
        this.hint.setText(`${names} missed you and moved on.\nFeed visitors daily to keep your cats.`);
      }
      const visits = this.state.visits ?? (this.state.visit ? [this.state.visit] : []);
      for (const v of visits) void this.showVisitor(v, true);
    } catch (e) {
      this.hint.setText(`Cannot reach the server\n${serverAddress()}\nTap here to change it.`);
      this.hint.setInteractive({ useHandCursor: true }).once('pointerdown', () => void this.changeServer());
    }
    this.time.addEvent({ delay: TICK_MS, loop: true, callback: () => void this.tick() });
  }

  /**
   * The HUD gets its own unzoomed camera: objects with scroll factor 0 draw only there, the yard
   * only on the main camera, which the player drags and pinch-zooms.
   */
  private setupCameraControls() {
    const cam = this.cameras.main;
    // One game unit is RENDER_SCALE canvas pixels on both cameras.
    cam.setZoom(RENDER_SCALE).centerOn(W / 2, H / 2);
    const hudCam = this.cameras.add(0, 0, CANVAS_SIZE.width, CANVAS_SIZE.height, false, 'hud');
    hudCam.setOrigin(0, 0).setZoom(RENDER_SCALE);
    this.events.on(Phaser.Scenes.Events.PRE_RENDER, () => {
      for (const o of this.children.list) {
        const so = o as Phaser.GameObjects.GameObject & { scrollFactorX?: number };
        so.cameraFilter = so.scrollFactorX === 0 ? cam.id : hudCam.id;
      }
    });
    this.input.addPointer(1);
    let pinch: { dist: number; zoom: number } | null = null;
    const pointers = () => [this.input.pointer1, this.input.pointer2].filter((p) => p.isDown);
    this.input.on('pointermove', (p: Phaser.Input.Pointer) => {
      if (!p.isDown || document.querySelector('.name-dialog')) return;
      const down = pointers();
      if (down.length === 2) {
        const d = Phaser.Math.Distance.BetweenPoints(down[0].position, down[1].position);
        if (!pinch) pinch = { dist: Math.max(d, 1), zoom: cam.zoom / RENDER_SCALE };
        this.setZoom((pinch.zoom * d) / pinch.dist);
        this.lastPinch = this.time.now;
        return;
      }
      if (pinch) return; // one finger lifted mid-pinch: wait for a fresh press
      cam.scrollX -= (p.position.x - p.prevPosition.x) / cam.zoom;
      cam.scrollY -= (p.position.y - p.prevPosition.y) / cam.zoom;
    });
    this.input.on('pointerup', () => {
      if (pointers().length === 0) pinch = null;
    });
    // A cancelled touch (system gesture, call) can skip pointerup: a fresh single press ends the pinch.
    this.input.on('pointerdown', () => {
      if (pointers().length < 2) pinch = null;
    });
    this.input.on('wheel', (_p: unknown, _o: unknown, _dx: number, dy: number) => this.setZoom((cam.zoom / RENDER_SCALE) * (dy > 0 ? 0.9 : 1.1)));
  }

  /** `z` is the player's zoom (1 = the default view). */
  private setZoom(z: number) {
    this.cameras.main.setZoom(Phaser.Math.Clamp(z, ZOOM_MIN, ZOOM_MAX) * RENDER_SCALE);
  }

  /** Canvas pixels to page pixels. */
  private toPage(x: number, y: number) {
    const scale = this.scale.displayScale;
    const bounds = this.game.canvas.getBoundingClientRect();
    return { x: bounds.left + x / scale.x, y: bounds.top + y / scale.y };
  }

  private text(x: number, y: number, s: string, size: number) {
    return this.add.text(x, y, s, { fontFamily: 'system-ui, sans-serif', fontSize: `${size}px`, color: '#5a3a28', align: 'center' }).setOrigin(0.5).setResolution(RENDER_SCALE);
  }

  private toScreen = (x: number, y: number) => {
    const p = project({ x, y, z: 0 }, YARD.target, PX);
    return { x: BG_CENTER.x + p.x, y: BG_CENTER.y + p.y };
  };

  /** Cats past the gate stand in front of the front fence; everyone else is behind it. */
  private catDepth = (wx: number, _wy: number, sy: number) => (wx >= this.layout.outsideX ? FRONT_DEPTH + 10 + sy : sy);

  private addItem(key: string, x: number, y: number) {
    const p = this.toScreen(x, y);
    const o = project({ x: 0, y: 0, z: 0 }, ITEM.target, ITEM_PX_PER_UNIT);
    return this.add.image(p.x, p.y, key)
      .setOrigin(0.5 + o.x / ITEM.size, 0.5 + o.y / ITEM.size)
      .setScale(PX / ITEM_PX_PER_UNIT)
      .setDepth(p.y);
  }

  /** Background, bowls and camera bounds for the current yard size. */
  private applyLayout() {
    const prevLayout = this.layout;
    const prev = prevLayout?.variant;
    this.layout = yardLayout(this.state?.expansion?.steps ?? { left: 0, right: 0 });
    // Bed spot indices can shift when the yard grows: every resident keeps the same spot on the ground.
    if (prevLayout && prev !== this.layout.variant) {
      for (const [slug, i] of [...this.homeOf]) {
        const at = prevLayout.bedSpots[i];
        const j = at ? this.layout.bedSpots.findIndex((b) => b.x === at.x && b.y === at.y) : -1;
        if (j >= 0) this.homeOf.set(slug, j);
        else this.homeOf.delete(slug);
      }
    }
    this.showVariant(this.layout.variant, prev);
    this.layout.bowls.forEach((b, i) => {
      if (!this.bowls[i]) this.bowls[i] = this.addItem('bowl_empty', b.bowl.x, b.bowl.y);
    });
    const left = BG_CENTER.x + this.layout.minRight * PX - 12;
    const right = BG_CENTER.x + this.layout.maxRight * PX + 12;
    const width = Math.max(W, right - left);
    const x0 = right - left < W ? (left + right) / 2 - W / 2 : left;
    this.cameras.main.setBounds(x0, 0, width, H);
  }

  /** Swaps the yard textures, loading them first if needed, and frees the old ones. */
  private showVariant(v: string, prev?: string) {
    const apply = () => {
      if (this.layout.variant !== v) return; // a newer layout won meanwhile
      this.bg.setTexture(`yard_${v}`);
      this.front.setTexture(`front_${v}`);
      if (prev && prev !== v) {
        for (const k of [`yard_${prev}`, `front_${prev}`]) if (this.textures.exists(k)) this.textures.remove(k);
      }
    };
    if (this.textures.exists(`yard_${v}`) && this.textures.exists(`front_${v}`)) return apply();
    this.load.image(`yard_${v}`, `assets/yard/yard_${v}.webp`);
    this.load.image(`front_${v}`, `assets/yard/front_${v}.webp`);
    this.load.once('complete', apply);
    this.load.start();
  }

  private async refresh() {
    const before = this.state?.expansion;
    this.state = await this.api.state();
    this.goldText.setText(String(this.state.wallet.gold));
    const e = this.state.expansion;
    if (e && (!before || before.steps.left !== e.steps.left || before.steps.right !== e.steps.right)) this.applyLayout();
    this.leaveWarning.update(this.state.leave_warning);
    if (this.state.cats.some((c) => c.status === 'bonded')) void this.leaveWarning.askOnce();
    this.drawTray();
    this.drawToys();
    this.drawBeds();
    this.drawGifts();
    // Serialise syncs so a slow atlas load never acts on older state.
    // A sleeping cat whose bed moved or went away wakes up soon instead of floating where it was.
    for (const r of this.residents.values()) {
      if (!r.inBed || r.busy || r.dead) continue;
      const pose = this.bedPose(r.slug);
      if (!pose || Math.abs(pose.at.x - r.actor.wx) > 0.05 || Math.abs(pose.at.y - r.actor.wy) > 0.05) {
        r.timer?.remove();
        this.scheduleIdle(r, 300);
      }
    }
    this.residentSync = this.residentSync.then(() => this.syncResidents()).catch(() => undefined);
    await this.residentSync;
    this.dressResidents();
  }

  private catName(slug: string) {
    const own = this.state.cats.find((c) => c.cat === slug)?.name;
    return own ?? this.state.catalog.cats.find((c) => c.slug === slug)?.name ?? slug;
  }

  private catRarity(slug: string) {
    return this.state.catalog.cats.find((c) => c.slug === slug)?.rarity ?? 'common';
  }

  private bonding(slug: string) {
    const b = this.state.cats.find((c) => c.cat === slug)?.bonding ?? 0;
    return Math.round(b * 10) / 10;
  }

  private isBonded(slug: string) {
    return this.state.cats.some((c) => c.cat === slug && c.status === 'bonded');
  }

  /** Calls `fn` on a real tap (not the end of a drag across the yard). */
  private onTap(o: Phaser.GameObjects.GameObject, fn: () => void) {
    (o as Phaser.GameObjects.Sprite).setInteractive({ useHandCursor: true });
    o.on('pointerup', (p: Phaser.Input.Pointer) => {
      if (p.getDistance() < TAP_SLOP && this.time.now - this.lastPinch > 300) fn();
    });
  }

  // ---------- beds (1 bed = 1 cat)

  /** Each bonded cat gets a bed spot; its bed is drawn there. Free beds fill the next spots. */
  private drawBeds() {
    const bonded = this.state.cats.filter((c) => c.status === 'bonded');
    for (const slug of [...this.homeOf.keys()]) if (!bonded.some((c) => c.cat === slug)) this.homeOf.delete(slug);
    const spots = this.layout.bedSpots;
    for (const c of bonded) {
      if (this.homeOf.has(c.cat)) continue;
      const taken = new Set(this.homeOf.values());
      const free = spots.findIndex((_, i) => !taken.has(i));
      this.homeOf.set(c.cat, free >= 0 ? free : this.homeOf.size % spots.length);
    }
    for (const img of this.bedImages) img.destroy();
    this.bedImages = [];
    const used = new Set<number>();
    for (const c of bonded) {
      const i = this.homeOf.get(c.cat)!;
      used.add(i);
      if (c.bed) {
        this.bedImages.push(this.addBed(c.bed, spots[i]));
        if (BED_SLEEP[c.bed]?.front) {
          // Drawn just above a cat lying in the bed, so the bed's rim hides its lower body.
          const front = this.addItem(`${c.bed}_front`, spots[i].x, spots[i].y).setScale((PX / ITEM_PX_PER_UNIT) * BED_SCALE);
          this.bedImages.push(front.setDepth(this.toScreen(spots[i].x, spots[i].y).y + 1));
        }
      }
    }
    // Empty opened spots show the best free beds; the rest wait in the inventory.
    const freeBeds = this.state.inventory.filter((i) => BEDS.includes(i.item))
      .sort((a, b) => BEDS.indexOf(b.item) - BEDS.indexOf(a.item))
      .flatMap((i) => Array<string>(i.count).fill(i.item))
      .slice(0, Math.max(0, this.state.expansion.bed_spots - bonded.length));
    let k = 0;
    for (const slug of freeBeds) {
      while (k < spots.length && used.has(k)) k++;
      if (k >= spots.length) break;
      this.bedImages.push(this.addBed(slug, spots[k++]));
    }
  }

  private addBed(slug: string, at: Pt) {
    return this.addItem(slug, at.x, at.y).setScale((PX / ITEM_PX_PER_UNIT) * BED_SCALE).setDepth(this.toScreen(at.x, at.y).y - 30);
  }

  // ---------- morning gift (once a day each resident leaves a present by its bed)

  private drawGifts() {
    const waiting = (this.state.gifts_waiting ?? 0) > 0 && !this.claiming;
    const bonded = this.state.cats.filter((c) => c.status === 'bonded').map((c) => c.cat);
    for (const [slug, img] of this.giftImages) {
      if (!waiting || !bonded.includes(slug)) {
        img.destroy();
        this.giftImages.delete(slug);
      }
    }
    if (!waiting) return;
    for (const slug of bonded) {
      if (this.giftImages.has(slug)) continue;
      const home = this.homeFor(slug);
      const at = { x: home.x + 0.95, y: home.y - 0.75 }; // in front of the (big) bed, clear of the cat
      const img = this.addItem('pickup_gift', at.x, at.y).setScale((PX / ITEM_PX_PER_UNIT) * 1.3);
      img.setDepth(this.toScreen(at.x, at.y).y + 5);
      this.tweens.add({ targets: img, y: img.y - 4, yoyo: true, repeat: -1, duration: 700, ease: 'Sine.inOut' });
      this.onTap(img, () => void this.claimGifts());
      this.giftImages.set(slug, img);
    }
    if (this.giftImages.size && !this.visitors.size) this.hint.setText('Your cats left you presents!\nTap a gift box to open it.');
  }

  private async claimGifts() {
    if (this.claiming) return;
    this.claiming = true;
    sfx.tap();
    try {
      const res = await this.api.claimGifts();
      let total = 0;
      for (const g of res.gifts) {
        total += g.gold;
        const img = this.giftImages.get(g.cat);
        const x = img?.x ?? W / 2;
        const y = img?.y ?? 300;
        const label = g.food ? `+${g.gold} 🪙  +${g.food_count} food` : `+${g.gold} 🪙`;
        this.floatText(x, y - 20, label, '#b7791f');
      }
      for (const img of this.giftImages.values()) img.destroy();
      this.giftImages.clear();
      sfx.chime();
      sfx.coin();
      this.hint.setText(`Gifts from your cats: +${total} gold!`);
    } catch (e) {
      this.hint.setText((e as Error).message);
    } finally {
      await this.refresh().catch(() => undefined);
      this.claiming = false;
      this.drawGifts();
    }
    const double = this.state.ads?.gift_double;
    if (double && double.left > 0 && double.gold > 0) {
      this.time.delayedCall(900, async () => {
        if (await offerAd('Double the gifts?', `Watch a short video and get the ${double.gold} gold once more.`, `▶ +${double.gold} 🪙`)) {
          this.hint.setText(await this.watchAd('gift_double'));
        }
      });
    }
  }

  /** Plays one opt-in rewarded video; returns a line for the player. */
  private async watchAd(placement: 'gold' | 'gift_double' | 'token' | 'visit_double', visitId?: number): Promise<string> {
    sfx.tap();
    try {
      const res = await watchAd(this.api, placement, visitId);
      if (typeof res === 'string') return res;
      if (res.status === 'granted') sfx.coin();
      return rewardText(res);
    } catch (e) {
      return (e as Error).message;
    } finally {
      await this.refresh().catch(() => undefined);
    }
  }

  private floatText(x: number, y: number, s: string, color: string) {
    const t = this.text(x, y, s, 16).setColor(color).setDepth(4700).setStroke('#fff8ec', 4);
    this.tweens.add({ targets: t, y: y - 50, alpha: { from: 1, to: 0 }, delay: 300, duration: 1800, ease: 'Sine.out', onComplete: () => t.destroy() });
  }

  private homeFor(slug: string): Pt {
    const i = this.homeOf.get(slug);
    return i !== undefined ? this.layout.bedSpots[i] : this.layout.wander[0];
  }

  /** Where (and how high) a resident lies in its bed; null when it has no bed. */
  private bedPose(slug: string): { at: Pt; lift: number } | null {
    const bed = this.state.cats.find((c) => c.cat === slug)?.bed;
    const cfg = bed ? BED_SLEEP[bed] : undefined;
    if (!cfg) return null;
    const home = this.homeFor(slug);
    const at = { x: home.x + (cfg.spot?.x ?? 0), y: home.y + (cfg.spot?.y ?? 0) };
    return { at, lift: cfg.z * (Math.sqrt(3) / 2) * PX * BED_SCALE };
  }

  /** Walk to the bed, hop in, curl up and sleep with little z's rising. */
  private async enterBed(r: Resident) {
    const pose = this.bedPose(r.slug);
    const home = this.homeFor(r.slug);
    if (!pose) {
      await r.actor.walk([home], 0.45, 'walk_lazy');
      if (!r.dead) await r.actor.once('lie_down', 'S');
      if (!r.dead) r.actor.play('sleep', 'S');
      return;
    }
    await r.actor.walk([{ x: pose.at.x + BED_APPROACH.x, y: pose.at.y + BED_APPROACH.y }], 0.45, 'walk_lazy');
    if (r.dead) return;
    r.actor.play('trot', 'W', true);
    await r.actor.hop(pose.at, pose.lift);
    if (r.dead) return;
    r.inBed = true;
    await r.actor.once('lie_down', 'S');
    if (r.dead) return;
    r.actor.play('sleep', 'S');
    this.startZ(r);
  }

  /** Wake up, stretch and hop out to the front of the bed. */
  private async leaveBed(r: Resident) {
    this.stopZ(r);
    if (!r.inBed) return;
    await r.actor.once('stretch', 'S');
    if (r.dead) return;
    r.actor.play('trot', 'S');
    await r.actor.hop({ x: r.actor.wx + BED_APPROACH.x, y: r.actor.wy + BED_APPROACH.y }, 0);
    if (r.dead) return;
    r.actor.place(r.actor.wx, r.actor.wy, 0); // never left half-lifted by a stopped hop
    r.inBed = false;
  }

  private startZ(r: Resident) {
    this.stopZ(r);
    let n = 0;
    r.zz = this.time.addEvent({
      delay: 1100,
      loop: true,
      callback: () => {
        if (r.dead || !r.actor.sprite.active) return this.stopZ(r);
        const s = r.actor.sprite;
        const z = this.text(s.x + 8, s.y - 28, 'z', 12 + (n++ % 3) * 4).setColor('#7d8fb3').setDepth(4700).setAlpha(0);
        z.setStroke('#fff8ec', 3);
        this.tweens.add({
          targets: z,
          x: z.x + Phaser.Math.Between(14, 26),
          y: z.y - Phaser.Math.Between(34, 48),
          alpha: { from: 0.95, to: 0 },
          duration: 1900,
          ease: 'Sine.out',
          onComplete: () => z.destroy(),
        });
      },
    });
  }

  private stopZ(r: Resident) {
    r.zz?.remove();
    r.zz = null;
  }

  // ---------- residents (bonded cats that live in the yard)

  private async syncResidents() {
    const bonded = this.state.cats.filter((c) => c.status === 'bonded').map((c) => c.cat);
    for (const [slug, r] of this.residents) {
      if (!bonded.includes(slug)) {
        this.residents.delete(slug);
        void this.walkAway(r);
      }
    }
    for (const slug of bonded) {
      if (this.residents.has(slug)) continue;
      // A visitor that just bonded moves in by itself when it is done eating.
      if (this.visitorOf(slug)) continue;
      let meta;
      try {
        meta = await loadCat(this, slug);
      } catch {
        continue; // art not in this build
      }
      if (!this.sys.isActive() || this.residents.has(slug) || this.visitorOf(slug)) continue;
      if (!this.isBonded(slug)) continue; // left meanwhile
      const home = this.homeFor(slug);
      const actor = new CatActor(this, slug, meta, this.toScreen, PX, home.x, home.y);
      actor.play('sleep', 'S');
      const r = this.addResident(slug, actor);
      const pose = this.bedPose(slug);
      if (pose) {
        actor.place(pose.at.x, pose.at.y, pose.lift);
        r.inBed = true;
        this.startZ(r);
      }
    }
  }

  /** Residents wear what the server says they wear. */
  private dressResidents() {
    if (!this.acc) return;
    for (const r of this.residents.values()) {
      if (r.dead) continue;
      const c = this.state.cats.find((x) => x.cat === r.slug);
      r.actor.dress({ head: c?.head ?? null, neck: c?.neck ?? null }, this.acc);
    }
  }

  private openDressFor(slug: string) {
    const catalog = this.state.catalog.items.filter((i) => i.type === 'accessory' || i.type === 'clothing' || i.type === 'bed');
    openDress(
      () => {
        const c = this.state.cats.find((x) => x.cat === slug);
        return {
          name: this.catName(slug),
          worn: { head: c?.head ?? null, neck: c?.neck ?? null, bed: c?.bed ?? null },
          owned: Object.fromEntries(this.state.inventory.map((i) => [i.item, i.count])),
          names: Object.fromEntries(catalog.map((i) => [i.slug, i.name])),
          types: Object.fromEntries(catalog.map((i) => [i.slug, i.type])),
        };
      },
      async (slot: Slot | 'bed', item: string | null) => {
        try {
          await this.api.updateCat(slug, { [slot]: item });
          await this.refresh();
          if (item) sfx.chime();
          return null;
        } catch (e) {
          return (e as Error).message;
        }
      },
      () => this.openShop(),
    );
  }

  private addResident(slug: string, actor: CatActor) {
    actor.depthOf = this.catDepth;
    actor.onMove = null;
    actor.layout();
    const r: Resident = { slug, actor, home: this.homeFor(slug), timer: null, busy: false, dead: false, inBed: false, zz: null };
    this.onTap(actor.sprite, () => this.showCard(slug, r));
    this.residents.set(slug, r);
    this.scheduleIdle(r);
    return r;
  }

  /** A cat that no longer lives here (let go, or left after missed days) walks out of the gate. */
  private async walkAway(r: Resident) {
    this.stopZ(r);
    r.dead = true;
    r.actor.place(r.actor.wx, r.actor.wy, 0);
    r.inBed = false;
    r.timer?.remove();
    r.timer = null;
    const path = [...this.layout.bowls[0].path].reverse();
    await r.actor.walk(path.slice(-2), 1.1, 'trot');
    r.actor.destroy();
  }

  private dropResident(r: Resident) {
    this.stopZ(r);
    r.dead = true;
    r.timer?.remove();
    r.timer = null;
    r.actor.destroy();
  }

  /** Residents live their own life: nap in their bed, wash, stretch, stroll, play with toys. */
  private scheduleIdle(r: Resident, delay = Phaser.Math.Between(6000, 14000)) {
    r.timer = this.time.delayedCall(delay, () => void this.idle(r));
  }

  private async idle(r: Resident) {
    r.timer = null;
    if (r.dead || r.busy) return;
    r.busy = true;
    r.home = this.homeFor(r.slug);
    const toys = [...this.toys.values()];
    const actions = IDLE_ACTIONS.filter(([a]) => a !== 'play' || toys.length > 0);
    const total = actions.reduce((n, [, w]) => n + w, 0);
    let roll = Math.random() * total;
    const action = actions.find(([, w]) => (roll -= w) < 0)?.[0] ?? 'sleep';
    let next = Phaser.Math.Between(6000, 14000);
    try {
      // A cat that moved to another bed spot, or does anything but sleep, gets out of bed first.
      const pose = this.bedPose(r.slug);
      const moved = !pose || Math.abs(pose.at.x - r.actor.wx) > 0.05 || Math.abs(pose.at.y - r.actor.wy) > 0.05;
      if (r.inBed && (action !== 'sleep' || moved)) await this.leaveBed(r);
      if (r.dead) return;
      if (action === 'sleep' && r.inBed) {
        next = Phaser.Math.Between(15000, 30000); // keeps sleeping
      } else if (action === 'walk') {
        const to = this.layout.wander[Math.floor(Math.random() * this.layout.wander.length)];
        await r.actor.walk([to], 0.45, 'walk_lazy');
        if (!r.dead) r.actor.play('sit_idle', 'S');
      } else if (action === 'play') {
        const toy = toys[Math.floor(Math.random() * toys.length)];
        await r.actor.walk([{ x: toy.spot.x + 0.45, y: toy.spot.y + 0.1 }], 0.7, 'trot');
        if (!r.dead) await r.actor.once('bat_toy', 'W');
        if (!r.dead) await r.actor.once('pounce', 'W');
        if (!r.dead) await r.actor.once('bat_toy', 'W');
        if (!r.dead) r.actor.play('sit_idle', 'S');
      } else if (action === 'sleep') {
        await this.enterBed(r); // back to its own bed
        next = Phaser.Math.Between(15000, 30000);
      } else if (action === 'stretch' || action === 'look_around') {
        await r.actor.once(action, 'S');
        if (!r.dead) r.actor.play('sit_idle', 'S');
      } else {
        r.actor.play(action, 'S');
      }
    } finally {
      r.busy = false;
    }
    if (!r.dead) this.scheduleIdle(r, next);
  }

  // ---------- cat card and petting

  private frameDrawer(slug: string) {
    const tex = this.textures.get(slug);
    const meta = (tex.customData as { meta?: { porchlings?: CatMeta } }).meta?.porchlings;
    const c = this.state.cats.find((x) => x.cat === slug && x.status === 'bonded');
    const acc = this.acc;
    const body = acc?.cats[slug] ?? 'standard';
    const worn = acc && meta ? [c?.neck, c?.head].filter((x): x is string => !!x && !!acc.items[x]?.[body]) : [];
    return (ctx: CanvasRenderingContext2D, i: number, size: number) => {
      const f = tex.get(`${CARD_ANIM}_S_${String(i).padStart(2, '0')}`);
      ctx.imageSmoothingQuality = 'high';
      // Trimmed frames keep their place inside the full cell.
      const s = size / f.realWidth;
      ctx.drawImage(f.source.image as CanvasImageSource, f.cutX, f.cutY, f.cutWidth, f.cutHeight, f.x * s, f.y * s, f.cutWidth * s, f.cutHeight * s);
      const anchor = meta?.anims[CARD_ANIM]?.dirs?.S?.head_anchor[i];
      if (!anchor || !acc || !meta) return;
      const k = size / meta.cell;
      for (const item of worn) {
        const key = accKey(item, body, 'S');
        if (!this.textures.exists(key)) continue;
        const rest = acc.items[item][body].S;
        const p = placeOnFrame(anchor, rest, meta.cell, false, acc.cell);
        const ka = size / acc.cell;
        ctx.save();
        ctx.translate(p.x * k, p.y * k);
        ctx.rotate(p.rotation);
        ctx.drawImage(this.textures.get(key).getSourceImage() as CanvasImageSource, -rest.x * ka, -rest.y * ka, size, size);
        ctx.restore();
      }
    };
  }

  private showCard(slug: string, residentArg?: Resident) {
    // A visitor that just moved in still carries its visitor tap handler: look the resident up by name.
    // Whether it lives here comes from the state, not from which tap handler fired.
    const resident = residentArg ?? this.residents.get(slug) ?? this.isBonded(slug);
    sfx.tap();
    const rarity = this.catRarity(slug);
    const meta = (this.textures.get(slug).customData as { meta?: { porchlings?: { anims: Record<string, { frames: number; fps: number }> } } }).meta?.porchlings;
    const anim = meta?.anims[CARD_ANIM] ?? { frames: 1, fps: 8 };
    const visitor = this.visitorOf(slug);
    if (visitor && visitor.visit.status === 'arrived') {
      this.selected = visitor.visit.id; // the food tray now feeds this cat
      this.drawTray();
    }
    openCatCard(
      {
        name: this.catName(slug),
        rarity: rarityLabel(rarity),
        color: rarityColor(rarity),
        bonding: this.bonding(slug),
        drawFrame: this.frameDrawer(slug),
        frames: anim.frames,
        fps: anim.fps,
        resident: !!resident,
      },
      {
        onPet: () => void this.pet(slug),
        onRename: resident ? () => void this.rename(slug) : undefined,
        onDress: resident && this.acc ? () => this.openDressFor(slug) : undefined,
        onRelease: resident
          ? async () => {
              try {
                await this.api.release(slug);
                await this.refresh();
                this.hint.setText(`${this.catName(slug)} went off on new adventures.`);
                return null;
              } catch (e) {
                return (e as Error).message;
              }
            }
          : undefined,
      },
    );
  }

  /** Petting: the cat purrs and hearts float up. */
  private async pet(slug: string) {
    const r = this.residents.get(slug);
    const v = this.visitorOf(slug);
    const actor = r?.actor ?? v?.actor;
    if (!actor) return;
    this.hearts(actor.sprite.x, actor.sprite.y - 40);
    sfx.purr(2.2);
    sfx.heart();
    if (r && !this.pettedToday.has(slug)) {
      // Once a day petting a resident wins back a little bonding (server decides).
      this.api.pet(slug).then((res) => {
        this.pettedToday.add(slug);
        if (res.gained > 0) {
          this.floatText(actor.sprite.x, actor.sprite.y - 70, `+${res.gained} ♥`, '#d9576b');
          const c = this.state.cats.find((x) => x.cat === slug);
          if (c) c.bonding = res.bonding;
        }
      }).catch(() => undefined);
    }
    if (r && !r.busy) {
      r.busy = true;
      r.timer?.remove();
      actor.play('purr', 'S');
      await new Promise((res) => this.time.delayedCall(2400, res));
      r.busy = false;
      if (!r.dead) {
        actor.play(r.inBed ? 'sleep' : 'sit_idle', 'S');
        this.scheduleIdle(r);
      }
    } else if (v && !v.busy) {
      actor.play('purr', 'S');
      await new Promise((res) => this.time.delayedCall(2400, res));
      if (!v.busy && !v.leaving) actor.play('sit_idle', 'S');
    }
  }

  private hearts(x: number, y: number) {
    for (let i = 0; i < 5; i++) {
      const h = this.text(x + Phaser.Math.Between(-18, 18), y, '❤', Phaser.Math.Between(14, 22)).setColor('#e85d75').setDepth(4700).setAlpha(0);
      this.tweens.add({
        targets: h,
        y: y - Phaser.Math.Between(40, 70),
        x: h.x + Phaser.Math.Between(-12, 12),
        alpha: { from: 1, to: 0 },
        delay: i * 180,
        duration: 1100,
        ease: 'Sine.out',
        onComplete: () => h.destroy(),
      });
    }
  }

  // ---------- toys and shop

  /** Toys placed in the yard (they raise the odds of rarer visitors on the server). */
  private drawToys() {
    const slots = this.state.yard.filter((y) => TOYS.includes(y.item));
    for (const [id, t] of this.toys) {
      if (!slots.some((s) => s.id === id)) {
        t.img.destroy();
        this.toys.delete(id);
      }
    }
    for (const slot of slots) {
      if (this.toys.has(slot.id)) continue;
      const spot = spotForTile(slot);
      if (spot) this.toys.set(slot.id, { img: this.addItem(slot.item, spot.x, spot.y).setScale((PX / ITEM_PX_PER_UNIT) * 0.8), spot });
    }
  }

  private openShop() {
    sfx.tap();
    const attempt = async (fn: () => Promise<unknown>) => {
      try {
        await fn();
        await this.refresh();
        sfx.coin();
        return null;
      } catch (e) {
        await this.refresh().catch(() => undefined);
        return (e as Error).message;
      }
    };
    openShop({
      state: () => this.state,
      onBuy: (slug, quantity) => attempt(async () => {
        if (!TOYS.includes(slug)) return this.api.buy(slug, quantity);
        await this.refresh();
        const tile = freeTile(this.state.yard.filter((y) => TOYS.includes(y.item)));
        if (!tile) throw new Error('The yard has no room for another toy.');
        // A toy bought earlier whose placing failed is placed, not bought again.
        const owned = this.state.inventory.find((i) => i.item === slug)?.count ?? 0;
        if (owned === 0) await this.api.buy(slug, 1);
        await this.api.place(slug, tile.x, tile.y);
      }),
      onWatchGold: () => this.watchAd('gold'),
      onExpand: (side) => attempt(async () => {
        await this.api.expand(side);
        this.hint.setText(side === 'left' ? 'A new bowl! One more cat can visit at once.' : 'A new bed spot with a Cozy box!\nAnother cat can move in now.');
      }),
    });
  }

  private drawShopButton() {
    return this.pillButton(W - 70, 'Shop', 'toy_yarn', 41, () => this.openShop());
  }

  private drawCraftButton() {
    return this.pillButton(W / 2, 'Make', 'icon:hat_beanie', 38, () => {
      sfx.tap();
      openCraft(this.api, () => void this.refresh(), {
        left: () => this.state.ads?.token.left ?? 0,
        daily: () => this.state.ads?.token.daily ?? 0,
        watch: () => this.watchAd('token'),
      });
    });
  }

  private drawAlbumButton() {
    return this.pillButton(70, 'Album', 'album_icon', 58, () => {
      sfx.tap();
      openAlbum(() => this.api.album());
    });
  }

  private pillButton(x: number, text: string, iconKey: string, iconWidth: number, onClick: () => void) {
    const g = this.add.graphics();
    g.fillStyle(0xc46f48, 1).fillRoundedRect(-52, -17, 104, 38, 19);
    g.fillStyle(0xf0a072, 1).fillRoundedRect(-52, -20, 104, 38, 19);
    g.fillStyle(0xffffff, 0.25).fillRoundedRect(-44, -17, 88, 12, 6);
    const icon = this.add.image(-30, -2, iconKey);
    icon.setScale(iconWidth / icon.width); // game px, whatever the size of the picture
    const label = this.add.text(10, -1, text, { fontFamily: 'system-ui, sans-serif', fontSize: '17px', fontStyle: 'bold', color: '#ffffff' }).setOrigin(0.5).setResolution(RENDER_SCALE);
    label.setShadow(0, 1, '#a85a36', 2);
    const btn = this.add.container(x, TRAY_BUTTONS_Y, [g, icon, label]).setSize(104, 40).setInteractive({ useHandCursor: true });
    btn.on('pointerdown', () => this.tweens.add({ targets: btn, scale: 0.93, yoyo: true, duration: 80 }));
    btn.on('pointerup', (p: Phaser.Input.Pointer) => {
      if (p.getDistance() < TAP_SLOP && this.time.now - this.lastPinch > 300) onClick();
    });
    return btn;
  }

  // ---------- visitors

  private visitorOf(slug: string) {
    return [...this.visitors.values()].find((v) => v.visit.cat === slug);
  }

  private hungry() {
    return [...this.visitors.values()].filter((v) => v.visit.status === 'arrived' && !v.leaving);
  }

  private selectedVisitor(): Visitor | null {
    const sel = this.selected !== null ? this.visitors.get(this.selected) : undefined;
    if (sel && sel.visit.status === 'arrived' && !sel.leaving) return sel;
    const next = this.hungry().find((v) => !v.busy);
    this.selected = next ? next.visit.id : null;
    return next ?? null;
  }

  private drawTray() {
    this.tray.removeAll(true);
    const target = this.selectedVisitor();
    const waiting = !!target && !target.busy;
    // Owner 2026-12-19: Album/Make/Shop float on their own row; the food card below has room to breathe.
    const panel = this.add.graphics();
    panel.fillStyle(0xe0c9a6, 0.6).fillRoundedRect(14, FOOD_CARD.top + 3, W - 28, FOOD_CARD.h, 20);
    panel.fillStyle(0xfff8ec, 0.96).fillRoundedRect(12, FOOD_CARD.top, W - 24, FOOD_CARD.h, 20);
    panel.lineStyle(2, 0xe0c9a6, 1).strokeRoundedRect(12, FOOD_CARD.top, W - 24, FOOD_CARD.h, 20);
    this.tray.add(panel);
    const owned = FOODS.map((slug) => ({ slug, count: this.state.inventory.find((i) => i.item === slug)?.count ?? 0 }));
    owned.forEach(({ slug, count }, i) => {
      const x = 50 + i * 72;
      const btn = this.add.image(x, FOOD_CARD.top + 30, slug).setScale(0.3).setAlpha(count > 0 ? 1 : 0.35);
      const label = this.text(x, FOOD_CARD.top + 78, `×${count}`, 15);
      if (waiting && count > 0) btn.setInteractive({ useHandCursor: true }).on('pointerdown', () => void this.feed(slug));
      this.tray.add([btn, label]);
    });
    this.tray.add([this.drawAlbumButton(), this.drawCraftButton(), this.drawShopButton()]);
    if (waiting && target) {
      const name = this.catName(target.visit.cat);
      const many = this.hungry().length > 1;
      this.hint.setText(`${name} is hungry (♥ ${this.bonding(target.visit.cat)}/${BOND_MAX}).\n${many ? 'Pick a food, or tap the other cat.' : 'Pick a food below.'}`);
    }
    for (const v of this.visitors.values()) this.drawRing(v);
    if (waiting && owned.every((o) => o.count === 0)) this.hint.setText('Out of food!\nBuy more in the Shop.');
  }

  /** A soft ring under a visitor in its rarity colour; the cat the tray feeds gets a stronger one. */
  private drawRing(v: Visitor) {
    if (!v.ring.active) return;
    const chosen = this.hungry().length > 1 && this.selected === v.visit.id;
    const color = Phaser.Display.Color.HexStringToColor(rarityColor(v.visit.rarity)).color;
    v.ring.clear();
    v.ring.lineStyle(chosen ? 4 : 3, color, chosen ? 1 : 0.75).strokeEllipse(0, 0, 58, 24);
    if (chosen) v.ring.lineStyle(2, 0xffffff, 0.9).strokeEllipse(0, 0, 66, 28);
  }

  private async tick() {
    if (this.ticking || !this.state) return;
    this.ticking = true;
    try {
      const { visits } = await this.api.tick();
      const ids = new Set(visits.map((v) => v.id));
      for (const v of visits) {
        if (!this.visitors.has(v.id) && !this.arriving.has(v.id) && !this.departed.has(v.id)) void this.showVisitor(v, false);
      }
      for (const v of this.visitors.values()) {
        // Ignored for too long: the server let it go, so it walks away.
        if (!ids.has(v.visit.id) && v.visit.status === 'arrived' && !v.busy && !v.leaving) void this.leave(v);
      }
    } catch (e) {
      if (!(e instanceof ApiError) || e.code === 'offline') this.hint.setText('Connection lost…');
    } finally {
      this.ticking = false;
    }
  }

  private bowlOf(visit: Visit) {
    return this.layout.bowls[visit.bowl ?? 0] ?? this.layout.bowls[0];
  }

  private async showVisitor(visit: Visit, atBowl: boolean) {
    this.arriving.add(visit.id);
    let meta;
    try {
      meta = await loadCat(this, visit.cat);
    } catch {
      this.hint.setText(`Art for ${visit.cat} is not in this build yet.`);
      this.arriving.delete(visit.id);
      return;
    }
    const bowl = this.bowlOf(visit);
    const start = atBowl ? bowl.eat : bowl.path[0];
    const actor = new CatActor(this, visit.cat, meta, this.toScreen, PX, start.x, start.y);
    actor.depthOf = this.catDepth;
    const ring = this.add.graphics();
    actor.onMove = () => ring.setPosition(actor.sprite.x, actor.sprite.y).setDepth(actor.sprite.depth - 1);
    actor.layout();
    const v: Visitor = { visit, actor, ring, busy: true, coin: null, collecting: false, leaving: false };
    this.visitors.set(visit.id, v);
    this.arriving.delete(visit.id);
    this.drawRing(v);
    this.onTap(actor.sprite, () => this.showCard(visit.cat));
    if (visit.rarity !== 'common') this.tweens.add({ targets: ring, scale: 1.25, yoyo: true, repeat: 3, duration: 300, ease: 'Sine.inOut' });

    const name = this.catName(visit.cat);
    if (!atBowl) {
      this.hint.setText(`${name} is coming!`);
      sfx.meow(Phaser.Math.FloatBetween(0.9, 1.25));
      await actor.walk(bowl.path.slice(1, 2));
      await actor.once('look_around', 'W');
      await actor.walk(bowl.path.slice(2));
    }
    v.busy = false;
    actor.play('sit_idle', 'S');
    if (visit.status === 'fed') this.dropCoin(v);
    this.drawTray();
  }

  private async feed(food: string) {
    const v = this.selectedVisitor();
    if (!v || v.busy) return;
    sfx.tap();
    v.busy = true;
    this.selected = null;
    this.drawTray();
    let fed = false;
    let timedOut = false;
    const bowlImg = this.bowls[v.visit.bowl ?? 0];
    try {
      const { visit } = await this.api.feed(v.visit.id, food);
      v.visit = visit;
      fed = true;
      bowlImg?.setTexture(food);
      await this.refresh();
      v.actor.play('eat', 'S');
      sfx.crunch(7);
      this.hint.setText('Nom nom…');
      await new Promise((r) => this.time.delayedCall(2400, r));
      await v.actor.once('coin_drop', 'S');
      const change = visit.bonding_change ?? 0;
      await v.actor.once(change > 0 ? 'happy' : change < 0 ? 'unhappy' : 'look_around', 'S');
      v.actor.play('sit_idle', 'S');
      const name = this.catName(visit.cat);
      if (this.isBonded(visit.cat)) {
        sfx.chime();
        this.hint.setText(`${name} loves you and wants to stay! Tap the coin.`);
      } else if (this.bonding(visit.cat) >= BOND_MAX) {
        this.hint.setText(`${name} wants to stay, but there is no free bed.`);
        this.askNoRoom(v);
      } else {
        if (change > 0) sfx.meow(1.2);
        this.hint.setText(change > 0 ? `♥ +${change}! Now ${this.bonding(visit.cat)}/${BOND_MAX}. Tap the coin.` : change < 0 ? 'It did not like that food… Tap the coin.' : 'Tap the coin.');
      }
    } catch (e) {
      this.hint.setText((e as Error).message);
      timedOut = e instanceof ApiError && e.code === 'visit_not_waiting';
    } finally {
      if (fed) this.dropCoin(v);
      v.busy = false;
      this.drawTray();
    }
    if (timedOut) await this.leave(v); // waited too long on the server: walk away, not stand at the bowl
  }

  /** Full bonding but no free bed: let a resident go, buy a bed, or the cat loses 1 ♥ when it leaves. */
  private askNoRoom(v: Visitor) {
    if (this.askedNoRoom.has(v.visit.id)) return;
    this.askedNoRoom.add(v.visit.id);
    const slug = v.visit.cat;
    const e = this.state.expansion;
    openNoRoom({
      name: this.catName(slug),
      hasBedRoom: e.steps.right < e.max_steps.right,
      residents: [...this.residents.keys()].map((s) => ({ slug: s, name: this.catName(s) })),
      onShop: () => this.openShop(),
      onRelease: async (resident) => {
        try {
          await this.api.release(resident, slug);
          await this.refresh();
          sfx.chime();
          this.hint.setText(`${this.catName(slug)} will move in! Tap the coin.`);
          return null;
        } catch (err) {
          return (err as Error).message;
        }
      },
    });
  }

  private dropCoin(v: Visitor) {
    const at = this.bowlOf(v.visit).coin;
    const p = this.toScreen(at.x, at.y);
    v.coin?.destroy();
    const coin = this.addItem('pickup_coin', at.x, at.y);
    coin.setScale(coin.scale * 2.2).setDepth(4000);
    this.tweens.add({ targets: coin, y: p.y - 8, yoyo: true, repeat: -1, duration: 500, ease: 'Sine.inOut' });
    this.onTap(coin, () => void this.collect(v));
    v.coin = coin;
  }

  private async collect(v: Visitor) {
    if (v.collecting || !v.coin) return;
    v.collecting = true;
    const coin = v.coin;
    try {
      const res = await this.api.collect(v.visit.id);
      v.coin = null;
      sfx.coin();
      this.goldText.setText(String(res.gold));
      const plus = this.text(coin.x, coin.y - 20, `+${res.collected}`, 20).setDepth(6000);
      this.tweens.add({ targets: plus, y: plus.y - 40, alpha: 0, duration: 900, onComplete: () => plus.destroy() });
      coin.destroy();
      if (res.double) this.offerCoinDouble(coin.x, coin.y, res.double.visit_id, res.double.gold);
      await this.refresh(); // the server settles a cat waiting for a bed on collect
      await this.leave(v);
    } catch (e) {
      this.hint.setText((e as Error).message); // coin stays: tap again
    } finally {
      v.collecting = false;
    }
  }

  /**
   * Owner idea 2026-12-19: after a rare cat's coin, a small "▶ x2" chip floats there for a few seconds.
   * No dialog and nothing to dismiss: ignoring it is the default (opt-in rewarded videos only).
   */
  private coinChip: Phaser.GameObjects.Container | null = null;

  private offerCoinDouble(x: number, y: number, visitId: number, gold: number) {
    this.coinChip?.destroy(); // one offer at a time: the newest coin
    x = Phaser.Math.Clamp(x, 50, W - 50);
    const bg = this.add.graphics();
    bg.fillStyle(0x4f8f5c, 1).fillRoundedRect(-40, -13, 80, 30, 15);
    bg.fillStyle(0x6fae7a, 1).fillRoundedRect(-40, -16, 80, 30, 15);
    const label = this.text(0, -1, `▶ +${gold} 🪙`, 15).setColor('#ffffff').setFontStyle('bold');
    const chip = this.add.container(x, y - 52, [bg, label]).setDepth(6100).setSize(84, 34).setInteractive({ useHandCursor: true });
    this.coinChip = chip;
    chip.setScale(0.6).setAlpha(0);
    this.tweens.add({ targets: chip, scale: 1, alpha: 1, duration: 220, ease: 'Back.out' });
    const remove = () => {
      if (!chip.active) return;
      this.tweens.add({ targets: chip, alpha: 0, duration: 250, onComplete: () => chip.destroy() });
    };
    const timer = this.time.delayedCall(5000, remove);
    chip.once('pointerup', async () => {
      timer.remove();
      chip.destroy();
      const msg = await this.watchAd('visit_double', visitId);
      this.hint.setText(msg);
    });
  }

  /** A visitor goes home, or moves into its bed when it has just bonded. */
  private async leave(v: Visitor) {
    if (v.leaving) return;
    v.leaving = true;
    v.busy = true;
    this.departed.add(v.visit.id);
    if (this.selected === v.visit.id) this.selected = null;
    this.bowls[v.visit.bowl ?? 0]?.setTexture('bowl_empty');
    v.ring.destroy();
    v.coin?.destroy();
    const slug = v.visit.cat;
    if (this.isBonded(slug) && !this.residents.has(slug)) {
      this.drawBeds();
      await v.actor.once('bonded', 'S');
      this.visitors.delete(v.visit.id);
      const r = this.addResident(slug, v.actor);
      r.busy = true;
      r.timer?.remove();
      await v.actor.walk([r.home], 0.6);
      r.busy = false;
      if (!r.dead) {
        v.actor.play('sit_idle', 'S');
        this.scheduleIdle(r);
      }
      this.hint.setText(`${this.catName(slug)} lives here now.\nTap it to pet it or see its card.`);
    } else {
      if (this.askedNoRoom.has(v.visit.id)) this.hint.setText(`${this.catName(slug)} went home a little sad (−1 ♥).`);
      else this.hint.setText('Bye!');
      await v.actor.walk([...this.bowlOf(v.visit).path].reverse().slice(1));
      v.actor.destroy();
      this.visitors.delete(v.visit.id);
      if (this.visitors.size === 0) this.hint.setText('Waiting for a visitor…');
    }
    await this.refresh();
  }

  // ---------- misc

  /** Test builds: point the app at another server (e.g. http://192.168.1.20:8000) and restart. */
  private async changeServer() {
    const address = await askName(serverAddress(), 'Server address', 200);
    if (!address) return;
    setServerAddress(address);
    window.location.reload();
  }

  private async rename(slug: string) {
    if (this.renaming) return;
    this.renaming = true;
    try {
      const name = await askName(this.catName(slug));
      if (!name) return;
      await this.api.updateCat(slug, { name });
      await this.refresh();
    } catch (e) {
      this.hint.setText((e as Error).message);
    } finally {
      this.renaming = false;
    }
  }
}
