// Tap a cat that lives in the yard: who it is and what you can do with it.
export type CatCardInfo = { name: string; rarity: string; bonding: number; color: string };

export function openCatCard(info: CatCardInfo, onRename: () => void): void {
  if (document.querySelector('.name-dialog')) return;
  const wrap = document.createElement('div');
  wrap.className = 'name-dialog';
  const box = document.createElement('form');
  const title = document.createElement('p');
  title.textContent = info.name;
  const tag = document.createElement('small');
  tag.className = 'cat-tag';
  tag.style.background = info.color;
  tag.textContent = `${info.rarity} · ♥ ${info.bonding}/10`;
  const row = document.createElement('div');
  const rename = document.createElement('button');
  rename.type = 'button';
  rename.textContent = 'Rename';
  const close = document.createElement('button');
  close.type = 'button';
  close.textContent = 'Close';
  row.append(rename, close);
  box.append(title, tag, row);
  wrap.append(box);
  document.body.append(wrap);
  const done = () => wrap.remove();
  close.addEventListener('click', done);
  wrap.addEventListener('click', (e) => e.target === wrap && done());
  rename.addEventListener('click', () => {
    done();
    onRename();
  });
}
