import { describe, expect, it } from 'vitest';
import { crossingEdges, solved, type Edge, type Pt } from './yarn';

describe('yarn rules', () => {
  const edges: Edge[] = [[0, 1], [2, 3]];
  it('finds crossing strands', () => {
    const x: Pt[] = [[0.1, 0.1], [0.9, 0.9], [0.1, 0.9], [0.9, 0.1]];
    expect([...crossingEdges(x, edges)]).toEqual([0, 1]);
    expect(solved(x, edges)).toBe(false);
  });
  it('accepts parallel strands, and ignores strands that share a ball', () => {
    expect(solved([[0.1, 0.1], [0.9, 0.1], [0.1, 0.5], [0.9, 0.5]], edges)).toBe(true);
    expect(solved([[0.5, 0.5], [0.1, 0.1], [0.9, 0.1]], [[0, 1], [0, 2]])).toBe(true);
  });
  it('rejects balls on top of each other or lying on a strand', () => {
    expect(solved([[0.1, 0.1], [0.9, 0.1], [0.11, 0.1], [0.5, 0.9]], edges)).toBe(false);
    expect(solved([[0.1, 0.1], [0.9, 0.1], [0.5, 0.105], [0.5, 0.9]], edges)).toBe(false);
  });
});
