import { describe, expect, it } from 'vitest';
import { TOY_SPOTS, freeTile, spotForTile } from './toySpots';
import { rarityColor } from './rarity';

describe('toy spots', () => {
  it('maps tile (i, 0) to spot i', () => {
    expect(spotForTile({ x: 0, y: 0 })).toEqual(TOY_SPOTS[0]);
    expect(spotForTile({ x: 2, y: 3 })).toBeNull();
    expect(spotForTile({ x: 99, y: 0 })).toBeNull();
  });

  it('finds the first free tile and reports a full yard', () => {
    expect(freeTile([])).toEqual({ x: 0, y: 0 });
    expect(freeTile([{ x: 0, y: 0 }, { x: 2, y: 0 }])).toEqual({ x: 1, y: 0 });
    expect(freeTile(TOY_SPOTS.map((_, i) => ({ x: i, y: 0 })))).toBeNull();
  });
});

describe('rarity colours', () => {
  it('falls back to common', () => {
    expect(rarityColor('legendary')).not.toBe(rarityColor('common'));
    expect(rarityColor('nope')).toBe(rarityColor('common'));
  });
});
