// Dress up a resident cat: one head item and one neck item, and which bed it sleeps in.
import { SLOTS, SLOT_TYPE, Slot } from './accessories';
import { tap } from './sfx';

export type DressState = {
  name: string;
  worn: Record<Slot | 'bed', string | null>;
  /** Items the player owns and nobody wears: slug -> count. */
  owned: Record<string, number>;
  names: Record<string, string>;
  types: Record<string, string>;
};

type Row = Slot | 'bed';
const ROWS: Row[] = [...SLOTS, 'bed'];
const ROW_LABEL: Record<Row, string> = { head: 'Head', neck: 'Neck', bed: 'Bed' };
const ROW_TYPE: Record<Row, string> = { ...SLOT_TYPE, bed: 'bed' };
const icon = (row: Row, slug: string) => (row === 'bed' ? `assets/items/${slug}.png` : `assets/accessories/icon_${slug}.webp`);
const EMPTY_HINT: Record<Row, string> = {
  head: 'Hats and bows are in the Shop (Accessories).',
  neck: 'Collars and scarves are in the Shop (Clothes).',
  bed: 'Better beds are in the Shop (Yard), or make them with Make.',
};

export function openDress(
  state: () => DressState,
  onWear: (slot: Row, item: string | null) => Promise<string | null>,
  onShop: () => void,
): void {
  if (document.querySelector('.name-dialog')) return;
  const wrap = document.createElement('div');
  wrap.className = 'name-dialog dress';
  const box = document.createElement('form');
  wrap.append(box);
  document.body.append(wrap);
  let busy = false;
  let message = '';
  const close = () => {
    tap();
    wrap.remove();
  };
  wrap.addEventListener('click', (e) => e.target === wrap && close());
  box.addEventListener('submit', (e) => e.preventDefault());

  const render = () => {
    const s = state();
    box.replaceChildren();
    const title = document.createElement('p');
    title.textContent = `Dress up ${s.name}`;
    box.append(title);
    for (const slot of ROWS) {
      const h = document.createElement('small');
      h.className = 'dress-slot';
      h.textContent = ROW_LABEL[slot];
      const row = document.createElement('section');
      row.className = 'dress-row';
      const items = Object.keys(s.types).filter((slug) => s.types[slug] === ROW_TYPE[slot] && (s.owned[slug] > 0 || s.worn[slot] === slug));
      const none = document.createElement('button');
      none.type = 'button';
      none.className = 'dress-item' + (s.worn[slot] === null ? ' on' : '');
      none.textContent = '∅';
      none.title = 'Nothing';
      none.disabled = busy;
      none.addEventListener('click', () => void wear(slot, null));
      if (slot !== 'bed') row.append(none); // a resident always sleeps somewhere
      for (const slug of items) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'dress-item' + (s.worn[slot] === slug ? ' on' : '');
        b.title = s.names[slug] ?? slug;
        b.disabled = busy;
        const img = document.createElement('img');
        img.src = icon(slot, slug);
        img.alt = s.names[slug] ?? slug;
        b.append(img);
        b.addEventListener('click', () => void wear(slot, slug));
        row.append(b);
      }
      box.append(h, row);
      if (!items.length || (slot === 'bed' && items.length === 1)) {
        const hint = document.createElement('small');
        hint.textContent = EMPTY_HINT[slot];
        box.append(hint);
      }
    }
    if (message) {
      const err = document.createElement('small');
      err.className = 'shop-error';
      err.textContent = message;
      box.append(err);
    }
    const actions = document.createElement('div');
    const shop = document.createElement('button');
    shop.type = 'button';
    shop.textContent = '🛍️ Shop';
    shop.addEventListener('click', () => {
      wrap.remove();
      onShop();
    });
    const done = document.createElement('button');
    done.type = 'submit';
    done.textContent = 'Done';
    done.addEventListener('click', close);
    actions.append(shop, done);
    box.append(actions);
  };

  const wear = async (slot: Row, item: string | null) => {
    if (busy || state().worn[slot] === item) return;
    tap();
    busy = true;
    render();
    message = (await onWear(slot, item)) ?? '';
    busy = false;
    render();
  };
  render();
}
