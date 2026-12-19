// Shop overlay: food and toys, gold only (CLAUDE.md: paid currency never buys food, toys or odds).
import type { GameState } from './api';

export type ShopActions = {
  state: () => GameState;
  /** Buy one item (toys are also placed in the yard). Resolves with an error message or null. */
  onBuy: (slug: string, quantity: number) => Promise<string | null>;
};

const FOOD_PACK = 5;

export function openShop({ state, onBuy }: ShopActions): void {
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

  const render = () => {
    const s = state();
    box.replaceChildren();
    const title = document.createElement('p');
    title.textContent = 'Shop';
    const gold = document.createElement('small');
    gold.textContent = `Your gold: ${s.wallet.gold}`;
    box.append(title, gold);

    const owned = (slug: string) => s.inventory.find((i) => i.item === slug)?.count ?? 0;
    const inYard = (slug: string) => s.yard.some((y) => y.item === slug);
    const section = (label: string, type: string) => {
      const h = document.createElement('h3');
      h.textContent = label;
      box.append(h);
      for (const item of s.catalog.items.filter((i) => i.type === type && i.gold_price !== null)) {
        const row = document.createElement('div');
        row.className = 'shop-row';
        const img = document.createElement('img');
        img.src = `assets/items/${item.slug}.png`;
        img.alt = '';
        const name = document.createElement('span');
        const qty = type === 'food' ? FOOD_PACK : 1;
        const price = (item.gold_price ?? 0) * qty;
        name.textContent = type === 'food' ? `${item.name} ×${qty}  (have ${owned(item.slug)})` : item.name;
        const btn = document.createElement('button');
        btn.type = 'button';
        const placed = type === 'toy' && inYard(item.slug);
        btn.textContent = placed ? 'In yard' : `${price} gold`;
        btn.disabled = busy || placed || s.wallet.gold < price;
        btn.addEventListener('click', async () => {
          busy = true;
          message = '';
          render();
          message = (await onBuy(item.slug, qty)) ?? '';
          busy = false;
          render();
        });
        row.append(img, name, btn);
        box.append(row);
      }
    };
    section('Food', 'food');
    section('Toys (bring rarer cats)', 'toy');
    if (message) {
      const err = document.createElement('small');
      err.className = 'shop-error';
      err.textContent = message;
      box.append(err);
    }
    const row = document.createElement('div');
    const done = document.createElement('button');
    done.type = 'button';
    done.textContent = 'Close';
    done.addEventListener('click', close);
    row.append(done);
    box.append(row);
  };
  render();
}
