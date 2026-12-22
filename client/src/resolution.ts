// The game is laid out in 390 x 844 units, but drawn at the phone's real pixels: the canvas is
// RENDER_SCALE times bigger and both cameras zoom in by the same factor.
export const W = 390;
export const H = 844;

/** Sharper than 3x is not visible on a phone and only costs GPU time. */
export const MAX_RENDER_SCALE = 3;

/** Canvas pixels per game unit so that one canvas pixel is one screen pixel. */
export function renderScale(cssWidth: number, cssHeight: number, dpr: number): number {
  const fit = Math.min(cssWidth / W, cssHeight / H); // same as Phaser.Scale.FIT
  const s = fit * (dpr || 1);
  if (!Number.isFinite(s) || s <= 0) return 2;
  return Math.min(MAX_RENDER_SCALE, Math.max(1, s));
}

const inBrowser = typeof window !== 'undefined';
const RAW = inBrowser ? renderScale(window.innerWidth || screen.width, window.innerHeight || screen.height, window.devicePixelRatio) : 1;
/** Whole canvas pixels: the width is rounded and the scale follows from it. */
export const RENDER_SCALE = Math.round(W * RAW) / W;
export const CANVAS_SIZE = { width: Math.round(W * RENDER_SCALE), height: Math.round(H * RENDER_SCALE) };
