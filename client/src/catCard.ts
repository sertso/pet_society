// Tap a cat: a card with its name, bonding, a moving picture and what you can do with it.
import { tap } from './sfx';

export type CatCardInfo = {
  name: string;
  rarity: string;
  color: string;
  bonding: number;
  /** Draws animation frame `i` (looping) of the cat into the canvas. */
  drawFrame: (ctx: CanvasRenderingContext2D, i: number, size: number) => void;
  frames: number;
  fps: number;
  resident: boolean;
};

export type CatCardActions = {
  onPet: () => void;
  onRename?: () => void;
  onRelease?: () => Promise<string | null>;
  /** Residents only: opens the dress-up dialog. */
  onDress?: () => void;
};

export function openCatCard(info: CatCardInfo, actions: CatCardActions): void {
  if (document.querySelector('.name-dialog')) return;
  const wrap = document.createElement('div');
  wrap.className = 'name-dialog cat-card';
  const box = document.createElement('form');

  const head = document.createElement('header');
  const title = document.createElement('p');
  title.textContent = info.name;
  const hearts = document.createElement('span');
  hearts.className = 'cat-bond';
  hearts.textContent = `♥ ${info.bonding}/10`;
  head.append(title, hearts);
  if (actions.onRename) {
    title.title = 'Rename';
    title.addEventListener('click', () => {
      done();
      actions.onRename?.();
    });
  }
  const tag = document.createElement('small');
  tag.className = 'cat-tag';
  tag.style.background = info.color;
  tag.textContent = info.rarity;

  const size = 200;
  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = size * 2; // sharp on phones
  canvas.style.width = canvas.style.height = `${size}px`;
  const c2d = canvas.getContext('2d')!;
  let frame = 0;
  const timer = window.setInterval(() => {
    c2d.clearRect(0, 0, canvas.width, canvas.height);
    info.drawFrame(c2d, frame++ % info.frames, canvas.width);
  }, 1000 / info.fps);
  info.drawFrame(c2d, 0, canvas.width);

  const button = (label: string, cls: string, onClick: () => void, disabled = false) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = cls;
    b.textContent = label;
    b.disabled = disabled;
    b.addEventListener('click', () => {
      tap();
      onClick();
    });
    return b;
  };
  const grid = document.createElement('div');
  grid.className = 'cat-actions';
  grid.append(
    button('💛 Pet', 'pet', () => {
      done();
      actions.onPet();
    }),
    actions.onDress
      ? button('👗 Dress up', '', () => {
          done();
          actions.onDress?.();
        })
      : button('👗 Dress up', '', () => undefined, true),
  );
  if (info.resident && actions.onRelease) {
    let armed = false;
    const rel = button('👋 Let go', 'danger', async () => {
      if (!armed) {
        armed = true;
        rel.textContent = `Tap again: ${info.name} leaves the yard`;
        return;
      }
      rel.disabled = true;
      const err = await actions.onRelease!();
      if (err) {
        rel.textContent = err;
        return;
      }
      done();
    });
    grid.append(rel);
  }
  const close = button('Close', '', () => done());
  grid.append(close);

  box.append(head, tag, canvas, grid);
  wrap.append(box);
  document.body.append(wrap);
  const done = () => {
    window.clearInterval(timer);
    wrap.remove();
  };
  wrap.addEventListener('click', (e) => e.target === wrap && done());
}

/** No free bed for a cat that wants to stay: let one of your cats go, or not now. */
export function openNoRoom(opts: {
  name: string;
  hasBedRoom: boolean;
  residents: { slug: string; name: string }[];
  onRelease: (slug: string) => Promise<string | null>;
  onShop: () => void;
}): void {
  if (document.querySelector('.name-dialog')) return;
  const wrap = document.createElement('div');
  wrap.className = 'name-dialog';
  const box = document.createElement('form');
  const title = document.createElement('p');
  title.textContent = `${opts.name} wants to live here!`;
  const text = document.createElement('small');
  text.textContent = opts.hasBedRoom
    ? `There is no free bed spot. Open one in the Shop (Yard) before you collect the coin, or ${opts.name} loses 1 ♥ and goes home.`
    : `Every bed is taken. Let one of your cats go to make room, or ${opts.name} loses 1 ♥ and goes home.`;
  box.append(title, text);
  const list = document.createElement('div');
  list.className = 'cat-actions';
  const done = () => wrap.remove();
  if (opts.hasBedRoom) {
    const shop = document.createElement('button');
    shop.type = 'button';
    shop.className = 'pet';
    shop.textContent = '🛏️ Open the Shop';
    shop.addEventListener('click', () => {
      done();
      opts.onShop();
    });
    list.append(shop);
  } else {
    for (const r of opts.residents) {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = `👋 Let ${r.name} go`;
      b.addEventListener('click', async () => {
        b.disabled = true;
        const err = await opts.onRelease(r.slug);
        if (err) b.textContent = err;
        else done();
      });
      list.append(b);
    }
  }
  const later = document.createElement('button');
  later.type = 'button';
  later.textContent = 'Not now';
  later.addEventListener('click', done);
  list.append(later);
  box.append(list);
  wrap.append(box);
  document.body.append(wrap);
}
