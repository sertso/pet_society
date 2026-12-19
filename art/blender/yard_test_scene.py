import bpy, math, sys
from mathutils import Vector

OUT = sys.argv[sys.argv.index('--out')+1] if '--out' in sys.argv else 'out.png'
SAMPLES = int(sys.argv[sys.argv.index('--samples')+1]) if '--samples' in sys.argv else 48
CLOSE = '--close' in sys.argv
FRONT = '--front' in sys.argv  # only the front fences + gate (drawn over cats in the game)
EMPTY = '--empty' in sys.argv or FRONT  # yard background for the game: no cats, bowl, toys or coins
# Yard expansions (game: config porchlings.expansion, owner 2026-12-19): each side grows up to 3
# times by one strip. Left strips (toward -Y) each hold a food bowl; right strips (toward +X) each
# hold a bed spot; the gate fence moves to the new right edge. --left N / --right N (0-3).
def _arg(name):
    return int(sys.argv[sys.argv.index(name)+1]) if name in sys.argv else 0
LSTEP, RSTEP = 1.3, 1.6  # strip widths; keep in sync with client/src/yardLayout.ts
LEFT_N, RIGHT_N = _arg('--left'), _arg('--right')
YMIN = -3 - LSTEP * LEFT_N
XMAX = 3 + RSTEP * RIGHT_N
DX, DY = XMAX - 3, YMIN + 3  # shift for things that hug the moved edges
GAME = '--game' in sys.argv  # 2048x1840 frame that fits every expansion at the same pixels per unit

bpy.ops.wm.read_factory_settings(use_empty=True)
sc = bpy.context.scene

def mat(name, color, rough=0.55, sss=0.0, metal=0.0):
    m = bpy.data.materials.new(name); m.use_nodes = True
    b = m.node_tree.nodes['Principled BSDF']
    b.inputs['Base Color'].default_value = (*color, 1)
    b.inputs['Roughness'].default_value = rough
    b.inputs['Metallic'].default_value = metal
    if sss:
        b.inputs['Subsurface Weight'].default_value = sss
        b.inputs['Subsurface Radius'].default_value = (0.3, 0.15, 0.1)
        b.inputs['Subsurface Scale'].default_value = 0.05
    return m

def hexc(h):
    h = h.lstrip('#'); c = [int(h[i:i+2], 16)/255 for i in (0, 2, 4)]
    return tuple(((x+0.055)/1.055)**2.4 if x > 0.04045 else x/12.92 for x in c)

def smooth(o, bevel=0.0, seg=3, sub=0):
    for p in o.data.polygons: p.use_smooth = True
    if bevel:
        m = o.modifiers.new('bev', 'BEVEL'); m.width = bevel; m.segments = seg; m.limit_method = 'ANGLE'
    if sub:
        m = o.modifiers.new('sub', 'SUBSURF'); m.levels = sub; m.render_levels = sub
    return o

def box(name, loc, size, m, bevel=0.03):
    bpy.ops.mesh.primitive_cube_add(location=loc); o = bpy.context.object; o.name = name
    o.scale = (size[0]/2, size[1]/2, size[2]/2); bpy.ops.object.transform_apply(scale=True)
    o.data.materials.append(m); return smooth(o, bevel)

def sphere(name, loc, scale, m, rot=(0, 0, 0)):
    bpy.ops.mesh.primitive_uv_sphere_add(segments=48, ring_count=24, location=loc, rotation=rot)
    o = bpy.context.object; o.name = name; o.scale = scale
    o.data.materials.append(m); return smooth(o)

def cyl(name, loc, r, d, m, bevel=0.02, verts=48, rot=(0, 0, 0)):
    bpy.ops.mesh.primitive_cylinder_add(vertices=verts, radius=r, depth=d, location=loc, rotation=rot)
    o = bpy.context.object; o.name = name; o.data.materials.append(m); return smooth(o, bevel)

def cone(name, loc, r1, d, m, rot=(0, 0, 0), scale=(1, 1, 1)):
    bpy.ops.mesh.primitive_cone_add(vertices=32, radius1=r1, radius2=r1*0.15, depth=d, location=loc, rotation=rot)
    o = bpy.context.object; o.name = name; o.scale = scale; o.data.materials.append(m); return smooth(o, 0.0, sub=1)

