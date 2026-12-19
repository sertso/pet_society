import Phaser from 'phaser';
import { Api, ApiError, GameState, Visit, serverAddress, setServerAddress } from '../api';
import { CatActor, loadCat } from '../catSprite';
import { askName } from '../nameDialog';
import { openSettings } from '../settingsDialog';
import { openCatCard } from '../catCard';
import { LeaveWarning } from '../leaveWarning';
import { ITEM, ITEM_PX_PER_UNIT, YARD, YARD_PX_PER_UNIT, project } from '../iso';
import { rarityColor, rarityLabel } from '../rarity';
import { freeTile, spotForTile } from '../toySpots';
import { openShop } from '../shopDialog';
import { Pt, YardLayout, yardLayout } from '../yardLayout';

const W = 390;
const H = 844;
const BG_SCALE = 0.42;
const BG_CENTER = { x: W / 2, y: 330 };
const PX = YARD_PX_PER_UNIT * BG_SCALE; // screen px per world unit

const FOODS = ['food_common', 'food_uncommon', 'food_rare', 'food_epic', 'food_legendary'];
const TOYS = ['toy_yarn', 'toy_mouse', 'toy_bell_ball', 'toy_box', 'toy_feather', 'toy_scratch_post'];
const VARIANTS = ['base', 'left', 'right', 'both'];
const TICK_MS = 8000;
// The front fences + gate (assets/yard/front_*.webp) are drawn over everything inside the yard.
const FRONT_DEPTH = 2000;
const HUD_DEPTH = 5000;
// Name tags sit this far above a cat's feet (screen px).
const TAG_LIFT = 58;
// A press that moves less than this is a tap, more is a drag of the yard.
const TAP_SLOP = 10;
const BOND_MAX = 10;
// Resident idle actions: [action, weight]. 'walk' strolls to a free spot, 'play' visits a toy.
const IDLE_ACTIONS: [string, number][] = [['sleep', 4], ['sit_idle', 2], ['wash_paw', 2], ['stretch', 1], ['look_around', 1], ['purr', 1], ['walk', 3], ['play', 3]];

type Resident = { slug: string; actor: CatActor; label: Phaser.GameObjects.Text; spot: Pt; timer: Phaser.Time.TimerEvent | null; busy: boolean; dead: boolean };
type Visitor = { visit: Visit; actor: CatActor; badge: Phaser.GameObjects.Text; busy: boolean; coin: Phaser.GameObjects.Image | null; collecting: boolean; leaving: boolean };

export class YardScene extends Phaser.Scene {
  private api = new Api();
  private state!: GameState;
  private layout: YardLayout = yardLayout({ left: false, right: false });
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
  private toys = new Map<number, { img: Phaser.GameObjects.Image; spot: Pt }>();
  private renaming = false;
  private leaveWarning = new LeaveWarning();

  constructor() {
    super('yard');
  }

  preload() {
    for (const v of VARIANTS) {
      this.load.image(`yard_${v}`, `assets/yard/yard_${v}.webp`);
      this.load.image(`front_${v}`, `assets/yard/front_${v}.webp`);
    }
    for (const slug of [...FOODS, ...TOYS, 'bowl_empty', 'pickup_coin']) this.load.image(slug, `assets/items/${slug}.png`);
  }

