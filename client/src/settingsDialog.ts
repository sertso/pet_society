import { setSoundOn, soundOn } from './sfx';

// Settings overlay: Player ID and account deletion (Google Play requires in-app deletion).
export type SettingsActions = { playerId: number; server: string; onServer: () => void; onDelete: () => Promise<void> };

export function openSettings({ playerId, server, onServer, onDelete }: SettingsActions): void {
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
  const srv = document.createElement('button');
  srv.type = 'button';
  srv.textContent = `Server: ${server}`;
  srv.style.width = '100%';
  srv.style.marginBottom = '10px';
  srv.addEventListener('click', () => {
    wrap.remove();
    onServer();
  });
  const sound = document.createElement('button');
  sound.type = 'button';
  sound.style.width = '100%';
  sound.style.marginBottom = '10px';
  const label = () => (sound.textContent = `Sound: ${soundOn() ? 'on' : 'off'}`);
  label();
  sound.addEventListener('click', () => {
    setSoundOn(!soundOn());
    label();
  });
  const close = document.createElement('button');
  close.type = 'button';
  close.textContent = 'Close';
  const row = document.createElement('div');
  row.append(close);
  box.append(title, id, sound, srv, del, row);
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
