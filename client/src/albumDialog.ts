// Album: every cat in the game. Cats with bonding >= reveal_at show their picture and progress; the rest are
// silhouettes with a hint about the toy they love (placing it brings them more often).
import type { AlbumCat } from './api';
import { rarityColor, rarityLabel } from './rarity';
import { tap } from './sfx';

const THUMB = 84;

/** Draws the thumbnail, or a soft silhouette of it for an unseen cat. */
function thumb(c: AlbumCat): HTMLCanvasElement {
  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = THUMB * 2;
  canvas.style.width = canvas.style.height = `${THUMB}px`;
  const ctx = canvas.getContext('2d')!;
  const img = new Image();
  img.onload = () => {
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    if (!c.seen) {
      ctx.globalCompositeOperation = 'source-in';
      ctx.fillStyle = '#8f7a68';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
    }
  };
  img.src = `assets/cats/thumbs/${c.cat}.webp`;
  return canvas;
}

export function openAlbum(load: () => Promise<{ cats: AlbumCat[]; seen: number; total: number }>): void {
  if (document.querySelector('.name-dialog')) return;
  const wrap = document.createElement('div');
  wrap.className = 'name-dialog album';
  const box = document.createElement('form');
  const head = document.createElement('header');
  const title = document.createElement('p');
  title.textContent = 'Album';
  const count = document.createElement('span');
  count.className = 'shop-gold';
  count.textContent = '…';
  const x = document.createElement('button');
  x.type = 'button';
  x.className = 'shop-close';
  x.textContent = '✕';
  head.append(title, count, x);
  const grid = document.createElement('section');
  grid.className = 'album-grid';
  box.append(head, grid);
  wrap.append(box);
  document.body.append(wrap);

  const close = () => {
    tap();
    wrap.remove();
  };
  x.addEventListener('click', close);
  wrap.addEventListener('click', (e) => e.target === wrap && close());
  box.addEventListener('submit', (e) => e.preventDefault());

  load()
    .then((album) => {
      count.textContent = `🐾 ${album.seen}/${album.total}`;
      for (const c of album.cats) {
        const card = document.createElement('div');
        card.className = 'album-card' + (c.seen ? '' : ' unseen');
        card.style.borderColor = rarityColor(c.rarity);
        const name = document.createElement('b');
        name.textContent = c.seen ? (c.name ?? c.cat) : '???';
        const sub = document.createElement('small');
        if (!c.seen) {
          // Revealed at reveal_at bonding; until then a hint (and progress once it has visited).
          const hint = c.favorite_name ? `Loves the ${c.favorite_name.toLowerCase()}` : rarityLabel(c.rarity);
          sub.textContent = c.bonding > 0 ? `${hint} · ♥ ${Math.round(c.bonding * 10) / 10}/${c.reveal_at}` : hint;
        } else if (c.status === 'bonded') {
          sub.textContent = `🏠 lives here · ♥ ${Math.round(c.bonding * 10) / 10}`;
        } else {
          sub.textContent = `♥ ${Math.round(c.bonding * 10) / 10}/10 · ${c.visits} ${c.visits === 1 ? 'visit' : 'visits'}`;
        }
        const tag = document.createElement('i');
        tag.style.background = rarityColor(c.rarity);
        tag.textContent = rarityLabel(c.rarity);
        card.append(thumb(c), name, tag, sub);
        grid.append(card);
      }
    })
    .catch((e: Error) => {
      count.textContent = '';
      const err = document.createElement('small');
      err.className = 'shop-error';
      err.textContent = e.message;
      grid.append(err);
    });
}
