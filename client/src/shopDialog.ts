// Shop overlay with tabs. Food and toys are gold only (CLAUDE.md: paid currency never buys food, toys or odds).
import type { GameState } from './api';

export type ShopActions = {
  state: () => GameState;
  /** Buy an item (toys are also placed in the yard). Resolves with an error message or null. */
  onBuy: (slug: string, quantity: number) => Promise<string | null>;
  /** Open a side of the yard. Resolves with an error message or null. */
  onExpand: (side: 'left' | 'right') => Promise<string | null>;
  /** Open one more bed spot (comes with a Cozy box). Resolves with an error message or null. */
  onSpot: () => Promise<string | null>;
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

export function openShop({ state, onBuy, onExpand, onSpot }: ShopActions): void {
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
    head.append(title, gold, x);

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
      const sides: ['left' | 'right', string, string][] = [
        ['left', 'Left side', 'A 2nd food bowl: two cats visit at once'],
        ['right', 'Right side', 'Room for 4 more beds'],
      ];
      for (const [side, name, sub] of sides) {
        const open = s.expansion[side];
        const price = s.expansion.prices[side];
        grid.append(card(null, side === 'left' ? '🥣' : '🛏️', name, sub, open ? '✓ Open' : `${price} 🪙`, open || s.wallet.gold < price,
          () => void act(() => onExpand(side))));
      }
      const e = s.expansion;
      const full = e.bed_spots >= e.bed_room;
      const note = document.createElement('p');
      note.className = 'shop-soon';
      note.style.padding = '8px 6px';
      note.style.fontSize = '14px';
      note.textContent = `Bed spots: ${e.bed_spots} of ${e.bed_room}. One spot = one cat that lives here.`;
      grid.append(note);
      grid.append(card('assets/items/bed_common.png', '', 'New bed spot', full ? 'No room: open the right side' : 'Comes with a Cozy box',
        `${e.spot_price} 🪙`, full || s.wallet.gold < e.spot_price, () => void act(onSpot)));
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
