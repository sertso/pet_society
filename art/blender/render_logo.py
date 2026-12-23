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
ap.add_argument('--headonly', type=int, default=0); ap.add_argument('--eyes', type=float, default=1.0); ap.add_argument('--tiltz', type=float, default=0.0); ap.add_argument('--cute', type=int, default=0)
args = ap.parse_args(sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else sys.argv[1:])

sc = lib.reset()
# The logo and app icon were approved with the v1 model.
arm = rig.build({k: v for k, v in looks.LOOKS[args.cat].items() if k != 'coat'}, args.cat)
P = arm.pose.bones


def cute_extras():
    """Logo-only extras on the head (rest pose): second eye glint, bigger blush, a tiny tongue."""
    from mathutils import Vector, Matrix
    bpy.context.view_layer.update()
    objs = [o for o in bpy.data.objects if o.parent == arm]
    def stick(o, bone):
        bpy.context.view_layer.update(); mw = o.matrix_world.copy(); o.parent = arm; o.parent_type = 'BONE'; o.parent_bone = bone
        bpy.context.view_layer.update(); o.matrix_world = mw
    for o in objs:
        n = o.name.split('.')[0]
        if n == 'glint':
            l = o.matrix_world.translation
            g = lib.sphere('glint2', (l.x + (0.035 if l.x > 0 else 0.045), l.y, l.z - 0.07), (0.009, 0.006, 0.01), o.active_material)
            stick(g, o.parent_bone)
            o.scale = (o.scale[0] * 1.3, o.scale[1], o.scale[2] * 1.3)
        elif n == 'blush':
            o.scale = (o.scale[0] * 1.35, o.scale[1], o.scale[2] * 1.25)
        elif n == 'muzzle':
            l = o.matrix_world.translation
            t = lib.sphere('tongue', (l.x, l.y - 0.035, l.z - 0.07), (0.03, 0.02, 0.024), lib.mat('tongue', '#e87a8a', 0.4))
            stick(t, 'head')


if args.cute:
    cute_extras()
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
elif args.pose == 'face':  # head only icon: tilted head, perky ears
    anims.sit_pose(P, arm['hip'])
    P['head'].rotation_euler = (P['head'].rotation_euler.x - 0.1, 0, math.radians(args.tiltz))
    anims._ears(P, 0.15, -0.12)
else:
    anims.ANIMS[args.pose]['pose'](P, 0.5, arm['hip'])
for side in ('L', 'R'):  # bigger or squinted (happy) eyes
    e = P[f'eye.{side}'].scale
    P[f'eye.{side}'].scale = (e[0] * min(args.eyes, 1.2), e[1] * args.eyes, e[2] * min(args.eyes, 1.2))
if args.headonly:  # hide the body, frame the head
    from mathutils import Vector
    keep = {'head', 'ear.L', 'ear.R', 'eye.L', 'eye.R'}
    bpy.context.view_layer.update()
    pts = []
    for o in sc.objects:
        if o.type == 'MESH' and o.parent == arm:
            if o.parent_bone in keep:
                pts += [o.matrix_world @ Vector(c) for c in o.bound_box]
            else:
                o.hide_render = True
    c = sum(pts, Vector()) / len(pts)
    d = cam.rotation_euler.to_matrix() @ Vector((0, 0, -1))
    cam.location = c - d * 20
    cam.data.ortho_scale = args.scale
bpy.context.view_layer.update()
sc.render.filepath = args.out
bpy.ops.render.render(write_still=True)
print('DONE', args.out)
