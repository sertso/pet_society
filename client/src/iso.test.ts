import { describe, expect, it } from 'vitest';
import { facing, project } from './iso';

describe('iso projection', () => {
  it('puts the target at the origin', () => {
    const p = project({ x: 1, y: 2, z: 0.5 }, { x: 1, y: 2, z: 0.5 }, 100);
    expect(p.x).toBeCloseTo(0);
    expect(p.y).toBeCloseTo(0);
  });
  it('moves +X to the lower right and +Z straight up', () => {
    const px = project({ x: 1, y: 0 }, { x: 0, y: 0 }, 100);
    expect(px.x).toBeGreaterThan(0);
    expect(px.y).toBeGreaterThan(0);
    const pz = project({ x: 0, y: 0, z: 1 }, { x: 0, y: 0 }, 100);
    expect(pz.x).toBeCloseTo(0);
    expect(pz.y).toBeLessThan(0);
  });
  it('picks rendered directions and mirrors for the other two', () => {
    expect(facing(-1, 0)).toEqual({ dir: 'W', flip: false });
    expect(facing(1, 0)).toEqual({ dir: 'S', flip: true });
    expect(facing(0, -1)).toEqual({ dir: 'S', flip: false });
    expect(facing(0, 1)).toEqual({ dir: 'W', flip: true });
  });
});
