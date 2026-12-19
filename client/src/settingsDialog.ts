// Settings overlay: Player ID and account deletion (Google Play requires in-app deletion).
export type SettingsActions = { playerId: number; onDelete: () => Promise<void> };

export function openSettings({ playerId, onDelete }: SettingsActions): void {
  if (document.querySelector('.name-dialog')) return;
  const wrap = document.createElement('div');
  wrap.className = 'name-dialog';
  const box = document.createElement('form');
  const title = document.createElement('p');
  title.textContent = 'Settings';
  const id = document.createElement('small');
  id.textContent = `Player ID: ${playerId}`;
  const del = document.createElement('button');
  del.type = 'button';
  del.className = 'danger';
  del.textContent = 'Delete account and progress';
  const close = document.createElement('button');
  close.type = 'button';
  close.textContent = 'Close';
  const row = document.createElement('div');
  row.append(close);
  box.append(title, id, del, row);
  wrap.append(box);
  document.body.append(wrap);
  const done = () => wrap.remove();
  close.addEventListener('click', done);
  wrap.addEventListener('click', (e) => e.target === wrap && done());

  let armed = false;
  del.addEventListener('click', async () => {
    if (!armed) {
      armed = true;
      del.textContent = 'Tap again: this deletes your cats, gold and items forever';
      return;
    }
    del.disabled = true;
    del.textContent = 'Deleting…';
    try {
      await onDelete(); // reloads the page; keep the dialog until then
    } catch (e) {
      del.disabled = false;
      armed = false;
      del.textContent = `Could not delete: ${(e as Error).message}`;
    }
  });
}
