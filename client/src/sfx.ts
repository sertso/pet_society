// Small synthesized sound effects (Web Audio, no files): meow, purr, eating, coin, hearts, taps.
// Placeholders until recorded sounds are licensed; switch off in Settings.
const KEY = 'porchlings.sound';
let ctx: AudioContext | null = null;

export function soundOn(): boolean {
  return localStorage.getItem(KEY) !== 'off';
}

export function setSoundOn(on: boolean) {
  localStorage.setItem(KEY, on ? 'on' : 'off');
}

/** Browsers only start audio after a user gesture: call from the first tap. */
export function unlockAudio() {
  if (!ctx) {
    const AC = window.AudioContext ?? (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
    if (!AC) return;
    ctx = new AC();
  }
  if (ctx.state === 'suspended') void ctx.resume();
}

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

export const coin = () => ping([1318, 1976], 0.08, 0.16);
export const heart = () => ping([784, 988, 1175], 0.09, 0.1, 'triangle');
export const tap = () => ping([660], 0, 0.06, 'triangle');
export const chime = () => ping([523, 659, 784, 1047], 0.1, 0.12, 'triangle');
