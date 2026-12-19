// Where things are on the yard render for each expansion (art/blender/yard_test_scene.py --game).
// World units are Blender metres; left grows the plot toward -Y, right toward +X (EXT each).
export type Pt = { x: number; y: number };
/** left/right: the side's ground is open; bowls: food bowls (1 + left steps), up to 4. */
export type Expansion = { left: boolean; right: boolean; bowls?: number };

const EXT = 2.5;

// Bed spots, in the order they open: the starter spot, then one per right-side step (max 3).
// The rest are only for players from before the step rules who kept more residents.
const BASE_BEDS: Pt[] = [{ x: -1.8, y: 1.6 }, { x: 0.6, y: 1.8 }, { x: -2.1, y: -0.6 }, { x: 1.6, y: 0.3 }];
const RIGHT_BEDS: Pt[] = [{ x: 3.3, y: 2.0 }, { x: 3.1, y: 0.7 }, { x: 2.9, y: -1.8 }, { x: 4.0, y: -1.9 }];
// Open grass where residents like to stroll.
const BASE_WANDER: Pt[] = [{ x: 0.2, y: 0.7 }, { x: -0.9, y: 0.1 }, { x: 1.0, y: -1.5 }, { x: -1.6, y: -1.4 }, { x: 0.9, y: 1.0 }, { x: -0.6, y: -1.9 }];
const RIGHT_WANDER: Pt[] = [{ x: 4.0, y: 0.1 }, { x: 4.0, y: -1.4 }, { x: 3.3, y: 1.2 }];

export type Bowl = { bowl: Pt; eat: Pt; coin: Pt; path: Pt[] };

export type YardLayout = {
  variant: 'base' | 'left' | 'right' | 'both';
  /** x of the gate fence; cats beyond `outsideX` draw in front of the front fence overlay. */
  gateX: number;
  outsideX: number;
  bowls: Bowl[];
  bedSpots: Pt[];
  wander: Pt[];
  /** World extent along the screen's horizontal axis ((x + y) / √2), for camera bounds. */
  minRight: number;
  maxRight: number;
};

export function yardLayout(e: Expansion): YardLayout {
  const xMax = 3 + (e.right ? EXT : 0);
  const yMin = -3 - (e.left ? EXT : 0);
  const gateX = xMax - 0.15;
  const outside = { x: gateX + 0.85, y: -0.6 };
  const gate = { x: gateX, y: -0.6 };
  const bowl0 = { x: -0.3, y: -0.9 };
  const eat0 = { x: -0.3, y: -0.32 };
  const bowls: Bowl[] = [{ bowl: bowl0, eat: eat0, coin: { x: eat0.x + 0.45, y: eat0.y - 0.35 }, path: [outside, gate, { x: 0.7, y: -0.5 }, eat0] }];
  // Left-side bowls, one per left step: all on the new strip of ground.
  const LEFT_BOWLS = [{ x: 0.3, y: -3.5 }, { x: -1.7, y: -4.1 }, { x: 1.5, y: -4.0 }];
  const extra = e.left ? Math.min(LEFT_BOWLS.length, Math.max(1, (e.bowls ?? 2) - 1)) : 0;
  LEFT_BOWLS.slice(0, extra).forEach((bowl) => {
    const eat = { x: bowl.x, y: bowl.y + 0.58 };
    bowls.push({
      bowl,
      eat,
      coin: { x: eat.x + 0.45, y: eat.y - 0.35 },
      path: [outside, gate, { x: 1.05, y: -0.85 }, { x: 0.8, y: -2.05 }, { x: (0.8 + eat.x) / 2, y: (eat.y - 2.05) / 2 }, eat],
    });
  });
  const r = Math.SQRT1_2;
  return {
    variant: e.left && e.right ? 'both' : e.left ? 'left' : e.right ? 'right' : 'base',
    gateX,
    outsideX: gateX + 0.15,
    bowls,
    bedSpots: e.right
      ? [BASE_BEDS[0], RIGHT_BEDS[0], RIGHT_BEDS[1], RIGHT_BEDS[2], BASE_BEDS[1], BASE_BEDS[2], BASE_BEDS[3], RIGHT_BEDS[3]]
      : BASE_BEDS,
    wander: e.right ? [...BASE_WANDER, ...RIGHT_WANDER] : BASE_WANDER,
    minRight: (-3 + yMin) * r,
    maxRight: (xMax + 3) * r,
  };
}
