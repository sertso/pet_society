"""Render the Ginger cat in a logo pose (sitting, facing the viewer) on a transparent background.
Usage: /opt/bpyenv/bin/python render_logo.py --out /tmp/logo/cat.png [--rot -45 --tilt 72 --res 1024 --samples 64 --pose sit|happy]"""
import sys, os, math, argparse
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy
from porch import lib, rig, anims, looks

ap = argparse.ArgumentParser()
ap.add_argument('--cat', default='ginger_tabby'); ap.add_argument('--out', required=True)
ap.add_argument('--rot', type=float, default=-45); ap.add_argument('--tilt', type=float, default=72)
ap.add_argument('--res', type=int, default=1024); ap.add_argument('--samples', type=int, default=64)
ap.add_argument('--pose', default='sit'); ap.add_argument('--scale', type=float, default=1.9)
ap.add_argument('--z', type=float, default=0.42); ap.add_argument('--shadow', type=int, default=0)
args = ap.parse_args(sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else sys.argv[1:])

sc = lib.reset()
arm = rig.build(looks.LOOKS[args.cat], args.cat)
P = arm.pose.bones
if args.shadow:
    bpy.ops.mesh.primitive_plane_add(size=8); bpy.context.object.is_shadow_catcher = True
lib.ISO_ROT = (math.radians(args.tilt), 0, math.radians(45))
cam = lib.iso_camera(sc, (0, 0, args.z), args.scale)
lib.golden_light(sc); lib.render_settings(sc, args.res, args.samples)
arm.rotation_euler = (0, 0, math.radians(args.rot))
rig.clear_pose(arm)
if args.pose == 'sit':
    anims.sit_pose(P, arm['hip'])
    P['head'].rotation_euler = (P['head'].rotation_euler.x - 0.25, 0, 0.18)  # look up a bit, slight head tilt
    P['tail.3'].rotation_euler = (0.1, 0, 1.2)
else:
    anims.ANIMS[args.pose]['pose'](P, 0.5, arm['hip'])
bpy.context.view_layer.update()
sc.render.filepath = args.out
bpy.ops.render.render(write_still=True)
print('DONE', args.out)
