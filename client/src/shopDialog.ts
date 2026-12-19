// Shop overlay with tabs. Everything costs gold; there is no paid currency (owner 2026-12-19).
import type { GameState } from './api';

export type ShopActions = {
  state: () => GameState;
  /** Buy an item (toys are also placed in the yard). Resolves with an error message or null. */
  onBuy: (slug: string, quantity: number) => Promise<string | null>;
  /** Open a side of the yard. Resolves with an error message or null. */
  onExpand: (side: 'left' | 'right') => Promise<string | null>;
  /** Opt-in rewarded video for gold. Resolves with a message for the player. */
  onWatchGold: () => Promise<string>;
};

type Tab = 'food' | 'toy' | 'clothes' | 'accessory' | 'yard';
const TABS: [Tab, string, string][] = [
  ['food', 'Food', '🍖'],
  ['toy', 'Toys', '🧶'],
  ['clothes', 'Clothes', '👕'],
  ['accessory', 'Accessories', '🎀'],
  ['yard', 'Yard', '🏡'],
];
let lastTab: Tab = 'food';

export function openShop({ state, onBuy, onExpand, onWatchGold }: ShopActions): void {
  if (document.querySelector('.name-dialog')) return;
  const wrap = document.createElement('div');
  wrap.className = 'name-dialog shop';
  const box = document.createElement('form');
  wrap.append(box);
  document.body.append(wrap);
  const close = () => wrap.remove();
  wrap.addEventListener('click', (e) => e.target === wrap && close());
  let busy = false;
  let message = '';
  let tab = lastTab;

  const act = async (fn: () => Promise<string | null>) => {
    busy = true;
    message = '';
    render();
    message = (await fn()) ?? '';
    busy = false;
    render();
  };

  const card = (img: string | null, emoji: string, title: string, sub: string, price: string, disabled: boolean, onClick: () => void) => {
    const c = document.createElement('div');
    c.className = 'shop-card';
    const pic = document.createElement('div');
    pic.className = 'shop-pic';
    if (img) {
      const i = document.createElement('img');
      i.src = img;
      i.alt = '';
      pic.append(i);
    } else {
      pic.textContent = emoji;
    }
    const t = document.createElement('b');
    t.textContent = title;
    const s = document.createElement('small');
    s.textContent = sub;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = price;
    btn.disabled = busy || disabled;
    btn.addEventListener('click', onClick);
    c.append(pic, t, s, btn);
    return c;
  };

  const render = () => {
    const s = state();
    box.replaceChildren();

    const head = document.createElement('header');
    const title = document.createElement('p');
    title.textContent = 'Shop';
    const gold = document.createElement('span');
    gold.className = 'shop-gold';
    gold.textContent = `🪙 ${s.wallet.gold}`;
    const x = document.createElement('button');
    x.type = 'button';
    x.className = 'shop-close';
    x.textContent = '✕';
    x.addEventListener('click', close);
    head.append(title, gold);
    const ad = s.ads?.gold;
    if (ad && ad.left > 0) {
      // Opt-in only: a plain button, never shown on its own (docs/BRIEF.md).
      const watch = document.createElement('button');
      watch.type = 'button';
      watch.className = 'ad-watch';
      watch.textContent = `▶ +${ad.gold} 🪙 · ${ad.left}/${ad.daily}`;
      watch.title = `Watch a short video for ${ad.gold} gold (${ad.left} left today)`;
      watch.disabled = busy;
      watch.addEventListener('click', () => void act(onWatchGold));
      head.append(watch);
    }
    head.append(x);

    const tabs = document.createElement('nav');
    for (const [id, label, icon] of TABS) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = id === tab ? 'active' : '';
      b.innerHTML = '';
      const ic = document.createElement('span');
      ic.textContent = icon;
      const lb = document.createElement('small');
      lb.textContent = label;
      b.append(ic, lb);
      b.addEventListener('click', () => {
        tab = lastTab = id;
        message = '';
        render();
      });
      tabs.append(b);
    }

    const grid = document.createElement('section');
    const owned = (slug: string) => s.inventory.find((i) => i.item === slug)?.count ?? 0;
    if (tab === 'food' || tab === 'toy') {
      for (const item of s.catalog.items.filter((i) => i.type === tab && i.gold_price !== null)) {
        if (tab === 'food') {
          const price = item.gold_price ?? 0; // one pack (server price is per pack)
          const pack = s.catalog.food_pack;
          grid.append(card(`assets/items/${item.slug}.png`, '', item.name, `×${pack} · you have ${owned(item.slug)}`, `${price} 🪙`, s.wallet.gold < price,
            () => void act(() => onBuy(item.slug, 1))));
        } else {
          const placed = s.yard.some((y) => y.item === item.slug);
          const price = item.gold_price ?? 0;
          grid.append(card(`assets/items/${item.slug}.png`, '', item.name, placed ? 'In your yard' : 'Brings rarer cats', placed ? '✓' : `${price} 🪙`,
            placed || s.wallet.gold < price, () => void act(() => onBuy(item.slug, 1))));
        }
      }
    } else if (tab === 'yard') {
      // Owner 2026-12-19: each side grows up to 3 times. Left = one more bowl, right = one more bed spot with a box.
      const e = s.expansion;
      const sides: ['left' | 'right', string, string, string][] = [
        ['left', 'Food bowl', `Bowls: ${e.bowls} of ${1 + e.max_steps.left}`, 'One more cat visits at once'],
        ['right', 'Bed spot', `Spots: ${Math.min(e.bed_spots, e.bed_room)} of ${e.bed_room}`, 'One more cat can live here · comes with a Cozy box'],
      ];
      for (const [side, name, count, sub] of sides) {
        const full = e.steps[side] >= e.max_steps[side];
        const price = e.prices[side];
        grid.append(card(null, side === 'left' ? '🥣' : '🛏️', name, `${count}. ${full ? 'The yard is as big as it gets.' : sub}`,
          full ? '✓ Max' : `${price} 🪙`, full || s.wallet.gold < price, () => void act(() => onExpand(side))));
      }
      const note = document.createElement('p');
      note.className = 'shop-soon';
      note.style.padding = '8px 6px';
      note.style.fontSize = '14px';
      note.textContent = 'Better beds: buy or make one, then swap it in from a cat\'s card (Dress up → Bed).';
      grid.append(note);
      for (const item of s.catalog.items.filter((i) => i.type === 'bed' && i.gold_price !== null)) {
        const price = item.gold_price ?? 0;
        const have = owned(item.slug);
        grid.append(card(`assets/items/${item.slug}.png`, '', item.name, have ? `You have ${have} free · Dress up → Bed` : 'Swap it in: Dress up → Bed',
          `${price} 🪙`, s.wallet.gold < price, () => void act(() => onBuy(item.slug, 1))));
      }
    } else {
      // Dress-up: Clothes = neck items, Accessories = head items. Put them on from a cat's card.
      const type = tab === 'clothes' ? 'clothing' : 'accessory';
      for (const item of s.catalog.items.filter((i) => i.type === type && i.gold_price !== null)) {
        const price = item.gold_price ?? 0;
        const have = owned(item.slug);
        grid.append(card(`assets/accessories/icon_${item.slug}.webp`, '', item.name, have ? `You have ${have}` : 'Tap a cat → Dress up',
          `${price} 🪙`, s.wallet.gold < price, () => void act(() => onBuy(item.slug, 1))));
      }
    }
    grid.className = 'shop-grid';

    box.append(head, tabs, grid);
    if (message) {
      const err = document.createElement('small');
      err.className = 'shop-error';
      err.textContent = message;
      box.append(err);
    }
  };
  render();
}
