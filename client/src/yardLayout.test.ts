import { describe, expect, it } from 'vitest';
import { LSTEP, RSTEP, yardLayout } from './yardLayout';

describe('yard layout', () => {
  it('has one bowl and the starter bed spot in the base yard', () => {
    const l = yardLayout({ left: 0, right: 0 });
    expect(l.variant).toBe('L0R0');
    expect(l.bowls).toHaveLength(1);
    expect(l.bedSpots[0]).toEqual({ x: -1.8, y: 1.6 });
    expect(l.bowls[0].path.at(-1)).toEqual(l.bowls[0].eat);
  });

  it('puts each left bowl and each right bed spot on its own new strip', () => {
    const l = yardLayout({ left: 3, right: 3 });
    expect(l.variant).toBe('L3R3');
    expect(l.bowls).toHaveLength(4);
    l.bowls.slice(1).forEach((b, i) => {
      expect(b.bowl.y).toBeLessThan(-3 - LSTEP * i);
      expect(b.bowl.y).toBeGreaterThan(-3 - LSTEP * (i + 1));
    });
    l.bedSpots.slice(1, 4).forEach((p, i) => {
      expect(p.x).toBeGreaterThan(3 + RSTEP * i);
      expect(p.x).toBeLessThan(3 + RSTEP * (i + 1));
    });
    expect(l.gateX).toBeGreaterThan(yardLayout({ left: 0, right: 0 }).gateX);
  });

  it('starts every path outside the gate and clamps steps', () => {
    const l = yardLayout({ left: 9, right: 2 });
    expect(l.variant).toBe('L3R2');
    for (const b of l.bowls) expect(b.path[0].x).toBeGreaterThan(l.outsideX);
  });
});
