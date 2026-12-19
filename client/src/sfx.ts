// Sound effects and music. Recorded CC0 sounds (public/assets/audio, see CREDITS.md there) play
// through Web Audio; until a file has loaded, a small synthesized stand-in plays instead.
const KEY = 'porchlings.sound';
const MUSIC_KEY = 'porchlings.music';
let ctx: AudioContext | null = null;

const BASE = `${import.meta.env.BASE_URL}assets/audio/`;
const FILES: Record<string, string[]> = {
  meow: ['meow_1', 'meow_2', 'meow_3', 'meow_4', 'meow_5'],
  purr: ['purr'],
  crunch: ['crunch_1', 'crunch_2', 'crunch_3', 'crunch_4', 'crunch_5', 'crunch_6', 'crunch_7'],
  coin: ['coin_1', 'coin_2', 'coin_3'],
  pop: ['pop_1', 'pop_2'],
  tap: ['tap'],
  chime: ['chime'],
  music: ['music_catmint'],
};
const buffers = new Map<string, AudioBuffer>();
let loading = false;
let musicSrc: AudioBufferSourceNode | null = null;
let musicGain: GainNode | null = null;
const MUSIC_VOLUME = 0.35;

function loadAll(a: AudioContext) {
  if (loading) return;
  loading = true;
  // Short effects first, the music last. A file that failed (offline) is tried again on the next tap.
  const names = Object.entries(FILES).flatMap(([k, v]) => (k === 'music' ? [] : v)).concat(FILES.music);
  void (async () => {
    for (const name of names) {
      if (buffers.has(name)) continue;
      try {
        const res = await fetch(`${BASE}${name}.mp3`);
        if (!res.ok) continue;
        buffers.set(name, await a.decodeAudioData(await res.arrayBuffer()));
        if (name === FILES.music[0]) syncMusic();
      } catch {
        // Missing or undecodable file: the synthesized stand-in keeps playing.
      }
    }
    loading = false;
  })();
}

function pick(kind: string): AudioBuffer | null {
  const ready = FILES[kind].map((n) => buffers.get(n)).filter((b): b is AudioBuffer => !!b);
  return ready.length ? ready[Math.floor(Math.random() * ready.length)] : null;
}

/** Plays a recorded sound; false when it is not loaded yet. */
function play(kind: string, { rate = 1, gain = 1, at = 0, seconds = 0 } = {}): boolean {
  const a = audio();
  const buf = a && pick(kind);
  if (!a || !buf) return false;
  const src = a.createBufferSource();
  src.buffer = buf;
  src.playbackRate.value = rate;
  const g = a.createGain();
  const t = a.currentTime + at;
  g.gain.value = gain;
  if (seconds > 0) {
    src.loop = true;
    g.gain.setValueAtTime(gain, t + Math.max(0, seconds - 0.4));
    g.gain.linearRampToValueAtTime(0.0001, t + seconds);
  }
  src.connect(g).connect(a.destination);
  src.start(t);
  if (seconds > 0) src.stop(t + seconds);
  return true;
}

export function musicOn(): boolean {
  return localStorage.getItem(MUSIC_KEY) !== 'off';
}

export function setMusicOn(on: boolean) {
  localStorage.setItem(MUSIC_KEY, on ? 'on' : 'off');
  syncMusic();
}

/** Starts or stops the background loop to match the settings. */
function syncMusic() {
  const a = ctx;
  if (!a) return;
  if (!soundOn() || !musicOn()) {
    if (musicSrc && musicGain) {
      const g = musicGain.gain;
      g.cancelScheduledValues(a.currentTime);
      g.setValueAtTime(g.value, a.currentTime);
      g.setTargetAtTime(0.0001, a.currentTime, 0.3);
      musicSrc.stop(a.currentTime + 1.5);
    }
    musicSrc = null;
    musicGain = null;
    return;
  }
  const buf = buffers.get(FILES.music[0]);
  if (a.state !== 'running' || musicSrc || !buf) return; // paused for now: keep the loop as it is
  musicSrc = a.createBufferSource();
  musicSrc.buffer = buf;
  musicSrc.loop = true;
  musicSrc.loopEnd = Math.max(0, buf.duration - 0.05); // skip the mp3 tail padding
  musicGain = a.createGain();
  musicGain.gain.setValueAtTime(0.0001, a.currentTime);
  musicGain.gain.linearRampToValueAtTime(MUSIC_VOLUME, a.currentTime + 3);
  musicSrc.connect(musicGain).connect(a.destination);
  musicSrc.start();
}

export function soundOn(): boolean {
  return localStorage.getItem(KEY) !== 'off';
}

export function setSoundOn(on: boolean) {
  localStorage.setItem(KEY, on ? 'on' : 'off');
  syncMusic();
}

