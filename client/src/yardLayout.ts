// Where things are on the yard render for each expansion (art/blender/yard_test_scene.py --game).
// World units are Blender metres; left grows the plot toward -Y, right toward +X (EXT each).
export type Pt = { x: number; y: number };
export type Expansion = { left: boolean; right: boolean };

const EXT = 2.5;

// Bed spots: 1 bed = 1 cat (server config yard.bed_room 4, right side +4).
const BASE_BEDS: Pt[] = [{ x: -1.8, y: 1.6 }, { x: 0.6, y: 1.8 }, { x: -2.1, y: -0.6 }, { x: 1.6, y: 0.3 }];
const RIGHT_BEDS: Pt[] = [{ x: 3.6, y: 1.9 }, { x: 4.5, y: 1.0 }, { x: 4.6, y: -2.1 }, { x: 3.6, y: -2.4 }];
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
  if (e.left) {
    const eat1 = { x: 0.3, y: -2.92 };
    bowls.push({
      bowl: { x: 0.3, y: -3.5 },
      eat: eat1,
      coin: { x: eat1.x + 0.45, y: eat1.y - 0.35 },
      path: [outside, gate, { x: 1.05, y: -0.85 }, { x: 0.8, y: -2.05 }, eat1],
    });
  }
  const r = Math.SQRT1_2;
  return {
    variant: e.left && e.right ? 'both' : e.left ? 'left' : e.right ? 'right' : 'base',
    gateX,
    outsideX: gateX + 0.15,
    bowls,
    bedSpots: e.right ? [...BASE_BEDS, ...RIGHT_BEDS] : BASE_BEDS,
    wander: e.right ? [...BASE_WANDER, ...RIGHT_WANDER] : BASE_WANDER,
    minRight: (-3 + yMin) * r,
    maxRight: (xMax + 3) * r,
  };
}
