import { musicOn, setMusicOn, setSoundOn, soundOn } from './sfx';

// Settings overlay: Player ID and account deletion (Google Play requires in-app deletion).
export type GoogleLink =
  | { status: 'linked' }
  | { status: 'cancelled' }
  /** That Google account already has a yard: the player may switch to it. */
  | { status: 'in_use' };

export type SettingsActions = {
  playerId: number;
  server: string;
  onServer: () => void;
  onDelete: () => Promise<void>;
  /** Omitted where Google sign-in is not available (web dev build). */
  google?: { linked: boolean; onLink: () => Promise<GoogleLink>; onSwitch: () => Promise<void> };
  /** Reopens the ad consent choices; only where the consent rules ask for it. */
  onAdPrivacy?: () => Promise<void>;
};

export function openSettings({ playerId, server, onServer, onDelete, google, onAdPrivacy }: SettingsActions): void {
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
  const music = document.createElement('button');
  music.type = 'button';
  music.style.width = '100%';
  music.style.marginBottom = '10px';
  const musicLabel = () => (music.textContent = `Music: ${musicOn() ? 'on' : 'off'}`);
  musicLabel();
  music.addEventListener('click', () => {
    setMusicOn(!musicOn());
    musicLabel();
  });
  const googleBtn = document.createElement('button');
  googleBtn.type = 'button';
  googleBtn.className = 'google';
  const googleNote = document.createElement('small');
  googleNote.className = 'google-note';
  if (google?.linked) {
    googleBtn.textContent = '✓ Saved to your Google account';
    googleBtn.disabled = true;
  } else {
    googleBtn.textContent = 'Sign in with Google';
    googleNote.textContent = 'Keeps your cats safe if you change phones or reinstall the game.';
  }
  let canSwitch = false;
  googleBtn.addEventListener('click', async () => {
    if (!google) return;
    googleBtn.disabled = true;
    try {
      if (canSwitch) {
        googleBtn.textContent = 'Loading your yard…';
        await google.onSwitch(); // reloads the game
        return;
      }
      googleBtn.textContent = 'Signing in…';
      const res = await google.onLink();
      if (res.status === 'linked') {
        googleBtn.textContent = '✓ Saved to your Google account';
        googleNote.textContent = 'Sign in with the same account on a new phone to get your cats back.';
        return;
      }
      if (res.status === 'in_use') {
        canSwitch = true;
        googleBtn.textContent = 'Load my saved yard';
        googleNote.textContent = 'This Google account already has a yard. Load it? The yard on this phone now will be left behind.';
      } else {
        googleBtn.textContent = 'Sign in with Google';
      }
      googleBtn.disabled = false;
    } catch (e) {
      googleBtn.disabled = false;
      googleBtn.textContent = canSwitch ? 'Load my saved yard' : 'Sign in with Google';
      googleNote.textContent = (e as Error).message;
    }
  });

  const close = document.createElement('button');
  close.type = 'button';
  close.textContent = 'Close';
  const row = document.createElement('div');
  row.append(close);
  box.append(title, id);
  if (google) box.append(googleBtn, googleNote);
  box.append(sound, music);
  if (onAdPrivacy) {
    const privacy = document.createElement('button');
    privacy.type = 'button';
    privacy.style.width = '100%';
    privacy.style.marginBottom = '10px';
    privacy.textContent = 'Ad privacy choices';
    privacy.addEventListener('click', () => {
      wrap.remove();
      void onAdPrivacy().catch(() => undefined);
    });
    box.append(privacy);
  }
  // Play User Data policy: the privacy policy must be reachable from inside the app.
  // Capacitor opens links to other hosts in the system browser.
  const policy = document.createElement('a');
  policy.href = `${server.replace(/\/+$/, '')}/privacy`;
  policy.target = '_blank';
  policy.rel = 'noopener';
  policy.textContent = 'Privacy Policy';
  policy.className = 'policy-link';
  policy.style.display = 'block';
  policy.style.textAlign = 'center';
  policy.style.margin = '0 0 10px';
  box.append(srv, policy, del, row);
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
