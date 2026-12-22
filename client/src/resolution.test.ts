import { describe, expect, it } from 'vitest';
import { MAX_RENDER_SCALE, renderScale } from './resolution';

describe('renderScale', () => {
  it('matches the real pixels of a phone', () => {
    expect(renderScale(390, 844, 2)).toBeCloseTo(2);
    // 360 x 800 at 2.5: the width limits the fit
    expect(renderScale(360, 800, 2.5)).toBeCloseTo((360 / 390) * 2.5);
  });
  it('is limited on very dense screens', () => {
    expect(renderScale(412, 915, 4)).toBe(MAX_RENDER_SCALE);
  });
  it('never drops below the layout size or breaks on an unknown window', () => {
    expect(renderScale(200, 400, 1)).toBe(1);
    expect(renderScale(0, 0, 3)).toBe(2);
    expect(renderScale(NaN, 844, 3)).toBe(2);
  });
});