def torus(name, loc, R, r, m, scale=(1, 1, 1), rot=(0, 0, 0)):
    bpy.ops.mesh.primitive_torus_add(major_radius=R, minor_radius=r, major_segments=48, minor_segments=24, location=loc, rotation=rot)
    o = bpy.context.object; o.name = name; o.scale = scale; o.data.materials.append(m); return smooth(o)

def tube(name, pts, r, m):
    cu = bpy.data.curves.new(name, 'CURVE'); cu.dimensions = '3D'; cu.bevel_depth = r; cu.bevel_resolution = 6
    sp = cu.splines.new('BEZIER'); sp.bezier_points.add(len(pts)-1)
    for bp, p in zip(sp.bezier_points, pts):
        bp.co = p; bp.handle_left_type = bp.handle_right_type = 'AUTO'
    cu.use_fill_caps = True
    o = bpy.data.objects.new(name, cu); bpy.context.collection.objects.link(o); o.data.materials.append(m); return o

# --- palette (warm, toy-like)
GRASS = mat('grass', hexc('#9cc46b'), 0.8)
SOIL = mat('soil', hexc('#8a5a3b'), 0.9)
WOOD = mat('wood', hexc('#d9a066'), 0.6)
WOOD2 = mat('wood2', hexc('#b9824e'), 0.6)
WALL = mat('wall', hexc('#f3e3c7'), 0.7)
ROOF = mat('trim', hexc('#c8614a'), 0.6)
DOOR = mat('door', hexc('#5f8fb0'), 0.5)
GLASS = mat('glass', hexc('#bfe3f0'), 0.15)
BEDB = mat('bedbase', hexc('#7aa8c9'), 0.55)
CUSH = mat('cushion', hexc('#f2d7b6'), 0.8, sss=0.1)
BOWL = mat('bowl', hexc('#e96f5a'), 0.3)
KIB = mat('kibble', hexc('#a5672f'), 0.7)
YARN = mat('yarn', hexc('#b48cd8'), 0.85)
LEAF = mat('leaf', hexc('#6fa356'), 0.75)
FLOW = mat('flower', hexc('#f4a9b8'), 0.6)
ORANGE = mat('orangefur', hexc('#ef9a4a'), 0.7, sss=0.15)
STRIPE = mat('stripe', hexc('#c9692a'), 0.7, sss=0.1)
WHITE = mat('whitefur', hexc('#fbf3e6'), 0.7, sss=0.15)
GREY = mat('greyfur', hexc('#8e8f99'), 0.7, sss=0.15)
BLACK = mat('eye', hexc('#1c1c22'), 0.1)
SHINE = mat('shine', (1, 1, 1), 0.05)
PINK = mat('pink', hexc('#f2a0a8'), 0.5)
COIN = mat('coin', hexc('#f1c04a'), 0.25, metal=0.6)

# --- diorama tile
GX, GY, GW, GD = (XMAX - 3) / 2, (YMIN + 3) / 2, XMAX + 3, 3 - YMIN
box('ground', (GX, GY, -0.15), (GW, GD, 0.3), GRASS, 0.08)
box('soil', (GX, GY, -0.55), (GW - 0.02, GD - 0.02, 0.6), SOIL, 0.06)

# --- house corner (back walls) + door + window
box('wallL', (-2.9, GY, 1.2), (0.2, GD, 2.4), WALL, 0.04)
box('wallR', (GX, 2.9, 1.2), (GW, 0.2, 2.4), WALL, 0.04)
box('trimL', (-2.85, GY, 2.45), (0.34, GD + 0.1, 0.18), ROOF, 0.04)
box('trimR', (GX, 2.85, 2.45), (GW + 0.1, 0.34, 0.18), ROOF, 0.04)
box('door', (-2.78, -0.6, 0.95), (0.08, 1.0, 1.7), DOOR, 0.03)
sphere('knob', (-2.72, -0.25, 0.95), (0.05, 0.05, 0.05), COIN)
box('window', (1.0, 2.79, 1.45), (1.1, 0.06, 0.85), GLASS, 0.02)
WFR = mat('wframe', hexc('#fbf6ec'), 0.5)
for (x, z, sx, sz) in ((1.0, 1.9, 1.3, 0.1), (1.0, 1.0, 1.3, 0.1), (0.4, 1.45, 0.1, 1.0), (1.6, 1.45, 0.1, 1.0), (1.0, 1.45, 0.06, 0.85), (1.0, 1.45, 1.1, 0.06)):
    box('wfr', (x, 2.76, z), (sx, 0.1, sz), WFR, 0.02)
