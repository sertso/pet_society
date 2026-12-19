import Phaser from 'phaser';
import { Api, ApiError, GameState, Visit, serverAddress, setServerAddress } from '../api';
import { CatActor, loadCat } from '../catSprite';
import { askName } from '../nameDialog';
import { openSettings } from '../settingsDialog';
import { LeaveWarning } from '../leaveWarning';
import { ITEM, ITEM_PX_PER_UNIT, YARD, YARD_PX_PER_UNIT, project } from '../iso';
import { rarityColor, rarityLabel } from '../rarity';
import { freeTile, spotForTile } from '../toySpots';
import { openShop } from '../shopDialog';

const W = 390;
const H = 844;
const BG_SCALE = 0.42;
const BG_CENTER = { x: W / 2, y: 360 };

// World-space spots on the yard render (art/blender/yard_test_scene.py).
const BOWL = { x: -0.3, y: -0.9 };
const EAT_SPOT = { x: -0.3, y: -0.32 };
const GATE_PATH = [{ x: 3.7, y: -0.6 }, { x: 2.85, y: -0.6 }, { x: 0.7, y: -0.5 }, EAT_SPOT];
// Where cats that live in the yard rest (world units, see art/blender/yard_test_scene.py).
const RESIDENT_SPOTS = [{ x: -1.4, y: 1.3 }, { x: 0.6, y: 1.6 }, { x: -2.2, y: -0.6 }, { x: 1.6, y: 0.4 }, { x: -1.2, y: -1.9 }, { x: 1.3, y: -2.0 }];
const FOODS = ['food_common', 'food_uncommon', 'food_rare', 'food_epic', 'food_legendary'];
const TOYS = ['toy_yarn', 'toy_mouse', 'toy_bell_ball', 'toy_box', 'toy_feather', 'toy_scratch_post'];
// The front fences + gate (assets/yard/front.webp) are drawn over everything inside the yard.
const FRONT_DEPTH = 2000;
// Cats past this x stand outside the gate, in front of the fence.
const OUTSIDE_X = 3.0;
const catDepth = (wx: number, _wy: number, sy: number) => (wx >= OUTSIDE_X ? FRONT_DEPTH + 10 + sy : sy);
// Name tags sit this far above a cat's feet (screen px).
const TAG_LIFT = 58;
// Resident idle actions: [animation, weight]. 'walk' moves to another free resting spot.
const IDLE_ACTIONS: [string, number][] = [['sleep', 4], ['sit_idle', 2], ['wash_paw', 2], ['stretch', 1], ['look_around', 1], ['purr', 1], ['walk', 3]];

type Resident = { actor: CatActor; label: Phaser.GameObjects.Text; spot: { x: number; y: number }; timer: Phaser.Time.TimerEvent | null; busy: boolean; dead: boolean };
const TICK_MS = 8000;

export class YardScene extends Phaser.Scene {
  private api = new Api();
  private state!: GameState;
  private cat: CatActor | null = null;
  private visit: Visit | null = null;
  private busy = false;
  private ticking = false;
  private collecting = false;
  private goldText!: Phaser.GameObjects.Text;
  private tray!: Phaser.GameObjects.Container;
  private hint!: Phaser.GameObjects.Text;
  private coin: Phaser.GameObjects.Image | null = null;
  private residents = new Map<string, Resident>();
  private bowl!: Phaser.GameObjects.Image;
  private badge: Phaser.GameObjects.Text | null = null;
  private toys = new Map<number, Phaser.GameObjects.Image>();
  private residentSync: Promise<void> = Promise.resolve();
  private renaming = false;
  private leaveWarning = new LeaveWarning();

  constructor() {
    super('yard');
  }

  preload() {
    this.load.image('yard', 'assets/yard/yard.webp');
    this.load.image('yard_front', 'assets/yard/front.webp');
    for (const slug of [...FOODS, ...TOYS, 'bowl_empty', 'pickup_coin']) this.load.image(slug, `assets/items/${slug}.png`);
  }

