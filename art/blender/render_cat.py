"""Render one cat with the shared animations into raw frames + meta.json.
Usage: /opt/bpyenv/bin/python render_cat.py (or blender -b -P render_cat.py --) --cat ginger_tabby --anims walk,sit_idle --out /tmp/out [--res 384 --samples 12]
Directions: S (faces down-left on screen) and W (faces up-left). The game mirrors them for the other two."""
import sys, os, json, math, argparse
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy
from mathutils import Vector
from bpy_extras.object_utils import world_to_camera_view
from porch import lib, rig, anims, looks

ap = argparse.ArgumentParser()
ap.add_argument('--cat', required=True); ap.add_argument('--anims', default=','.join(anims.ANIMS))
ap.add_argument('--dirs', default='S,W'); ap.add_argument('--out', required=True)
ap.add_argument('--res', type=int, default=384); ap.add_argument('--samples', type=int, default=12)
args = ap.parse_args(sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else sys.argv[1:])

DIRS = {'S': 0.0, 'W': -90.0}
sc = lib.reset()
arm = rig.build(looks.LOOKS[args.cat], args.cat)
P = arm.pose.bones
bpy.ops.mesh.primitive_plane_add(size=8); bpy.context.object.is_shadow_catcher = True
cam = lib.iso_camera(sc, (0, 0, 0.45), 2.4)
lib.golden_light(sc); lib.render_settings(sc, args.res, args.samples)
os.makedirs(args.out, exist_ok=True)


def px(world):
    v = world_to_camera_view(sc, cam, world)
    return [round(v.x * args.res, 1), round((1 - v.y) * args.res, 1)]


meta = dict(cat=args.cat, size=args.res, origin=px(Vector((0, 0, 0))), anims={})
for name in args.anims.split(','):
    a = anims.ANIMS[name]
    meta['anims'][name] = dict(fps=a['fps'], loop=a['loop'], frames=a['frames'], dirs={})
    for d in args.dirs.split(','):
        arm.rotation_euler = (0, 0, math.radians(DIRS[d]))
        heads = []
        for f in range(a['frames']):
            rig.clear_pose(arm)
            for side in ('L', 'R'):
                P[f'eye.{side}'].scale = (1, 1, 1)
            a['pose'](P, f / a['frames'], arm['hip'])
            bpy.context.view_layer.update()
            hb = P['head']
            top = arm.matrix_world @ hb.tail  # top of head: hat anchor
            base = arm.matrix_world @ hb.head
            t2, b2 = px(top), px(base)
            ang = math.degrees(math.atan2(t2[0] - b2[0], b2[1] - t2[1]))  # 0 = upright, + = leaning right
            heads.append(dict(x=px(top)[0], y=px(top)[1], angle=round(ang, 1)))
            sc.render.filepath = os.path.join(args.out, f'{name}_{d}_{f:02d}.png')
            bpy.ops.render.render(write_still=True)
        meta['anims'][name]['dirs'][d] = dict(head_anchor=heads)
json.dump(meta, open(os.path.join(args.out, 'meta.json'), 'w'), indent=1)
print('DONE', args.cat)
