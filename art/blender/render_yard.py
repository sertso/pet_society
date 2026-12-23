"""Render one yard variant for the game: the background, or with --front only the fences and gate (drawn over the cats).
Usage: /opt/bpyenv/bin/python render_yard.py --left 0 --right 0 [--front] --out yard_L0R0.png [--scale 1.5 --samples 48]
Every variant uses the same frame and pixels per unit. Scale 1 = 2048 x 1840 px at 1200 px per 9.5 world units; the client's
YARD.size (client/src/iso.ts) must be 1200 x scale."""
import argparse, math, os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy
from porch import lib, yard

ap = argparse.ArgumentParser()
ap.add_argument('--left', type=int, default=0); ap.add_argument('--right', type=int, default=0)
ap.add_argument('--front', action='store_true'); ap.add_argument('--out', required=True)
ap.add_argument('--scale', type=float, default=1.5); ap.add_argument('--samples', type=int, default=48)
ap.add_argument('--crop', help='x0,x1,y0,y1 as parts of the frame (0-1, y from the bottom): render only this part, for tests')
args = ap.parse_args()

sc = lib.reset()
front = set(yard.build(args.left, args.right))
lib.iso_camera(sc, (0, 0, 0.6), 9.5 * 2048 / 1200)
lib.golden_light(sc)
lib.render_settings(sc, 100, args.samples)
sc.render.resolution_x, sc.render.resolution_y = round(2048 * args.scale), round(1840 * args.scale)
sc.cycles.use_adaptive_sampling = True; sc.cycles.adaptive_threshold = 0.03
if args.front:  # the rest is transparent but still hides what it covers, so both layers line up exactly
    for o in bpy.data.objects:
        if o.type in ('MESH', 'CURVE') and o not in front:
            o.is_holdout = True
if args.crop:
    c = [float(v) for v in args.crop.split(',')]
    sc.render.use_border = sc.render.use_crop_to_border = True
    sc.render.border_min_x, sc.render.border_max_x, sc.render.border_min_y, sc.render.border_max_y = c
sc.render.filepath = os.path.abspath(args.out)
bpy.ops.render.render(write_still=True)
