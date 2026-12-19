import { describe, expect, it } from 'vitest';
import { yardLayout } from './yardLayout';

describe('yard layout', () => {
  it('has one bowl and six rest spots in the base yard', () => {
    const l = yardLayout({ left: false, right: false });
    expect(l.variant).toBe('base');
    expect(l.bowls).toHaveLength(1);
    expect(l.restSpots).toHaveLength(6);
    expect(l.bowls[0].path.at(-1)).toEqual(l.bowls[0].eat);
  });

  it('adds a bowl on the left and rest spots on the right', () => {
    expect(yardLayout({ left: true, right: false }).bowls).toHaveLength(2);
    const both = yardLayout({ left: true, right: true });
    expect(both.variant).toBe('both');
    expect(both.restSpots).toHaveLength(12);
    expect(both.gateX).toBeGreaterThan(yardLayout({ left: false, right: false }).gateX);
    expect(both.maxRight - both.minRight).toBeGreaterThan(8);
  });

  it('starts every path outside the gate', () => {
    for (const b of yardLayout({ left: true, right: true }).bowls) {
      expect(b.path[0].x).toBeGreaterThan(yardLayout({ left: true, right: true }).outsideX);
    }
  });
});
