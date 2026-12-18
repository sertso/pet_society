"""Render every yard item (or --only a,b) as a single iso sprite PNG.
Usage: /opt/bpyenv/bin/python render_items.py --out DIR [--only bed_rare] [--res 256]"""
import sys, os, argparse
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy
from porch import lib, items

ap = argparse.ArgumentParser(); ap.add_argument('--out', required=True); ap.add_argument('--only', default='')
ap.add_argument('--res', type=int, default=256); ap.add_argument('--samples', type=int, default=16)
args = ap.parse_args(sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else sys.argv[1:])
os.makedirs(args.out, exist_ok=True)
names = [x.strip() for x in args.only.split(',') if x.strip()] or sorted(items.ITEMS)
bad = set(names) - set(items.ITEMS)
if bad:
    ap.error('unknown items: ' + ', '.join(sorted(bad)))
for n in names:
    sc = lib.reset(); items.M.clear()
    items.ITEMS[n]()
    bpy.ops.mesh.primitive_plane_add(size=6); bpy.context.object.is_shadow_catcher = True
    lib.iso_camera(sc, (0, 0, 0.35), 1.6); lib.golden_light(sc); lib.render_settings(sc, args.res, args.samples)
    sc.render.filepath = os.path.join(args.out, n + '.png'); bpy.ops.render.render(write_still=True)
print('DONE', len(names))