  async create() {
    this.add.image(BG_CENTER.x, BG_CENTER.y, 'yard').setScale(BG_SCALE).setDepth(-1000);
    this.add.image(BG_CENTER.x, BG_CENTER.y, 'yard_front').setScale(BG_SCALE).setDepth(FRONT_DEPTH);
    this.bowl = this.addItem('bowl_empty', BOWL.x, BOWL.y);

    this.add.rectangle(W / 2, 34, W - 24, 44, 0xfff8ec, 0.92).setStrokeStyle(2, 0xe0c9a6).setDepth(5000);
    this.add.image(34, 24, 'pickup_coin').setScale(0.7).setDepth(5001);
    this.goldText = this.text(58, 34, '…', 22).setOrigin(0, 0.5).setDepth(5001);
    const gear = this.text(W - 34, 34, '⚙', 24).setDepth(5001).setInteractive({ useHandCursor: true });
    gear.on('pointerdown', () => {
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
    this.hint = this.text(W / 2, 610, 'Waiting for a visitor…', 16).setDepth(5001);
    this.tray = this.add.container(0, 0).setDepth(5001);

    if (import.meta.env.DEV) {
      // Test hook for scripts/screenshots-residents.mjs (dev builds only).
      (window as unknown as { __porchlings: unknown }).__porchlings = {
        residentLabel: () => {
          const r = this.residents.values().next().value;
          if (!r) return null;
          const scale = this.scale.displayScale;
          const bounds = this.game.canvas.getBoundingClientRect();
          return { x: bounds.left + r.label.x / scale.x, y: bounds.top + r.label.y / scale.y };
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
      if (this.state.visit && this.state.visit.status !== 'collected') await this.showVisitor(this.state.visit, true);
    } catch (e) {
      this.hint.setText(`Cannot reach the server\n${serverAddress()}\nTap here to change it.`);
      this.hint.setInteractive({ useHandCursor: true }).once('pointerdown', () => void this.changeServer());
    }
    this.time.addEvent({ delay: TICK_MS, loop: true, callback: () => void this.tick() });
  }

  private text(x: number, y: number, s: string, size: number) {
    return this.add.text(x, y, s, { fontFamily: 'system-ui, sans-serif', fontSize: `${size}px`, color: '#5a3a28', align: 'center' }).setOrigin(0.5);
  }

  private toScreen = (x: number, y: number) => {
    const p = project({ x, y, z: 0 }, YARD.target, YARD_PX_PER_UNIT * BG_SCALE);
    return { x: BG_CENTER.x + p.x, y: BG_CENTER.y + p.y };
  };

  private addItem(key: string, x: number, y: number) {
    const p = this.toScreen(x, y);
    const o = project({ x: 0, y: 0, z: 0 }, ITEM.target, ITEM_PX_PER_UNIT);
    return this.add.image(p.x, p.y, key)
      .setOrigin(0.5 + o.x / ITEM.size, 0.5 + o.y / ITEM.size)
      .setScale((YARD_PX_PER_UNIT * BG_SCALE) / ITEM_PX_PER_UNIT)
      .setDepth(p.y);
  }

  private async refresh() {
    this.state = await this.api.state();
    this.goldText.setText(String(this.state.wallet.gold));
    this.leaveWarning.update(this.state.leave_warning);
    if (this.state.cats.some((c) => c.status === 'bonded')) void this.leaveWarning.askOnce();
    this.drawTray();
    this.drawToys();
    // Serialise syncs so a slow atlas load never acts on older state.
    this.residentSync = this.residentSync.then(() => this.syncResidents()).catch(() => undefined);
    await this.residentSync;
  }

  private catName(slug: string) {
    const own = this.state.cats.find((c) => c.cat === slug)?.name;
    return own ?? this.state.catalog.cats.find((c) => c.slug === slug)?.name ?? slug;
  }

  /** Bonded cats live in the yard: one resting spot each, tap to name. */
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
      let meta;
      try {
        meta = await loadCat(this, slug);
      } catch {
        continue; // art not in this build
      }
      if (!this.sys.isActive() || this.residents.has(slug)) continue;
      if (!this.state.cats.some((c) => c.cat === slug && c.status === 'bonded')) continue; // left meanwhile
      const spot = this.freeSpot() ?? RESIDENT_SPOTS[this.residents.size % RESIDENT_SPOTS.length];
      const actor = new CatActor(this, slug, meta, this.toScreen, YARD_PX_PER_UNIT * BG_SCALE, spot.x, spot.y);
      actor.depthOf = catDepth;
      actor.play('sleep', 'S');
      const label = this.text(0, 0, this.catName(slug), 13).setDepth(4500).setBackgroundColor('#fff8ecd0').setPadding(5, 2, 5, 2);
      actor.onMove = () => label.setPosition(actor.sprite.x, actor.sprite.y - TAG_LIFT);
      actor.layout();
      actor.sprite.setInteractive({ useHandCursor: true }).on('pointerdown', () => void this.rename(slug));
      label.setInteractive({ useHandCursor: true }).on('pointerdown', () => void this.rename(slug));
      const r: Resident = { actor, label, spot, timer: null, busy: false, dead: false };
      this.residents.set(slug, r);
      this.scheduleIdle(r);
    }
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
    const free = RESIDENT_SPOTS.filter((s) => !used.includes(s));
    return free.length ? free[Math.floor(Math.random() * free.length)] : null;
  }

  /** Residents live their own life: nap, wash, stretch, stroll to another spot. */
  private scheduleIdle(r: Resident, delay = Phaser.Math.Between(6000, 14000)) {
    r.timer = this.time.delayedCall(delay, () => void this.idle(r));
  }

  private async idle(r: Resident) {
    r.timer = null;
    if (r.dead || r.busy) return;
    r.busy = true;
    const total = IDLE_ACTIONS.reduce((n, [, w]) => n + w, 0);
    let roll = Math.random() * total;
    const action = IDLE_ACTIONS.find(([, w]) => (roll -= w) < 0)?.[0] ?? 'sleep';
    let next = Phaser.Math.Between(6000, 14000);
    try {
      if (action === 'walk') {
        const to = this.freeSpot(r);
        if (to) {
          r.spot = to; // reserve it before walking
          await r.actor.walk([to], 0.45, 'walk_lazy');
        }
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

  /** Toys placed in the yard (they raise the odds of rarer visitors on the server). */
  private drawToys() {
    const slots = this.state.yard.filter((y) => TOYS.includes(y.item));
    for (const [id, img] of this.toys) {
      if (!slots.some((s) => s.id === id)) {
        img.destroy();
        this.toys.delete(id);
      }
    }
    for (const slot of slots) {
      if (this.toys.has(slot.id)) continue;
      const spot = spotForTile(slot);
      if (spot) this.toys.set(slot.id, this.addItem(slot.item, spot.x, spot.y).setScale(((YARD_PX_PER_UNIT * BG_SCALE) / ITEM_PX_PER_UNIT) * 0.8));
    }
  }

  private openShop() {
    openShop({
      state: () => this.state,
      onBuy: async (slug, quantity) => {
        try {
          if (TOYS.includes(slug)) {
            await this.refresh();
            const tile = freeTile(this.state.yard.filter((y) => TOYS.includes(y.item)));
            if (!tile) return 'The yard has no room for another toy.';
            // A toy bought earlier whose placing failed is placed, not bought again.
            const owned = this.state.inventory.find((i) => i.item === slug)?.count ?? 0;
            if (owned === 0) await this.api.buy(slug, 1);
            await this.api.place(slug, tile.x, tile.y);
          } else {
            await this.api.buy(slug, quantity);
          }
          await this.refresh();
          return null;
        } catch (e) {
          await this.refresh().catch(() => undefined);
          return (e as Error).message;
        }
      },
    });
  }

  private setBowl(food: string | null) {
    this.bowl.setTexture(food ?? 'bowl_empty');
  }

  /** Name + rarity tag above the visitor, coloured by rarity. */
  private showBadge(visit: Visit, name: string) {
    this.badge?.destroy();
    const cat = this.cat;
    if (!cat) return;
    const badge = this.text(0, 0, `${name} · ${rarityLabel(visit.rarity)}`, 13)
      .setColor('#ffffff')
      .setBackgroundColor(rarityColor(visit.rarity))
      .setPadding(6, 3, 6, 3)
      .setDepth(4600);
    this.badge = badge;
    cat.onMove = () => badge.setPosition(cat.sprite.x, cat.sprite.y - TAG_LIFT);
    cat.layout();
    if (visit.rarity !== 'common') {
      this.tweens.add({ targets: badge, scale: 1.15, yoyo: true, repeat: 2, duration: 260, ease: 'Sine.inOut' });
    }
  }

  /** Test builds: point the app at another server (e.g. http://192.168.1.20:8000) and restart. */
  private async changeServer() {
    const address = await askName(serverAddress(), 'Server address', 200);
    if (!address) return;
    setServerAddress(address);
    window.location.reload();
  }

  private async rename(slug: string) {
    if (this.busy || this.renaming) return;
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

  private drawTray() {
    this.tray.removeAll(true);
    const waiting = this.visit?.status === 'arrived' && !this.busy;
    const panel = this.add.rectangle(W / 2, 760, W - 24, 132, 0xfff8ec, 0.95).setStrokeStyle(2, 0xe0c9a6);
    this.tray.add(panel);
    const owned = FOODS.map((slug) => ({ slug, count: this.state.inventory.find((i) => i.item === slug)?.count ?? 0 }));
    owned.forEach(({ slug, count }, i) => {
      const x = 50 + i * 72;
      const enabled = waiting && count > 0;
      const btn = this.add.image(x, 748, slug).setScale(0.3).setAlpha(count > 0 ? 1 : 0.35);
      const label = this.text(x, 800, `×${count}`, 15);
      if (enabled) {
        btn.setInteractive({ useHandCursor: true }).on('pointerdown', () => void this.feed(slug));
      }
      this.tray.add([btn, label]);
    });
    const shop = this.text(W - 62, 712, '🛒 Shop', 15).setBackgroundColor('#e8956b').setColor('#ffffff').setPadding(10, 4, 10, 4)
      .setInteractive({ useHandCursor: true });
    shop.on('pointerdown', () => this.openShop());
    this.tray.add(shop);
    if (waiting && owned.every((o) => o.count === 0)) this.hint.setText('Out of food!\nBuy more in the Shop.');
  }

  private async tick() {
    if (this.busy || this.ticking) return;
    this.ticking = true;
    try {
      const { visit } = await this.api.tick();
      if (this.busy) return; // state changed while the request was in flight
      if (!this.visit && visit) {
        await this.showVisitor(visit, false);
      } else if (this.visit && !visit && this.cat && this.visit.status === 'arrived') {
        await this.leave(); // ignored for too long: walks away
      }
    } catch (e) {
      if (!(e instanceof ApiError) || e.code === 'offline') this.hint.setText('Connection lost…');
    } finally {
      this.ticking = false;
    }
  }

  private async showVisitor(visit: Visit, atBowl: boolean) {
    this.busy = true;
    this.visit = visit;
    let meta;
    try {
      meta = await loadCat(this, visit.cat);
    } catch {
      this.hint.setText(`Art for ${visit.cat} is not in this build yet.`);
      this.visit = null;
      this.busy = false;
      return;
    }
    const start = atBowl ? EAT_SPOT : GATE_PATH[0];
    this.cat = new CatActor(this, visit.cat, meta, this.toScreen, YARD_PX_PER_UNIT * BG_SCALE, start.x, start.y);
    this.cat.depthOf = catDepth;
    const name = this.state.catalog.cats.find((c) => c.slug === visit.cat)?.name ?? visit.cat;
    this.showBadge(visit, name);
    if (!atBowl) {
      this.hint.setText(`${name} is coming!`);
      await this.cat.walk(GATE_PATH.slice(1, 2));
      await this.cat.once('look_around', 'W');
      await this.cat.walk(GATE_PATH.slice(2));
    }
    this.busy = false;
    if (visit.status === 'fed') {
      this.cat.play('sit_idle', 'S');
      this.dropCoin();
    } else {
      this.cat.play('sit_idle', 'S');
      this.hint.setText(`${name} is hungry.\nPick a food below.`);
    }
    this.drawTray();
  }

  private async feed(food: string) {
    if (!this.visit || !this.cat || this.busy) return;
    this.busy = true;
    this.drawTray();
    let fed = false;
    let timedOut = false;
    try {
      const { visit } = await this.api.feed(this.visit.id, food);
      this.visit = visit;
      fed = true;
      this.setBowl(food);
      await this.refresh();
      this.cat.play('eat', 'S');
      this.hint.setText('Nom nom…');
      await new Promise((r) => this.time.delayedCall(2400, r));
      await this.cat.once('coin_drop', 'S');
      const change = visit.bonding_change ?? 0;
      await this.cat.once(change > 0 ? 'happy' : change < 0 ? 'unhappy' : 'look_around', 'S');
      this.cat.play('sit_idle', 'S');
      this.hint.setText(change > 0 ? `Bonding +${change}! Tap the coin.` : change < 0 ? 'It did not like that food… Tap the coin.' : 'Tap the coin.');
    } catch (e) {
      this.hint.setText((e as Error).message);
      timedOut = e instanceof ApiError && e.code === 'visit_not_waiting';
    } finally {
      if (fed) this.dropCoin();
      this.busy = false;
      this.drawTray();
    }
    if (timedOut) await this.leave(); // waited too long on the server: walk away, not stand at the bowl
  }

  private dropCoin() {
    const p = this.toScreen(EAT_SPOT.x + 0.45, EAT_SPOT.y - 0.35);
    this.coin?.destroy();
    this.coin = this.addItem('pickup_coin', EAT_SPOT.x + 0.45, EAT_SPOT.y - 0.35);
    this.coin.setScale(this.coin.scale * 2.2).setDepth(4000).setInteractive({ useHandCursor: true });
    this.tweens.add({ targets: this.coin, y: p.y - 8, yoyo: true, repeat: -1, duration: 500, ease: 'Sine.inOut' });
    this.coin.once('pointerdown', () => void this.collect());
  }

  private async collect() {
    if (!this.visit || this.collecting) return;
    this.collecting = true;
    const coin = this.coin;
    this.coin = null;
    try {
      const res = await this.api.collect(this.visit.id);
      this.goldText.setText(String(res.gold));
      if (coin) {
        const plus = this.text(coin.x, coin.y - 20, `+${res.collected}`, 20).setDepth(6000);
        this.tweens.add({ targets: plus, y: plus.y - 40, alpha: 0, duration: 900, onComplete: () => plus.destroy() });
        coin.destroy();
      }
      await this.leave();
    } catch (e) {
      this.hint.setText((e as Error).message);
      // Put the coin back so the player can try again.
      if (coin?.active) {
        this.coin = coin;
        coin.once('pointerdown', () => void this.collect());
      }
    } finally {
      this.collecting = false;
    }
  }

  private async leave() {
    if (!this.cat) return;
    this.busy = true;
    this.hint.setText('Bye!');
    const cat = this.cat;
    this.setBowl(null);
    await cat.walk([...GATE_PATH].reverse().slice(1));
    cat.destroy();
    this.badge?.destroy();
    this.badge = null;
    this.cat = null;
    this.visit = null;
    this.busy = false;
    this.hint.setText('Waiting for a visitor…');
    await this.refresh();
  }

}

export const GAME_SIZE = { width: W, height: H };
