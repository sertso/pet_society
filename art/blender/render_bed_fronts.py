"""Front layer of each bed: only the parts of the bed rim/walls that are nearer to the camera than the
sleeping cat, so the game can draw  bed -> cat -> bed front  and the cat looks like it lies *in* the bed.
A holdout block fills the half-space behind the cut plane (through the bed's sleeping spot), so
everything behind it renders transparent. Soft parts (cushions, blankets) are left out.
Usage: /opt/bpyenv/bin/python render_bed_fronts.py --out DIR [--res 256]"""
import sys, os, argparse
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy
from mathutils import Vector
from porch import lib, items

# Parts that may cover the cat, and where along the view the cut goes (offset from the bed centre,
# toward the camera is negative). The tent's cat sleeps on the mat in front of its door: no front.
# Only parts that rise above the surface the cat lies on (lower ones sit under the cat).
FRONT = {
    'bed_common': (('wall', 'flap'), 0.0),
    'bed_uncommon': (('rim',), 0.0),
    'bed_rare': (('lip',), 0.0),
    'bed_legendary': (('knob',), 0.0),
}

ap = argparse.ArgumentParser(); ap.add_argument('--out', required=True)
ap.add_argument('--res', type=int, default=256); ap.add_argument('--samples', type=int, default=16)
args = ap.parse_args(sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else sys.argv[1:])
os.makedirs(args.out, exist_ok=True)

for name, (keep, offset) in FRONT.items():
    sc = lib.reset(); items.M.clear()
    items.ITEMS[name]()
    for o in list(bpy.data.objects):
        if o.type == 'MESH' and not o.name.split('.')[0] in keep:
            bpy.data.objects.remove(o, do_unlink=True)
    cam = lib.iso_camera(sc, (0, 0, 0.35), 1.6)  # same framing as render_items.py
    lib.golden_light(sc); lib.render_settings(sc, args.res, args.samples)
    d = cam.rotation_euler.to_matrix() @ Vector((0, 0, -1))
    h = Vector((d.x, d.y, 0)).normalized()  # away from the camera, on the ground
    bpy.ops.mesh.primitive_cube_add(size=1)
    blk = bpy.context.object
    blk.scale = (10, 10, 10)
    blk.location = h * (5 + offset) + Vector((0, 0, 2))
    blk.rotation_euler = (0, 0, h.to_2d().angle_signed(Vector((1, 0))) * -1)
    hold = bpy.data.materials.new('holdout'); hold.use_nodes = True
    nt = hold.node_tree; nt.nodes.clear()
    out = nt.nodes.new('ShaderNodeOutputMaterial'); ho = nt.nodes.new('ShaderNodeHoldout')
    nt.links.new(ho.outputs[0], out.inputs[0])
    blk.data.materials.append(hold)
    blk.visible_shadow = False
    sc.render.filepath = os.path.join(args.out, name + '_front.png'); bpy.ops.render.render(write_still=True)
print('DONE')