box('sill', (1.0, 2.7, 0.93), (1.45, 0.22, 0.08), WOOD2, 0.02)
box('flowerbox', (1.0, 2.66, 0.8), (1.1, 0.2, 0.2), ROOF, 0.03)
for i in range(6):
    sphere('boxleaf', (0.6+i*0.16, 2.64, 0.93), (0.09, 0.08, 0.07), LEAF)
    sphere('boxflower', (0.6+i*0.16+0.04, 2.6, 0.99), (0.04, 0.04, 0.03), FLOW if i % 2 else COIN)

# --- porch deck (back corner)
for i in range(6):
    box(f'plank{i}', (-1.7, -0.2 + i*0.5 + 0.8, 0.08), (2.2, 0.46, 0.16), WOOD if i % 2 else WOOD2, 0.03)
box('step', (-0.45, 1.05, 0.04), (0.4, 2.6, 0.08), WOOD2, 0.03)

# --- cat bed on porch with sleeping grey cat
cyl('bedbase', (-1.8, 1.6, 0.27), 0.62, 0.22, BEDB, 0.05)
torus('bedrim', (-1.8, 1.6, 0.42), 0.55, 0.16, BEDB)
cyl('bedcush', (-1.8, 1.6, 0.4), 0.5, 0.1, CUSH, 0.04)
sleep_body = sphere('sleepbody', (-1.8, 1.6, 0.6), (0.42, 0.34, 0.2), GREY)
sphere('sleephead', (-1.55, 1.35, 0.62), (0.2, 0.19, 0.17), GREY)
cone('sleepearL', (-1.62, 1.2, 0.77), 0.07, 0.14, GREY, rot=(0.5, -0.3, 0))
cone('sleepearR', (-1.42, 1.32, 0.77), 0.07, 0.14, GREY, rot=(0.3, 0.5, 0))
tube('sleeptail', [(-2.15, 1.75, 0.55), (-2.0, 1.25, 0.56), (-1.75, 1.15, 0.56)], 0.06, GREY)
for dx, dy in ((-0.06, -0.08), (0.06, -0.02)):
    tube('sleepeye', [(-1.55+dx-0.03, 1.35+dy-0.16, 0.66), (-1.55+dx+0.03, 1.35+dy-0.17, 0.66)], 0.008, BLACK)

# --- food bowl with kibble
cyl('bowl', (-0.3, -0.9, 0.1), 0.34, 0.2, BOWL, 0.05)
cyl('bowlin', (-0.3, -0.9, 0.17), 0.27, 0.08, KIB, 0.02)
import random; random.seed(3)
for k in range(10):
    a = random.random()*6.28; rr = random.random()*0.2
    sphere('kib', (-0.3+math.cos(a)*rr, -0.9+math.sin(a)*rr, 0.23), (0.045, 0.045, 0.035), KIB)

# --- yarn ball toy
sphere('yarn', (1.6, 1.4, 0.25), (0.25, 0.25, 0.25), YARN)
for a in (0, 1.0, 2.1):
    torus('yarnw', (1.6, 1.4, 0.25), 0.25, 0.012, YARN, rot=(a, 0.6, a*0.7))
tube('yarnthread', [(1.45, 1.2, 0.05), (1.1, 0.8, 0.03), (0.8, 1.0, 0.03)], 0.012, YARN)

