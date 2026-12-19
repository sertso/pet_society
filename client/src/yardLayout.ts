// Where things are on the yard render for each expansion (art/blender/yard_test_scene.py --game).
// World units are Blender metres. Owner 2026-12-19: each side grows up to 3 times by one strip of
// ground; every left strip (toward -Y) holds a food bowl, every right strip (toward +X) a bed spot.
export type Pt = { x: number; y: number };
/** Steps bought on each side (0-3), as the server's expansion.steps. */
export type Expansion = { left: number; right: number };

export const LSTEP = 1.3; // strip widths: keep in sync with yard_test_scene.py
export const RSTEP = 1.6;
export const MAX_STEPS = 3;

// The starter bed spot on the porch. The others are only for players from before the step rules
// who kept more residents than the yard now has spots for.
const STARTER_BED: Pt = { x: -1.8, y: 1.6 };
const SPARE_BEDS: Pt[] = [{ x: 0.6, y: 1.8 }, { x: -2.1, y: -0.6 }, { x: 1.6, y: 0.3 }, { x: 2.0, y: 1.9 }];
// Open grass where residents like to stroll.
const BASE_WANDER: Pt[] = [{ x: 0.2, y: 0.7 }, { x: -0.9, y: 0.1 }, { x: 1.0, y: -1.5 }, { x: -1.6, y: -1.4 }, { x: 0.9, y: 1.0 }, { x: -0.6, y: -1.9 }];

// All bowls stand in one row along the yard's depth (owner: added bowls must line up with the first).
const BOWL_X = -0.3;

export type Bowl = { bowl: Pt; eat: Pt; coin: Pt; path: Pt[] };

export type YardLayout = {
  /** Background key suffix, e.g. L1R2. */
  variant: string;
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

const clampSteps = (n: number) => Math.max(0, Math.min(MAX_STEPS, Math.floor(n || 0)));

export const variantKey = (l: number, r: number) => `L${l}R${r}`;

export function yardLayout(e: Expansion): YardLayout {
  const l = clampSteps(e.left);
  const r = clampSteps(e.right);
  const xMax = 3 + RSTEP * r;
  const yMin = -3 - LSTEP * l;
  const gateX = xMax - 0.15;
  const outside = { x: gateX + 0.85, y: -0.6 };
  const gate = { x: gateX, y: -0.6 };
  const eat0 = { x: -0.3, y: -0.32 };
  const coinOf = (eat: Pt) => ({ x: eat.x + 0.45, y: eat.y - 0.35 });
  const bowls: Bowl[] = [{ bowl: { x: BOWL_X, y: -0.9 }, eat: eat0, coin: coinOf(eat0), path: [outside, gate, { x: 0.7, y: -0.5 }, eat0] }];
  const wander = [...BASE_WANDER];
  // One bowl in the middle of each left strip; cats walk down the stepping stones at x 1.3.
  for (let k = 1; k <= l; k++) {
    const y = -3 - LSTEP * (k - 0.5);
    const bowl = { x: BOWL_X, y: y + 0.4 }; // in line with the first bowl, a little back from the fence
    const eat = { x: BOWL_X, y: bowl.y + 0.58 };
    bowls.push({ bowl, eat, coin: coinOf(eat), path: [outside, gate, { x: 1.05, y: -0.85 }, { x: 1.3, y: -2.05 }, { x: 1.3, y: eat.y }, eat] });
    wander.push({ x: -1.5, y });
  }
  // One bed spot in the back half of each right strip, away from the path to the gate.
  const rightBeds: Pt[] = [];
  for (let k = 1; k <= r; k++) {
    const x = 3 + RSTEP * (k - 0.5) - 0.25; // clear of the side fence on the last strip
    rightBeds.push({ x, y: 1.25 });
    wander.push({ x, y: -1.8 });
  }
  const s = Math.SQRT1_2;
  return {
    variant: variantKey(l, r),
    gateX,
    outsideX: gateX + 0.15,
    bowls,
    bedSpots: [STARTER_BED, ...rightBeds, ...SPARE_BEDS],
    wander,
    minRight: (-3 + yMin) * s,
    maxRight: (xMax + 3) * s,
  };
}
