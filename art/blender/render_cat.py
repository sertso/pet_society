"""Render one cat with the shared animations into raw frames + meta.json.
Usage: /opt/bpyenv/bin/python render_cat.py (or blender -b -P render_cat.py --) --cat ginger_tabby --anims walk,sit_idle --out /tmp/out [--res 384 --samples 12]
A long render can be split over processes: run each with other --anims into the same --out; every run writes
its own meta_<first anim>.json and pack_atlas.py merges them.
Directions: S (faces down-left on screen) and W (faces up-left). The game mirrors them for the other two."""
import sys, os, json, math, argparse
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy
import numpy as np
from mathutils import Vector
from bpy_extras.object_utils import world_to_camera_view
from porch import lib, rig, anims, looks

ap = argparse.ArgumentParser()
ap.add_argument('--cat', required=True); ap.add_argument('--anims', default=','.join(anims.ANIMS))
ap.add_argument('--dirs', default='S,W', help="'game' = only the directions the game plays (anims.GAME_DIRS)"); ap.add_argument('--out', required=True)
ap.add_argument('--res', type=int, default=384); ap.add_argument('--samples', type=int, default=12)
ap.add_argument('--threads', type=int, default=0, help='CPU threads (0 = all); with one process per core use 1')
ap.add_argument('--resume', action='store_true', help='keep frames that an interrupted run already finished (empty --out first if the model or settings changed)')
args = ap.parse_args(sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else sys.argv[1:])

DIRS = {'S': 0.0, 'W': -90.0}
sc = lib.reset()
arm = rig.build(looks.LOOKS[args.cat], args.cat)
P = arm.pose.bones
bpy.ops.mesh.primitive_plane_add(size=5); bpy.context.object.is_shadow_catcher = True
cam = lib.iso_camera(sc, (0, 0, 0.45), 2.4)
lib.golden_light(sc); lib.render_settings(sc, args.res, args.samples)
# Hundreds of frames of the same scene: keep what does not change, stop early on pixels that are already clean.
sc.render.use_persistent_data = True
sc.cycles.use_adaptive_sampling = True; sc.cycles.adaptive_threshold = 0.03; sc.cycles.adaptive_min_samples = 6
sc.cycles.denoising_prefilter = 'FAST'
if args.threads:
    sc.render.threads_mode = 'FIXED'; sc.render.threads = args.threads
os.makedirs(args.out, exist_ok=True)


def render(path):
    """Find the used part of the cell with a tiny quick render, then render only that part.
    The rest stays empty; it is only the faint shadow haze that pack_atlas.py removes anyway."""
    r, tiny = sc.render, 104
    r.use_border = False; r.resolution_x = r.resolution_y = tiny
    sc.cycles.samples, sc.cycles.use_denoising = 6, False
    r.filepath = path; bpy.ops.render.render(write_still=True)
    im = bpy.data.images.load(path); a = np.array(im.pixels[:]).reshape(tiny, tiny, 4)[..., 3]; bpy.data.images.remove(im)
    a = np.pad(a, 1, mode='edge')
    a = sum(a[1 + j:tiny + 1 + j, 1 + i:tiny + 1 + i] for i in (-1, 0, 1) for j in (-1, 0, 1)) / 9
    ys, xs = np.where(a > 0.02)
    m = 3
    r.border_min_x, r.border_max_x = max(0, xs.min() - m) / tiny, min(tiny, xs.max() + 1 + m) / tiny
    r.border_min_y, r.border_max_y = max(0, ys.min() - m) / tiny, min(tiny, ys.max() + 1 + m) / tiny
    r.use_border = True; r.resolution_x = r.resolution_y = args.res
    sc.cycles.samples, sc.cycles.use_denoising = args.samples, True
    bpy.ops.render.render(write_still=True)


def finished(path):
    """True for a full-size frame (an interrupted one is missing, tiny or unreadable)."""
    if not (args.resume and os.path.exists(path)):
        return False
    im = bpy.data.images.load(path)
    ok = tuple(im.size) == (args.res, args.res)
    bpy.data.images.remove(im)
    return ok


def px(world):
    v = world_to_camera_view(sc, cam, world)
    return [round(v.x * args.res, 1), round((1 - v.y) * args.res, 1)]


meta = dict(cat=args.cat, size=args.res, origin=px(Vector((0, 0, 0))), anims={})
for name in args.anims.split(','):
    a = anims.ANIMS[name]
    dirs = anims.GAME_DIRS[name] if args.dirs == 'game' else args.dirs.split(',')
    heads = {d: [] for d in dirs}
    for f in range(a['frames']):
        rig.clear_pose(arm)
        a['pose'](P, f / a['frames'], arm['hip'])
        files = {d: os.path.join(args.out, f'{name}_{d}_{f:02d}.png') for d in dirs}
        todo = [d for d in dirs if not finished(files[d])]
        if todo:
            rig.soft_update(arm, name, f / a['frames'])
        for d in dirs:
            arm.rotation_euler = (0, 0, math.radians(DIRS[d]))
            bpy.context.view_layer.update()
            hb = P['head']
            top = arm.matrix_world @ hb.tail  # top of head: hat anchor
            base = arm.matrix_world @ hb.head
            t2, b2 = px(top), px(base)
            ang = math.degrees(math.atan2(t2[0] - b2[0], b2[1] - t2[1]))  # 0 = upright, + = leaning right
            heads[d].append(dict(x=t2[0], y=t2[1], angle=round(ang, 1)))
            if d in todo:
                render(files[d])
    meta['anims'][name] = dict(fps=a['fps'], loop=a['loop'], frames=a['frames'], dirs={d: dict(head_anchor=heads[d]) for d in dirs})
json.dump(meta, open(os.path.join(args.out, f"meta_{args.anims.split(',')[0]}.json"), 'w'), indent=1)
print('DONE', args.cat)