# --- bush + flowers front-left
import random as _r; _r.seed(7)
LEAF2 = mat('leaf2', hexc('#7fb05a'), 0.8)
for (x, y, s) in ((-2.25, -2.0 + DY, 0.5), (-1.7, -2.35 + DY, 0.38), (-2.5, -1.45 + DY, 0.36), (2.35 + DX, 2.35, 0.42), (2.4 + DX, 1.75, 0.3)):
    sphere('bush', (x, y, s*0.75), (s, s, s*0.85), LEAF)
    for k in range(5):  # small leaf lumps so it reads as a shrub, not a ball
        a1 = _r.random()*6.28; z1 = 0.2 + _r.random()*0.6
        r1 = s*0.85
        sphere('leafl', (x+math.cos(a1)*r1*0.75, y+math.sin(a1)*r1*0.75, s*0.75 + (z1-0.5)*s), (s*0.38, s*0.38, s*0.32), LEAF2)
    for k in range(4):  # flowers sit ON the surface
        a1 = -0.4 + _r.random()*2.2 - 0.8; el = 0.35 + _r.random()*0.6
        px = x + math.cos(a1)*math.cos(el)*s*0.98; py = y + math.sin(a1)*math.cos(el)*s*0.98
        pz = s*0.75 + math.sin(el)*s*0.85*0.98
        for p in range(5):
            pa = p*1.2566
            sphere('petal', (px+math.cos(pa)*0.035, py+math.sin(pa)*0.035, pz), (0.035, 0.035, 0.022), FLOW)
        sphere('fcenter', (px, py, pz+0.01), (0.022, 0.022, 0.018), COIN)

# --- fences on both front edges, gate (entrance) in the right-front fence
GATE_Y0, GATE_Y1 = -1.25, 0.05
def fence_run(axis, fixed, a0, a1, n):
    step = (a1-a0)/(n-1)
    for i in range(n):
        p = a0 + i*step
        loc = (fixed, p, 0.35) if axis == 'y' else (p, fixed, 0.35)
        box('post', loc, (0.12, 0.12, 0.7), WOOD, 0.03)
    mid = (a0+a1)/2; L = a1-a0
    for z in (0.5, 0.25):
        if axis == 'y': box('rail', (fixed, mid, z), (0.06, L, 0.1), WOOD2, 0.02)
        else: box('rail', (mid, fixed, z), (L, 0.06, 0.1), WOOD2, 0.02)
XF, YF = XMAX - 0.15, YMIN + 0.15  # fence lines
posts = lambda a0, a1: max(3, round((a1 - a0) / 0.95) + 1)
fence_run('y', XF, YF, GATE_Y0, posts(YF, GATE_Y0))
fence_run('y', XF, GATE_Y1, 2.7, 4)
fence_run('x', YF, -1.2, XF - 0.13, posts(-1.2, XF - 0.13))
# gate posts + arch with sign
for y in (GATE_Y0, GATE_Y1):
    box('gatepost', (XF, y, 0.6), (0.18, 0.18, 1.2), WOOD2, 0.04)
    sphere('gatecap', (XF, y, 1.24), (0.11, 0.11, 0.08), ROOF)
box('arch', (XF, (GATE_Y0+GATE_Y1)/2, 1.18), (0.14, GATE_Y1-GATE_Y0+0.3, 0.12), ROOF, 0.04)
# open gate door swung outward
bpy.ops.object.empty_add(location=(XF, GATE_Y0, 0)); hinge = bpy.context.object
_b = set(bpy.data.objects)
L = GATE_Y1-GATE_Y0-0.12
for k in range(4):
    box('gslat', (0, 0.12 + k*(L-0.1)/3, 0.38), (0.05, 0.1, 0.62), WOOD, 0.02)
for z in (0.2, 0.55):
    box('gbar', (0, L/2+0.06, z), (0.05, L, 0.08), WOOD2, 0.02)
