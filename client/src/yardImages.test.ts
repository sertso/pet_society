import { openSync, readSync, closeSync, readdirSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { YARD } from './iso';
import { variantKey } from './yardLayout';

const DIR = 'public/assets/yard';

/** Width and height from the header of a webp with transparency (VP8X chunk). */
function webpSize(file: string): [number, number] {
  const b = Buffer.alloc(30);
  const fd = openSync(file, 'r');
  readSync(fd, b, 0, 30, 0);
  closeSync(fd);
  expect(b.toString('latin1', 12, 16)).toBe('VP8X');
  return [b.readUIntLE(24, 3) + 1, b.readUIntLE(27, 3) + 1];
}

describe('yard images', () => {
  const sides = [0, 1, 2, 3];
  const names = sides.flatMap((l) => sides.flatMap((r) => [`front_${variantKey(l, r)}.webp`, `yard_${variantKey(l, r)}.webp`]));

  it('has both layers of every expansion', () => {
    expect(readdirSync(DIR).sort()).toEqual([...names].sort());
  });

  it.each(names)('%s is rendered at the scale the client expects', (name) => {
    // render_yard.py: 2048 x 1840 px at 1200 px per YARD.ortho world units
    expect(webpSize(`${DIR}/${name}`)).toEqual([(2048 * YARD.size) / 1200, (1840 * YARD.size) / 1200]);
  });
});
