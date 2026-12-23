"""Render one accessory alone (cat hidden) per body type and direction, at rest pose,
plus the rest-pose head anchor, so the game can place it on any cat frame.
Usage: /opt/bpyenv/bin/python render_accessory.py --item hat_beanie --body standard --out DIR"""
import sys, os, json, math, argparse
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy
from mathutils import Vector
from bpy_extras.object_utils import world_to_camera_view
from porch import lib, rig, accessories

ap = argparse.ArgumentParser(); ap.add_argument('--item', required=True); ap.add_argument('--body', default='standard')
ap.add_argument('--icon', action='store_true', help='cat hidden, S only, for shop icons');
ap.add_argument('--out', required=True); ap.add_argument('--res', type=int, default=416); ap.add_argument('--samples', type=int, default=16)
args = ap.parse_args(sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else sys.argv[1:])

sc = lib.reset()
arm = rig.build(dict(body=args.body, coat=dict(base='#888888')), 'cat')
rig.clear_pose(arm); rig.soft_update(arm, 'look_around', 0)  # standing, looking ahead
# The cat's own body is a holdout: it renders transparent but hides the parts of the accessory
# behind the head or neck (the back of a collar), so the sprite can be drawn over any cat frame.
hold = bpy.data.materials.new('holdout'); hold.use_nodes = True
_nt = hold.node_tree; _nt.nodes.clear()
_nt.links.new(_nt.nodes.new('ShaderNodeHoldout').outputs[0], _nt.nodes.new('ShaderNodeOutputMaterial').inputs[0])
body = rig.soft_body(arm)
for o in bpy.data.objects:
    if o.parent == arm and (o != body or args.icon):
        o.hide_render = True  # eyes, whiskers and so on hide nothing
body.data.materials.clear(); body.data.materials.append(hold)
body.visible_shadow = False
objs = accessories.ACCESSORIES[args.item](rig.BODY_TYPES[args.body])
bpy.context.view_layer.update()
for o in objs:
    mw = o.matrix_world.copy(); o.parent = arm; o.parent_type = 'BONE'; o.parent_bone = 'head'
    bpy.context.view_layer.update(); o.matrix_world = mw
cam = lib.iso_camera(sc, (0, 0, 0.45), 2.4); lib.golden_light(sc); lib.render_settings(sc, args.res, args.samples)
os.makedirs(args.out, exist_ok=True)


def px(w):
    v = world_to_camera_view(sc, cam, w); return [round(v.x * args.res, 1), round((1 - v.y) * args.res, 1)]


meta = dict(item=args.item, body=args.body, size=args.res, dirs={})
if args.icon:
    sc.render.filepath = os.path.join(args.out, f'{args.item}_icon.png'); bpy.ops.render.render(write_still=True)
    sys.exit(0)
for d, deg in (('S', 0.0), ('W', -90.0)):
    arm.rotation_euler = (0, 0, math.radians(deg)); bpy.context.view_layer.update()
    hb = arm.pose.bones['head']
    t2, b2 = px(arm.matrix_world @ hb.tail), px(arm.matrix_world @ hb.head)
    meta['dirs'][d] = dict(anchor=dict(x=t2[0], y=t2[1], angle=round(math.degrees(math.atan2(t2[0] - b2[0], b2[1] - t2[1])), 1)))
    sc.render.filepath = os.path.join(args.out, f'{args.item}_{args.body}_{d}.png'); bpy.ops.render.render(write_still=True)
json.dump(meta, open(os.path.join(args.out, f'{args.item}_{args.body}.json'), 'w'), indent=1)
print('DONE')