for o in set(bpy.data.objects)-_b: o.parent = hinge
hinge.rotation_euler = (0, 0, math.radians(75))
# little path tongue outside the gate (where cats come from)
box('pathout', (XF + 0.6, (GATE_Y0+GATE_Y1)/2, -0.17), (0.9, GATE_Y1-GATE_Y0-0.1, 0.26), GRASS, 0.06)
box('pathsoil', (XF + 0.6, (GATE_Y0+GATE_Y1)/2, -0.5), (0.88, GATE_Y1-GATE_Y0-0.12, 0.5), SOIL, 0.05)
cyl('stone', (XF + 0.65, -0.6, 0.0), 0.2, 0.05, mat('stone0', hexc('#d8cfc0'), 0.8), 0.02, verts=12)
# stepping-stone path from gate to the bowl
STONE = mat('stone', hexc('#d8cfc0'), 0.8)
stones = [(2.55 + DX - k * 0.5, -0.6 - 0.1 * (k % 2)) for k in range(int(DX / 0.5))]
stones += [(2.55, -0.6), (2.05, -0.75), (1.55, -0.62), (1.05, -0.85)]
if LEFT_N:  # path on down the left strips, past each strip's bowl
    stones += [(1.2, -1.45), (1.3, -2.05)]
    y = -2.65
    while y > YMIN + 0.9:
        stones.append((1.3, y)); y -= 0.6
for i, (x, y) in enumerate(stones):
    cyl('stone', (x, y, 0.02), 0.19, 0.05, STONE, 0.02, verts=12)

# --- gold coin drop
cyl('coin', (0.4, -1.6, 0.06), 0.13, 0.04, COIN, 0.01, rot=(0.25, 0, 0))

# --- sitting toy cat (orange tabby), built in local space facing -Y, then turned toward camera
def tabby(name, c1, c2, scale=7.0):
    m = bpy.data.materials.new(name); m.use_nodes = True
    nt = m.node_tree; b = nt.nodes['Principled BSDF']
    b.inputs['Roughness'].default_value = 0.6
    b.inputs['Subsurface Weight'].default_value = 0.15
    b.inputs['Subsurface Radius'].default_value = (0.3, 0.15, 0.1)
    b.inputs['Subsurface Scale'].default_value = 0.05
    tc = nt.nodes.new('ShaderNodeTexCoord')
    wv = nt.nodes.new('ShaderNodeTexWave'); wv.wave_type = 'BANDS'; wv.bands_direction = 'Z'
    wv.inputs['Scale'].default_value = scale; wv.inputs['Distortion'].default_value = 1.2; wv.inputs['Detail Scale'].default_value = 0.6
    cr = nt.nodes.new('ShaderNodeValToRGB'); cr.color_ramp.interpolation = 'EASE'
    e = cr.color_ramp.elements
    e[0].position = 0.15; e[0].color = (*c2, 1)
    e[1].position = 0.45; e[1].color = (*c1, 1)
    nt.links.new(tc.outputs['Object'], wv.inputs['Vector'])
    nt.links.new(wv.outputs['Fac'], cr.inputs['Fac'])
    nt.links.new(cr.outputs['Color'], b.inputs['Base Color'])
    return m
TABBY = tabby('tabby', hexc('#f0a05a'), hexc('#d97a3a'), 0.55)
BLUSH = mat('blush', hexc('#f7a7a0'), 0.6)

cx, cy = 0.15, -0.3
_before = set(bpy.data.objects)
sphere('body', (0, 0, 0.36), (0.3, 0.28, 0.34), TABBY)
sphere('chest', (0, -0.17, 0.42), (0.17, 0.13, 0.24), WHITE)
sphere('head', (0, -0.05, 0.9), (0.34, 0.3, 0.28), TABBY)
sphere('muzzle', (0, -0.29, 0.82), (0.13, 0.07, 0.08), WHITE)
sphere('nose', (0, -0.355, 0.87), (0.035, 0.02, 0.022), PINK)
for s in (-1, 1):
    sphere('eye', (s*0.13, -0.29, 0.95), (0.065, 0.035, 0.08), BLACK)
    sphere('glint', (s*0.13 - 0.02, -0.32, 0.985), (0.016, 0.01, 0.018), SHINE)
    sphere('blush', (s*0.21, -0.25, 0.83), (0.05, 0.02, 0.03), BLUSH)
    cone('ear', (s*0.2, -0.02, 1.13), 0.14, 0.27, TABBY, rot=(0.1, s*0.38, 0))
    cone('earin', (s*0.195, -0.08, 1.11), 0.085, 0.17, PINK, rot=(0.1, s*0.38, 0))
    sphere('paw', (s*0.1, -0.25, 0.06), (0.08, 0.11, 0.06), WHITE)
    sphere('haunch', (s*0.2, 0.04, 0.18), (0.15, 0.2, 0.17), TABBY)
