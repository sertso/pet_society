// Toys sit on fixed spots of the yard render. The server stores a tile (x, y); the client uses
// tile (i, 0) for spot i so a placed toy always lands on the same free patch of grass.
export const TOY_SPOTS = [
  { x: 1.6, y: 1.4 },
  { x: 0.2, y: 2.3 },
  { x: -1.0, y: -1.2 },
  { x: 2.3, y: -2.3 },
  { x: -2.1, y: 0.2 },
  { x: -0.3, y: -2.3 },
];

export type Placed = { x: number; y: number };

/** World position for a placed tile, or null if the tile is not one of the toy spots. */
export function spotForTile(tile: Placed): { x: number; y: number } | null {
  if (tile.y !== 0) return null;
  return TOY_SPOTS[tile.x] ?? null;
}

/** First free tile for a new toy, or null when every spot is taken. */
export function freeTile(placed: Placed[]): Placed | null {
  for (let i = 0; i < TOY_SPOTS.length; i++) {
    if (!placed.some((p) => p.x === i && p.y === 0)) return { x: i, y: 0 };
  }
  return null;
}