  async create() {
    this.bg = this.add.image(BG_CENTER.x, BG_CENTER.y, 'yard_base').setScale(BG_SCALE).setDepth(-1000);
    this.front = this.add.image(BG_CENTER.x, BG_CENTER.y, 'front_base').setScale(BG_SCALE).setDepth(FRONT_DEPTH);
    this.applyLayout();

    const hud = (o: Phaser.GameObjects.Components.ScrollFactor & Phaser.GameObjects.Components.Depth, d = HUD_DEPTH + 1) => {
      o.setScrollFactor(0);
      o.setDepth(d);
      return o;
    };
    hud(this.add.rectangle(W / 2, 34, W - 24, 44, 0xfff8ec, 0.92).setStrokeStyle(2, 0xe0c9a6), HUD_DEPTH);
    hud(this.add.image(34, 24, 'pickup_coin').setScale(0.7));
    this.goldText = hud(this.text(58, 34, '…', 22).setOrigin(0, 0.5)) as Phaser.GameObjects.Text;
    const gear = hud(this.text(W - 34, 34, '⚙', 24)) as Phaser.GameObjects.Text;
    gear.setInteractive({ useHandCursor: true }).on('pointerdown', () => {
      if (!this.state) {
        void this.changeServer();
        return;
      }
      openSettings({
        playerId: this.state.player.id,
        server: serverAddress(),
        onServer: () => void this.changeServer(),
        onDelete: async () => {
          await this.api.deleteAccount();
          this.time.removeAllEvents();
          window.location.reload(); // starts over as a new guest
        },
      });
    });
    this.hint = hud(this.text(W / 2, 652, 'Waiting for a visitor…', 16)) as Phaser.GameObjects.Text;
    this.tray = this.add.container(0, 0).setDepth(HUD_DEPTH + 1).setScrollFactor(0);

    // Drag sideways to see the whole yard once it is bigger than the screen.
    this.input.on('pointermove', (p: Phaser.Input.Pointer) => {
      if (!p.isDown || document.querySelector('.name-dialog')) return;
      this.cameras.main.scrollX -= p.position.x - p.prevPosition.x;
    });

    if (import.meta.env.DEV) {
      // Test hooks for scripts/screenshots-*.mjs (dev builds only).
      (window as unknown as { __porchlings: unknown }).__porchlings = {
        residentLabel: () => {
          const r = this.residents.values().next().value;
          return r ? this.toPage(r.label.x - this.cameras.main.scrollX, r.label.y) : null;
        },
        scrollTo: (x: number) => this.cameras.main.setScroll(x, 0),
        coin: () => {
          const v = [...this.visitors.values()].find((x) => x.coin);
          return v?.coin ? this.toPage(v.coin.x - this.cameras.main.scrollX, v.coin.y) : null;
        },
      };
    }
    this.events.once('shutdown', () => {
      for (const r of this.residents.values()) this.dropResident(r);
      this.residents.clear();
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

  private toPage(x: number, y: number) {
    const scale = this.scale.displayScale;
    const bounds = this.game.canvas.getBoundingClientRect();
    return { x: bounds.left + x / scale.x, y: bounds.top + y / scale.y };
  }

  private text(x: number, y: number, s: string, size: number) {
    return this.add.text(x, y, s, { fontFamily: 'system-ui, sans-serif', fontSize: `${size}px`, color: '#5a3a28', align: 'center' }).setOrigin(0.5);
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
    const e = this.state?.expansion ?? { left: false, right: false };
    this.layout = yardLayout(e);
    this.bg.setTexture(`yard_${this.layout.variant}`);
    this.front.setTexture(`front_${this.layout.variant}`);
    this.layout.bowls.forEach((b, i) => {
      if (!this.bowls[i]) this.bowls[i] = this.addItem('bowl_empty', b.bowl.x, b.bowl.y);
    });
    const left = BG_CENTER.x + this.layout.minRight * PX - 12;
    const right = BG_CENTER.x + this.layout.maxRight * PX + 12;
    const width = Math.max(W, right - left);
    const x0 = right - left < W ? (left + right) / 2 - W / 2 : left;
    this.cameras.main.setBounds(x0, 0, width, H);
  }

  private async refresh() {
    const before = this.state?.expansion;
    this.state = await this.api.state();
    this.goldText.setText(String(this.state.wallet.gold));
    const e = this.state.expansion;
    if (e && (!before || before.left !== e.left || before.right !== e.right)) this.applyLayout();
    this.leaveWarning.update(this.state.leave_warning);
    if (this.state.cats.some((c) => c.status === 'bonded')) void this.leaveWarning.askOnce();
    this.drawTray();
    this.drawToys();
    for (const v of this.visitors.values()) this.updateBadge(v);
    // Serialise syncs so a slow atlas load never acts on older state.
    this.residentSync = this.residentSync.then(() => this.syncResidents()).catch(() => undefined);
    await this.residentSync;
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
  private onTap(o: Phaser.GameObjects.GameObject & Phaser.GameObjects.Components.Transform, fn: () => void) {
    (o as Phaser.GameObjects.Sprite).setInteractive({ useHandCursor: true });
    o.on('pointerup', (p: Phaser.Input.Pointer) => {
      if (p.getDistance() < TAP_SLOP) fn();
    });
  }

  // ---------- residents (bonded cats that live in the yard)

  private async syncResidents() {
    const bonded = this.state.cats.filter((c) => c.status === 'bonded').map((c) => c.cat);
    for (const [slug, r] of this.residents) {
      if (!bonded.includes(slug)) {
        this.dropResident(r);
        this.residents.delete(slug);
      }
    }
    for (const slug of bonded) {
      const existing = this.residents.get(slug);
      if (existing) {
        existing.label.setText(this.catName(slug));
        continue;
      }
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
      const spot = this.freeSpot() ?? this.layout.restSpots[this.residents.size % this.layout.restSpots.length];
      const actor = new CatActor(this, slug, meta, this.toScreen, PX, spot.x, spot.y);
      actor.play('sleep', 'S');
      this.addResident(slug, actor, spot);
    }
  }

  private addResident(slug: string, actor: CatActor, spot: Pt) {
    actor.depthOf = this.catDepth;
    const label = this.text(0, 0, this.catName(slug), 13).setDepth(4500).setBackgroundColor('#fff8ecd0').setPadding(5, 2, 5, 2);
    actor.onMove = () => label.setPosition(actor.sprite.x, actor.sprite.y - TAG_LIFT);
    actor.layout();
    const r: Resident = { slug, actor, label, spot, timer: null, busy: false, dead: false };
    this.onTap(actor.sprite, () => this.showCard(slug));
    this.onTap(label, () => this.showCard(slug));
    this.residents.set(slug, r);
    this.scheduleIdle(r);
  }

  private showCard(slug: string) {
    const rarity = this.catRarity(slug);
    openCatCard(
      { name: this.catName(slug), rarity: rarityLabel(rarity), bonding: this.bonding(slug), color: rarityColor(rarity) },
      () => void this.rename(slug),
    );
  }

  private dropResident(r: Resident) {
    r.dead = true;
    r.timer?.remove();
    r.timer = null;
    r.actor.destroy();
    r.label.destroy();
  }

  private freeSpot(except?: Resident) {
    const used = [...this.residents.values()].filter((r) => r !== except).map((r) => r.spot);
    const free = this.layout.restSpots.filter((s) => !used.some((u) => u.x === s.x && u.y === s.y));
    return free.length ? free[Math.floor(Math.random() * free.length)] : null;
  }

  /** Residents live their own life: nap, wash, stretch, stroll, play with toys. */
  private scheduleIdle(r: Resident, delay = Phaser.Math.Between(6000, 14000)) {
    r.timer = this.time.delayedCall(delay, () => void this.idle(r));
  }

  private async idle(r: Resident) {
    r.timer = null;
    if (r.dead || r.busy) return;
    r.busy = true;
    const toys = [...this.toys.values()];
    const actions = IDLE_ACTIONS.filter(([a]) => a !== 'play' || toys.length > 0);
    const total = actions.reduce((n, [, w]) => n + w, 0);
    let roll = Math.random() * total;
    const action = actions.find(([, w]) => (roll -= w) < 0)?.[0] ?? 'sleep';
    let next = Phaser.Math.Between(6000, 14000);
    try {
      if (action === 'walk') {
        const to = this.freeSpot(r);
        if (to) {
          r.spot = to; // reserve it before walking
          await r.actor.walk([to], 0.45, 'walk_lazy');
        }
        if (!r.dead) r.actor.play('sit_idle', 'S');
      } else if (action === 'play') {
        const toy = toys[Math.floor(Math.random() * toys.length)];
        await r.actor.walk([{ x: toy.spot.x + 0.45, y: toy.spot.y + 0.1 }], 0.7, 'trot');
        if (!r.dead) await r.actor.once('bat_toy', 'W');
        if (!r.dead) await r.actor.once('pounce', 'W');
        if (!r.dead) await r.actor.once('bat_toy', 'W');
        if (!r.dead) await r.actor.walk([r.spot], 0.45, 'walk_lazy');
        if (!r.dead) r.actor.play('sit_idle', 'S');
      } else if (action === 'sleep') {
        await r.actor.once('lie_down', 'S');
        if (!r.dead) r.actor.play('sleep', 'S');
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
    const attempt = async (fn: () => Promise<unknown>) => {
      try {
        await fn();
        await this.refresh();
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
      onExpand: (side) => attempt(async () => {
        await this.api.expand(side);
        this.hint.setText(side === 'left' ? 'A second bowl! Two cats can visit at once.' : 'More room! More cats can live here now.');
      }),
    });
  }

  private drawShopButton() {
    const x = W - 70;
    const y = 712;
    const g = this.add.graphics();
    g.fillStyle(0xc46f48, 1).fillRoundedRect(-52, -17, 104, 38, 19);
    g.fillStyle(0xf0a072, 1).fillRoundedRect(-52, -20, 104, 38, 19);
    g.fillStyle(0xffffff, 0.25).fillRoundedRect(-44, -17, 88, 12, 6);
    const icon = this.add.image(-28, -2, 'toy_yarn').setScale(0.16);
    const label = this.add.text(10, -1, 'Shop', { fontFamily: 'system-ui, sans-serif', fontSize: '17px', fontStyle: 'bold', color: '#ffffff' }).setOrigin(0.5);
    label.setShadow(0, 1, '#a85a36', 2);
    const btn = this.add.container(x, y, [g, icon, label]).setSize(104, 40).setInteractive({ useHandCursor: true });
    btn.on('pointerdown', () => this.tweens.add({ targets: btn, scale: 0.93, yoyo: true, duration: 80 }));
    btn.on('pointerup', () => this.openShop());
    return btn;
  }

  // ---------- visitors

  private visitorOf(slug: string) {
    return [...this.visitors.values()].find((v) => v.visit.cat === slug);
  }

  private selectedVisitor(): Visitor | null {
    const sel = this.selected !== null ? this.visitors.get(this.selected) : undefined;
    if (sel && sel.visit.status === 'arrived' && !sel.leaving) return sel;
    const hungry = [...this.visitors.values()].find((v) => v.visit.status === 'arrived' && !v.busy && !v.leaving);
    this.selected = hungry ? hungry.visit.id : null;
    return hungry ?? null;
  }

  private drawTray() {
    this.tray.removeAll(true);
    const target = this.selectedVisitor();
    const waiting = !!target && !target.busy;
    const panel = this.add.rectangle(W / 2, 760, W - 24, 132, 0xfff8ec, 0.95).setStrokeStyle(2, 0xe0c9a6);
    this.tray.add(panel);
    const owned = FOODS.map((slug) => ({ slug, count: this.state.inventory.find((i) => i.item === slug)?.count ?? 0 }));
    owned.forEach(({ slug, count }, i) => {
      const x = 50 + i * 72;
      const btn = this.add.image(x, 752, slug).setScale(0.3).setAlpha(count > 0 ? 1 : 0.35);
      const label = this.text(x, 802, `×${count}`, 15);
      if (waiting && count > 0) btn.setInteractive({ useHandCursor: true }).on('pointerdown', () => void this.feed(slug));
      this.tray.add([btn, label]);
    });
    this.tray.add(this.drawShopButton());
    if (waiting && target) {
      const many = [...this.visitors.values()].filter((x) => x.visit.status === 'arrived' && !x.leaving).length > 1;
      this.hint.setText(`${this.catName(target.visit.cat)} is hungry.\n${many ? 'Pick a food, or tap the other cat.' : 'Pick a food below.'}`);
    }
    for (const v of this.visitors.values()) this.updateBadge(v);
    if (waiting && owned.every((o) => o.count === 0)) this.hint.setText('Out of food!\nBuy more in the Shop.');
  }

  /** Name + bonding above a visitor, coloured by rarity; the cat you feed next has a white ring. */
  private updateBadge(v: Visitor) {
    if (!this.state || !v.badge.active) return;
    v.badge.setText(`${this.catName(v.visit.cat)}  ♥ ${this.bonding(v.visit.cat)}/${BOND_MAX}`);
    // With two hungry cats, the one the food tray feeds is marked and the other one is dimmed.
    const hungry = [...this.visitors.values()].filter((x) => x.visit.status === 'arrived' && !x.leaving).length;
    const chosen = this.selected === v.visit.id && v.visit.status === 'arrived';
    v.badge.setText((hungry > 1 && chosen ? '▶ ' : '') + v.badge.text);
    v.badge.setAlpha(hungry > 1 && !chosen ? 0.6 : 1);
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
    const badge = this.text(0, 0, '', 13).setColor('#ffffff').setBackgroundColor(rarityColor(visit.rarity)).setPadding(6, 3, 6, 3).setDepth(4600);
    actor.onMove = () => badge.setPosition(actor.sprite.x, actor.sprite.y - TAG_LIFT);
    actor.layout();
    const v: Visitor = { visit, actor, badge, busy: true, coin: null, collecting: false, leaving: false };
    this.visitors.set(visit.id, v);
    this.arriving.delete(visit.id);
    this.updateBadge(v);
    const select = () => {
      if (v.visit.status !== 'arrived') return;
      this.selected = visit.id;
      this.drawTray();
    };
    this.onTap(actor.sprite, select);
    this.onTap(badge, select);
    if (visit.rarity !== 'common') this.tweens.add({ targets: badge, scale: 1.15, yoyo: true, repeat: 2, duration: 260, ease: 'Sine.inOut' });

    const name = this.catName(visit.cat);
    if (!atBowl) {
      this.hint.setText(`${name} is coming!`);
      await actor.walk(bowl.path.slice(1, 2));
      await actor.once('look_around', 'W');
      await actor.walk(bowl.path.slice(2));
    }
    v.busy = false;
    actor.play('sit_idle', 'S');
    if (visit.status === 'fed') {
      this.dropCoin(v);
    }
    this.drawTray();
  }

  private async feed(food: string) {
    const v = this.selectedVisitor();
    if (!v || v.busy) return;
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
      this.hint.setText('Nom nom…');
      await new Promise((r) => this.time.delayedCall(2400, r));
      await v.actor.once('coin_drop', 'S');
      const change = visit.bonding_change ?? 0;
      await v.actor.once(change > 0 ? 'happy' : change < 0 ? 'unhappy' : 'look_around', 'S');
      v.actor.play('sit_idle', 'S');
      const name = this.catName(visit.cat);
      if (this.isBonded(visit.cat)) {
        this.hint.setText(`${name} loves you and wants to stay! Tap the coin.`);
      } else if (this.bonding(visit.cat) >= BOND_MAX) {
        this.hint.setText(`${name} wants to stay, but there is no room.\nOpen the right side of the yard in the Shop.`);
      } else {
        this.hint.setText(change > 0 ? `Bonding +${change}! Tap the coin.` : change < 0 ? 'It did not like that food… Tap the coin.' : 'Tap the coin.');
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
      this.goldText.setText(String(res.gold));
      const plus = this.text(coin.x, coin.y - 20, `+${res.collected}`, 20).setDepth(6000);
      this.tweens.add({ targets: plus, y: plus.y - 40, alpha: 0, duration: 900, onComplete: () => plus.destroy() });
      coin.destroy();
      await this.leave(v);
    } catch (e) {
      this.hint.setText((e as Error).message); // coin stays: tap again
    } finally {
      v.collecting = false;
    }
  }

  /** A visitor goes home, or moves in when it has just bonded. */
  private async leave(v: Visitor) {
    if (v.leaving) return;
    v.leaving = true;
    v.busy = true;
    this.departed.add(v.visit.id);
    if (this.selected === v.visit.id) this.selected = null;
    this.bowls[v.visit.bowl ?? 0]?.setTexture('bowl_empty');
    v.badge.destroy();
    v.coin?.destroy();
    const slug = v.visit.cat;
    if (this.isBonded(slug) && !this.residents.has(slug)) {
      await v.actor.once('bonded', 'S');
      const spot = this.freeSpot() ?? this.layout.restSpots[0];
      this.visitors.delete(v.visit.id);
      v.actor.onMove = null;
      this.addResident(slug, v.actor, spot);
      const r = this.residents.get(slug)!;
      r.busy = true;
      await v.actor.walk([spot], 0.6);
      r.busy = false;
      if (!r.dead) v.actor.play('sit_idle', 'S');
      this.hint.setText(`${this.catName(slug)} lives here now.\nTap it to see it or give it a name.`);
    } else {
      this.hint.setText('Bye!');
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

export const GAME_SIZE = { width: W, height: H };
