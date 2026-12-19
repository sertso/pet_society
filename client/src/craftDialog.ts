// Blueprints: pick something to make, play the yarn game for tokens, enough tokens make the item.
import type { Api, Blueprint, Blueprints, MinigameResult } from './api';
import * as sfx from './sfx';
import { playYarn } from './yarnGame';

const icon = (b: Blueprint) =>
  b.type === 'bed' ? `assets/items/${b.item}.png` : `assets/accessories/icon_${b.item}.webp`;

/** Opt-in rewarded video for one token (only when the server has ads on). */
export type CraftAds = { left: () => number; daily: () => number; watch: () => Promise<string> };

export function openCraft(api: Api, onCrafted: () => void, ads?: CraftAds): void {
  if (document.querySelector('.name-dialog, .yarn-game')) return;
  const wrap = document.createElement('div');
  wrap.className = 'name-dialog shop craft';
  const box = document.createElement('form');
  wrap.append(box);
  document.body.append(wrap);
  box.addEventListener('submit', (e) => e.preventDefault());
  const close = () => {
    sfx.tap();
    wrap.remove();
  };
  wrap.addEventListener('click', (e) => e.target === wrap && close());
  let data: Blueprints | null = null;
  let message = '';
  let busy = false;

  const load = (p: Promise<Blueprints>) => {
    busy = true;
    render();
    p.then((d) => (data = d))
      .catch((e: Error) => (message = e.message))
      .finally(() => {
        busy = false;
        render();
      });
  };

  function play() {
    if (!data?.active) return;
    const bp = data.items.find((b) => b.item === data!.active)!;
    busy = true;
    message = '';
    render();
    api.startMinigame()
      .then((puzzle) => {
        wrap.style.display = 'none';
        playYarn(puzzle, bp.name, (pos) => api.minigameResult(puzzle.session, pos), (res) => {
          wrap.style.display = '';
          busy = false;
          if (res) afterGame(res, bp.name);
          render();
        });
      })
      .catch((e: Error) => {
        busy = false;
        message = e.message;
        render();
      });
  }

  function afterGame(res: MinigameResult, name: string) {
    data = res.blueprints;
    if (!res.won) message = 'Not quite untangled. Try again!';
    else if (res.practice) message = 'Nicely untangled! New tokens come tomorrow.';
    else if (res.crafted) {
      message = `You made the ${name}! 🎉 It is in your things now.`;
      sfx.coin();
      onCrafted();
    } else message = `+1 token for the ${name}: ${res.tokens} of ${res.needed}.`;
  }

  function render() {
    box.replaceChildren();
    const head = document.createElement('header');
    const title = document.createElement('p');
    title.textContent = 'Make things';
    const today = document.createElement('span');
    today.className = 'shop-gold';
    today.textContent = data ? `🧶 ${data.wins_today}/${data.daily_wins} today` : '…';
    const x = document.createElement('button');
    x.type = 'button';
    x.className = 'shop-close';
    x.textContent = '✕';
    x.addEventListener('click', close);
    head.append(title, today, x);
    let adRow: HTMLElement | null = null;
    if (ads && data?.active && ads.left() > 0) {
      const watch = document.createElement('button');
      watch.type = 'button';
      watch.className = 'ad-watch';
      watch.textContent = `▶ Watch a video: +1 token · ${ads.left()}/${ads.daily()} left`;
      watch.title = `Watch a short video for a token (${ads.left()} left today)`;
      watch.disabled = busy;
      watch.addEventListener('click', () => {
        busy = true;
        render();
        void ads.watch().then((msg) => {
          message = msg;
          return api.blueprints();
        }).then((d) => {
          data = d;
          if (message.includes('finished')) onCrafted();
        }).finally(() => {
          busy = false;
          render();
        });
      });
      adRow = document.createElement('div');
      adRow.className = 'craft-ad';
      adRow.append(watch);
    }
    const note = document.createElement('small');
    note.className = 'craft-note';
    note.textContent = message || 'Pick a blueprint, then untangle yarn. Each win is a token; collect enough to make the item.';
    const grid = document.createElement('section');
    grid.className = 'shop-grid';
    for (const b of data?.items ?? []) {
      const card = document.createElement('div');
      card.className = `shop-card${data?.active === b.item ? ' chosen' : ''}`;
      const pic = document.createElement('div');
      pic.className = 'shop-pic';
      const img = document.createElement('img');
      img.src = icon(b);
      img.alt = '';
      pic.append(img);
      const name = document.createElement('b');
      name.textContent = b.name;
      const bar = document.createElement('div');
      bar.className = 'craft-bar';
      const fill = document.createElement('i');
      fill.style.width = `${Math.round((100 * b.tokens) / b.needed)}%`;
      bar.append(fill);
      const count = document.createElement('small');
      count.textContent = `${b.tokens} / ${b.needed} tokens`;
      const btn = document.createElement('button');
      btn.type = 'button';
      const active = data?.active === b.item;
      const capped = !!data && data.wins_today >= data.daily_wins;
      btn.textContent = active ? (capped ? '▶ Play for fun' : '▶ Play') : 'Choose';
      btn.disabled = busy;
      btn.addEventListener('click', () => {
        sfx.tap();
        if (active) play();
        else load(api.chooseBlueprint(b.item));
      });
      card.append(pic, name, bar, count, btn);
      grid.append(card);
    }
    box.append(head, ...(adRow ? [adRow] : []), note, grid);
    grid.querySelector('.chosen')?.scrollIntoView({ block: 'nearest' });
  }

  load(api.blueprints());
}
