// Projection shared with the Blender renders (art/blender/porch/lib.py iso_camera):
// orthographic camera rotated (60°, 0, 45°). World units are Blender metres.
const C45 = Math.SQRT1_2;
const C60 = 0.5;
const S60 = Math.sqrt(3) / 2;

export type Vec3 = { x: number; y: number; z?: number };

/** Screen offset (pixels, y down) of a world point relative to the camera target. */
export function project(p: Vec3, target: Vec3, pxPerUnit: number): { x: number; y: number } {
  const dx = p.x - target.x;
  const dy = p.y - target.y;
  const dz = (p.z ?? 0) - (target.z ?? 0);
  const right = dx * C45 + dy * C45;
  const up = -dx * C45 * C60 + dy * C45 * C60 + dz * S60;
  return { x: right * pxPerUnit, y: -up * pxPerUnit };
}

/** Yard background render: 1800 px (render_yard.py --scale 1.5), ortho scale 9.5, target (0, 0, 0.6). */
export const YARD = { size: 1800, ortho: 9.5, target: { x: 0, y: 0, z: 0.6 } };
export const YARD_PX_PER_UNIT = YARD.size / YARD.ortho;

/** Item renders: 256 px, ortho 1.6, target (0, 0, 0.35). */
export const ITEM = { size: 256, ortho: 1.6, target: { x: 0, y: 0, z: 0.35 } };
export const ITEM_PX_PER_UNIT = ITEM.size / ITEM.ortho;

/** Cat atlas cells: rendered at ortho 2.4, packed to `cell` px. */
export const CAT_ORTHO = 2.4;

/** Direction a cat should use when moving by (dx, dy) in world space, plus mirroring. */
export function facing(dx: number, dy: number): { dir: 'S' | 'W'; flip: boolean } {
  if (Math.abs(dx) >= Math.abs(dy)) {
    return dx < 0 ? { dir: 'W', flip: false } : { dir: 'S', flip: true }; // -X up-left, +X down-right
  }
  return dy < 0 ? { dir: 'S', flip: false } : { dir: 'W', flip: true }; // -Y down-left, +Y up-right
}