tube('tail', [(0.1, 0.27, 0.08), (0.36, 0.18, 0.07), (0.44, -0.08, 0.08), (0.36, -0.3, 0.1)], 0.065, TABBY)
sphere('tailtip', (0.36, -0.3, 0.1), (0.075, 0.075, 0.075), TABBY)
bpy.ops.object.empty_add(location=(cx, cy, 0)); rig = bpy.context.object; rig.name = 'cat_rig'
for o in set(bpy.data.objects) - _before:
    if o is not rig: o.parent = rig
rig.rotation_euler = (0, 0, math.radians(28))
rig.scale = (1.15, 1.15, 1.15)
# corner cap to close the trim gap
box('trimcap', (-2.85, 2.85, 2.46), (0.36, 0.36, 0.2), ROOF, 0.04)

if EMPTY:
    rig = bpy.data.objects.get('cat_rig')
    drop = [o for o in bpy.data.objects if o.name.split('.')[0] in
            ('sleepbody', 'sleephead', 'sleepearL', 'sleepearR', 'sleeptail', 'sleepeye',
             'bowl', 'bowlin', 'kib', 'yarn', 'yarnw', 'yarnthread', 'coin',
             'bedbase', 'bedrim', 'bedcush')  # beds are game items now (1 bed = 1 cat)
            or (rig is not None and (o == rig or o.parent == rig))]
    for o in drop:
        bpy.data.objects.remove(o, do_unlink=True)

# --- camera: orthographic isometric
bpy.ops.object.camera_add(location=(10, -10, 10*0.95))
cam = bpy.context.object; sc.camera = cam
cam.data.type = 'ORTHO'
if CLOSE:
    cam.data.ortho_scale = 2.6
    cam.location = (cx+10, cy-10, 0.6+9.5)
else:
    cam.data.ortho_scale = 9.5 * (2048 / 1200 if GAME else 1)
cam.rotation_euler = (math.radians(60), 0, math.radians(45))
# aim
tgt = Vector((cx, cy, 0.6)) if CLOSE else Vector((0, 0, 0.6))
d = cam.rotation_euler.to_matrix() @ Vector((0, 0, -1))
cam.location = tgt - d * 20

# --- lighting: warm golden-hour sun + cool sky fill
bpy.ops.object.light_add(type='SUN', rotation=(math.radians(50), math.radians(10), math.radians(-35)))
sun = bpy.context.object; sun.data.energy = 3.2; sun.data.angle = math.radians(8)
sun.data.color = (1.0, 0.86, 0.68)
w = bpy.data.worlds.new('w'); sc.world = w; w.use_nodes = True
w.node_tree.nodes['Background'].inputs['Color'].default_value = (*hexc('#bcd3ea'), 1)
w.node_tree.nodes['Background'].inputs['Strength'].default_value = 0.9

# --- render
sc.render.engine = 'CYCLES'
sc.cycles.device = 'CPU'
sc.cycles.samples = SAMPLES
sc.cycles.use_denoising = True
sc.render.film_transparent = True
sc.render.resolution_x = 900 if CLOSE else 2048 if GAME else 1200
sc.render.resolution_y = 900 if CLOSE else 1840 if GAME else 1200
sc.view_settings.view_transform = 'AgX'
sc.view_settings.look = 'AgX - Medium High Contrast'
if FRONT:
    # Everything except the front fences/gate becomes a holdout: transparent, but still hides
    # whatever it covers, so the overlay lines up pixel for pixel with the background render.
    keep = ('post', 'rail', 'gatepost', 'gatecap', 'arch', 'gslat', 'gbar')
    for o in bpy.data.objects:
        if o.type == 'MESH' and not o.name.split('.')[0] in keep:
            o.is_holdout = True
sc.render.filepath = OUT
bpy.ops.render.render(write_still=True)
print('WROTE', OUT)