/** Browsers only start audio after a user gesture: call from the first tap. */
export function unlockAudio() {
  if (!ctx) {
    const AC = window.AudioContext ?? (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
    if (!AC) return;
    ctx = new AC();
  }
  loadAll(ctx);
  if (ctx.state === 'suspended') void ctx.resume().then(syncMusic);
  else syncMusic();
}

// Quiet the music while the app is in the background.
document.addEventListener('visibilitychange', () => {
  if (!ctx) return;
  if (document.hidden) void ctx.suspend();
  else void ctx.resume().then(syncMusic);
});

function audio(): AudioContext | null {
  return soundOn() && ctx && ctx.state === 'running' ? ctx : null;
}

function noise(a: AudioContext, seconds: number) {
  const buf = a.createBuffer(1, Math.ceil(a.sampleRate * seconds), a.sampleRate);
  const d = buf.getChannelData(0);
  for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
  const src = a.createBufferSource();
  src.buffer = buf;
  return src;
}

function envelope(a: AudioContext, t: number, attack: number, hold: number, release: number, peak: number) {
  const g = a.createGain();
  g.gain.setValueAtTime(0.0001, t);
  g.gain.exponentialRampToValueAtTime(peak, t + attack);
  g.gain.setValueAtTime(peak, t + attack + hold);
  g.gain.exponentialRampToValueAtTime(0.0001, t + attack + hold + release);
  g.connect(a.destination);
  return g;
}

/** A short cartoon meow; pitch > 1 for small/young voices. */
export function meow(pitch = 1) {
  if (play('meow', { rate: 0.9 + (pitch - 1) * 0.6 })) return;
  const a = audio();
  if (!a) return;
  const t = a.currentTime;
  const osc = a.createOscillator();
  osc.type = 'sawtooth';
  const f = 480 * pitch;
  osc.frequency.setValueAtTime(f, t);
  osc.frequency.linearRampToValueAtTime(f * 1.65, t + 0.16);
  osc.frequency.linearRampToValueAtTime(f * 1.1, t + 0.5);
  const out = envelope(a, t, 0.04, 0.3, 0.2, 0.18);
  for (const [freq, q, gain] of [[950, 6, 1], [2100, 8, 0.6], [3300, 10, 0.25]]) {
    const bp = a.createBiquadFilter();
    bp.type = 'bandpass';
    bp.frequency.setValueAtTime(freq * 0.8, t);
    bp.frequency.linearRampToValueAtTime(freq, t + 0.2); // "mi-aow": the mouth opens
    bp.Q.value = q;
    const g = a.createGain();
    g.gain.value = gain;
    osc.connect(bp).connect(g).connect(out);
  }
  osc.start(t);
  osc.stop(t + 0.6);
}

export function purr(seconds = 1.8) {
  if (play('purr', { seconds, gain: 0.9 })) return;
  const a = audio();
  if (!a) return;
  const t = a.currentTime;
  const src = noise(a, seconds);
  const lp = a.createBiquadFilter();
  lp.type = 'lowpass';
  lp.frequency.value = 260;
  const am = a.createGain();
  am.gain.value = 0;
  const lfo = a.createOscillator();
  lfo.frequency.value = 24;
  const depth = a.createGain();
  depth.gain.value = 0.5;
  lfo.connect(depth).connect(am.gain);
  const bias = a.createConstantSource();
  bias.offset.value = 0.5;
  bias.connect(am.gain);
  src.connect(lp).connect(am).connect(envelope(a, t, 0.2, seconds - 0.6, 0.4, 0.5));
  for (const n of [src, lfo, bias]) {
    n.start(t);
    n.stop(t + seconds);
  }
}

export function crunch(times = 6) {
  if (buffers.size && pick('crunch')) {
    // Recorded bites are longer than the synth clicks: at most 4 of them.
    for (let i = 0; i < Math.min(times, 4); i++) play('crunch', { at: i * 0.45, gain: 0.8, rate: 0.95 + Math.random() * 0.1 });
    return;
  }
  const a = audio();
  if (!a) return;
  for (let i = 0; i < times; i++) {
    const t = a.currentTime + i * 0.34 + Math.random() * 0.06;
    const src = noise(a, 0.08);
    const bp = a.createBiquadFilter();
    bp.type = 'bandpass';
    bp.frequency.value = 1800 + Math.random() * 900;
    bp.Q.value = 1.5;
    src.connect(bp).connect(envelope(a, t, 0.005, 0.02, 0.05, 0.25));
    src.start(t);
  }
}

function ping(freqs: number[], gap: number, peak = 0.2, type: OscillatorType = 'sine') {
  const a = audio();
  if (!a) return;
  freqs.forEach((f, i) => {
    const t = a.currentTime + i * gap;
    const o = a.createOscillator();
    o.type = type;
    o.frequency.value = f;
    o.connect(envelope(a, t, 0.005, 0.02, 0.35, peak));
    o.start(t);
    o.stop(t + 0.45);
  });
}

export const coin = () => play('coin', { gain: 0.7 }) || ping([1318, 1976], 0.08, 0.16);
export const heart = () => {
  if (play('pop', { gain: 0.6, rate: 1.2 })) play('pop', { gain: 0.5, rate: 1.4, at: 0.12 });
  else ping([784, 988, 1175], 0.09, 0.1, 'triangle');
};
export const tap = () => play('tap', { gain: 0.6 }) || ping([660], 0, 0.06, 'triangle');
export const chime = () => play('chime', { gain: 0.6 }) || ping([523, 659, 784, 1047], 0.1, 0.12, 'triangle');
