"""The yard diorama (v2, soft toy look): house corner, porch, garden, fences and gate.

`build(left, right)` makes one expansion variant and returns the objects of the front layer (fence and gate,
drawn over the cats in the game). Fixed places the client relies on (client/src/yardLayout.ts): the ground
rectangle, the porch, the gate at y -1.25..0.05 and the strip widths. Every random detail is seeded by its place
in the world, so the same tuft or pebble stays put when the yard grows."""
import math
import random

import bpy
from mathutils import Matrix, Vector

from . import lib

LSTEP, RSTEP = 1.3, 1.6  # strip widths; keep in sync with client/src/yardLayout.ts
GATE_Y0, GATE_Y1 = -1.25, 0.05
TAU = math.tau

# Kept free of grass and flowers: beds, bowls and the porch (x, y, radius).
CLEAR = [(-2.33, -0.35, 0.3), (-2.33, -0.6, 0.35), (-2.33, -0.85, 0.3), (-0.3, -0.9, 0.6), (-0.3, -0.32, 0.35)]


# ---------- materials

def mottled(name, c1, c2, scale=1.2, rough=0.8, stretch=(1, 1, 1), sheen=0.0, bump=0.0, bump_scale=30.0):
    """Two shades in soft clouds, placed by world position. `stretch` < 1 along an axis draws the clouds out (wood grain)."""
    m = lib.mat(name, c1, rough)
    nt = m.node_tree
    b = nt.nodes['Principled BSDF']
    pos = nt.nodes.new('ShaderNodeNewGeometry').outputs['Position']
    mp = nt.nodes.new('ShaderNodeMapping'); mp.inputs['Scale'].default_value = stretch
    nt.links.new(pos, mp.inputs['Vector'])
    nz = nt.nodes.new('ShaderNodeTexNoise'); nz.inputs['Scale'].default_value = scale; nz.inputs['Detail'].default_value = 3
    nt.links.new(mp.outputs[0], nz.inputs['Vector'])
    cr = nt.nodes.new('ShaderNodeValToRGB'); cr.color_ramp.interpolation = 'EASE'
    e = cr.color_ramp.elements
    e[0].position, e[0].color = 0.38, (*lib.hexc(c1), 1)
    e[1].position, e[1].color = 0.62, (*lib.hexc(c2), 1)
    nt.links.new(nz.outputs[0], cr.inputs['Fac'])
    nt.links.new(cr.outputs['Color'], b.inputs['Base Color'])
    if sheen:
        b.inputs['Sheen Weight'].default_value = sheen
        b.inputs['Sheen Tint'].default_value = (0.9, 1.0, 0.7, 1)
    if bump:
        n2 = nt.nodes.new('ShaderNodeTexNoise'); n2.inputs['Scale'].default_value = bump_scale
        nt.links.new(mp.outputs[0], n2.inputs['Vector'])
        bp = nt.nodes.new('ShaderNodeBump'); bp.inputs['Strength'].default_value = bump; bp.inputs['Distance'].default_value = 0.02
        nt.links.new(n2.outputs[0], bp.inputs['Height'])
        nt.links.new(bp.outputs['Normal'], b.inputs['Normal'])
    return m


def materials():
    wood = dict(scale=5.0, rough=0.6, bump=0.25, bump_scale=9.0)
    M = dict(
        grass=mottled('grass', '#8fc062', '#a9cf70', 1.1, 0.9, sheen=0.3, bump=0.25, bump_scale=22),
        lip=mottled('lip', '#84b858', '#9cc867', 2.0, 0.9, sheen=0.3),
        soil=mottled('soil', '#8d5b3c', '#a06a46', 2.2, 0.95, bump=0.4, bump_scale=12),
        pebble=mottled('pebble', '#c9a582', '#e0c4a2', 3.0, 0.8),
        stone=mottled('stone', '#c4b7a4', '#ddd0bd', 5.0, 0.85, bump=0.15),
        base=mottled('base', '#cdb79d', '#e2cfb6', 3.0, 0.85, bump=0.2),
        plankx=[mottled(f'plankx{i}', a, b, stretch=(0.12, 1.6, 1.6), **wood) for i, (a, b) in enumerate((('#d49a5e', '#e3b077'), ('#c68a50', '#d8a066'), ('#dba86d', '#e8bb85')))],
        planky=mottled('planky', '#c68a50', '#d8a066', stretch=(1.6, 0.12, 1.6), **wood),
        fence=mottled('fence', '#e0ad70', '#edc48d', 3.0, 0.6, bump=0.15, bump_scale=9),
        post=mottled('post', '#cf9355', '#dea569', 3.0, 0.6, bump=0.15, bump_scale=9),
        board=[lib.mat(f'board{i}', c, 0.7) for i, c in enumerate(('#fbe6bf', '#f7dfb4', '#fdebca'))],
        white=lib.mat('white', '#fffaf0', 0.5),
        tile=[lib.mat(f'tile{i}', c, 0.55) for i, c in enumerate(('#d9694f', '#cc5b43', '#e27a5e', '#d26247'))],
        door=lib.mat('door', '#4f9aa8', 0.45), door2=lib.mat('door2', '#438a98', 0.45),
        glass=lib.mat('glass', '#ffe9b0', 0.15, emit=0.35),
        pane=lib.mat('pane', '#a9dcee', 0.08, emit=0.12), glint=lib.mat('glint', '#f4fcff', 0.2, emit=0.3), glow=lib.mat('glow', '#ffd27a', 0.3, emit=2.2),
        iron=lib.mat('iron', '#5b4a48', 0.45, metal=0.3), gold=lib.mat('gold', '#f1c04a', 0.25, metal=0.6),
        curtain=lib.mat('curtain', '#f6b7b0', 0.8), mat=lib.mat('doormat', '#e8b04f', 0.95), mat2=lib.mat('doormat2', '#c9713f', 0.95),
        pot=lib.mat('pot', '#d9774f', 0.7),
        leaf=[lib.mat(f'leaf{i}', c, 0.65, sss=0.1) for i, c in enumerate(('#5f9f4c', '#74b257', '#8bc466', '#4f8f45'))],
        blade=[lib.mat(f'blade{i}', c, 0.75) for i, c in enumerate(('#7fb852', '#93c763', '#a8d574'))],
        flower=[lib.mat(f'flower{i}', c, 0.6, sss=0.15) for i, c in enumerate(('#ff9db0', '#fff4ea', '#ffc857', '#c9a2f0'))],
        cap=lib.mat('mushcap', '#e8604c', 0.4),
    )
    return M


# ---------- helpers

def _rng(*key):
    return random.Random('/'.join(str(k if isinstance(k, str) else round(k, 3)) for k in key))


def _mesh(name, make, m):
    """A template mesh for many light copies: `make()` adds objects with lib helpers, they are joined into one mesh."""
    before = set(bpy.data.objects)
    make()
    new = [o for o in bpy.data.objects if o not in before]
    dg = bpy.context.evaluated_depsgraph_get()
    import bmesh
    bm = bmesh.new()
    mats = []
    for o in new:
        me = bpy.data.meshes.new_from_object(o.evaluated_get(dg))
        me.transform(o.matrix_world)
        first = len(bm.faces)
        bm.from_mesh(me)
        bm.faces.ensure_lookup_table()
        mt = o.data.materials[0] if o.data.materials else m
        if mt not in mats:
            mats.append(mt)
        for f in bm.faces[first:]:
            f.material_index = mats.index(mt); f.smooth = True
    out = bpy.data.meshes.new(name)
    bm.to_mesh(out); bm.free()
    for mt in mats:
        out.materials.append(mt)
    for o in new:
        bpy.data.objects.remove(o, do_unlink=True)
    return out


def _put(me, loc, rot=None, scale=(1, 1, 1), normal=None, spin=0.0):
    o = bpy.data.objects.new(me.name, me)
    q = Matrix.Rotation(spin, 4, 'Z')
    if normal is not None:
        q = Vector(normal).to_track_quat('Z', 'Y').to_matrix().to_4x4() @ q
    elif rot is not None:
        from mathutils import Euler
        q = Euler(rot).to_matrix().to_4x4() @ q
    s = (scale,) * 3 if isinstance(scale, (int, float)) else scale
    o.matrix_world = Matrix.Translation(loc) @ q @ Matrix.Diagonal((*s, 1))
    bpy.context.collection.objects.link(o)
    return o


class Yard:
    def __init__(self, left, right):
        self.M = materials()
        self.ymin, self.xmax = -3 - LSTEP * left, 3 + RSTEP * right
        self.left, self.right = left, right
        self.dx, self.dy = self.xmax - 3, self.ymin + 3
        self.xf, self.yf = self.xmax - 0.15, self.ymin + 0.15  # fence lines
        self.front = []
        self._templates()

    def _templates(self):
        M = self.M

        def leaf():
            lib.sphere('l', (0, 0.055, 0.012), (0.042, 0.065, 0.014), M['leaf'][0], rot=(0.35, 0, 0))
        base = _mesh('leaf', leaf, M['leaf'][0])
        self.leaf = []
        for m in M['leaf']:
            me = base.copy(); me.materials.clear(); me.materials.append(m); self.leaf.append(me)

        def flower(c, centre):
            def make():
                for k in range(5):
                    a = k * TAU / 5
                    lib.sphere('p', (math.cos(a) * 0.042, math.sin(a) * 0.042, 0.01), (0.036, 0.036, 0.016), c)
                lib.sphere('c', (0, 0, 0.02), (0.024, 0.024, 0.018), centre)
            return make
        gold, white = M['flower'][2], M['flower'][1]
        self.flower = [_mesh('flower', flower(c, white if c is gold else gold), c) for c in M['flower']]

        def tuft(n, h, seed):
            r = random.Random(seed)

            def make():
                for k in range(n):
                    a = k * TAU / n + r.random()
                    lean = 0.25 + 0.35 * r.random()
                    hh = h * (0.7 + 0.5 * r.random())
                    d = Vector((math.cos(a) * math.sin(lean), math.sin(a) * math.sin(lean), math.cos(lean)))
                    lib.sphere('b', tuple(d * hh * 0.5), (0.014, 0.014, hh * 0.55), M['blade'][k % 3], rot=tuple(d.to_track_quat('Z', 'Y').to_euler()))
            return make
        self.tuft = [_mesh('tuft', tuft(n, h, i), M['blade'][0]) for i, (n, h) in enumerate(((6, 0.11), (5, 0.08), (8, 0.13)))]
        bpy.context.view_layer.update()

    # ---------- ground

    def ground(self):
        M, xm, ym = self.M, self.xmax, self.ymin
        gx, gy, w, d = (xm - 3) / 2, (ym + 3) / 2, xm + 3, 3 - ym
        lib.box('ground', (gx, gy, -0.13), (w, d, 0.26), M['grass'], 0.1)
        lib.box('soil', (gx, gy, -0.52), (w - 0.10, d - 0.10, 0.66), M['soil'], 0.12)
        cy = (GATE_Y0 + GATE_Y1) / 2
        lib.box('pathout', (self.xf + 0.6, cy, -0.14), (0.95, GATE_Y1 - GATE_Y0 - 0.06, 0.25), M['grass'], 0.1)
        lib.box('pathsoil', (self.xf + 0.6, cy, -0.46), (0.86, GATE_Y1 - GATE_Y0 - 0.16, 0.52), M['soil'], 0.1)
        # Grass hangs over the edge in soft drops, like icing.
        drop = _mesh('drop', lambda: lib.sphere('d', (0, 0, 0), (1, 1, 1), M['lip']), M['lip'])
        pebble = _mesh('peb', lambda: lib.sphere('p', (0, 0, 0), (1, 1, 1), M['pebble']), M['pebble'])

        def edge(axis, fixed, a0, a1, deep=0.66):
            n0, n1 = math.ceil((a0 + 0.06) / 0.17), math.floor((a1 - 0.06) / 0.17)
            for i in range(n0, n1 + 1):
                r = _rng('drop', axis, i)
                p = i * 0.17 + r.uniform(-0.03, 0.03)
                s = (r.uniform(0.115, 0.15), 0.05, r.uniform(0.08, 0.17))
                loc = (fixed, p, -0.2) if axis == 'y' else (p, fixed, -0.2)
                _put(drop, loc, scale=(s[1], s[0], s[2]) if axis == 'y' else s)
            for i in range(math.ceil(a0 / 0.36), math.floor(a1 / 0.36) + 1):
                r = _rng('peb', axis, i)
                if r.random() < 0.3 or not a0 + 0.15 < i * 0.36 < a1 - 0.15:
                    continue
                z, s = -0.45 - (deep - 0.3) * r.random(), r.uniform(0.035, 0.075)
                f = fixed + (0.045 if axis == 'x' else -0.045)
                loc = (f, i * 0.36 + r.uniform(-0.1, 0.1), z) if axis == 'y' else (i * 0.36 + r.uniform(-0.1, 0.1), f, z)
                _put(pebble, loc, scale=(s * 0.45, s * 1.25, s) if axis == 'y' else (s * 1.25, s * 0.45, s))
        edge('x', ym, -3, xm)
        edge('y', xm, ym, GATE_Y0)
        edge('y', xm, GATE_Y1, 3)
        edge('y', self.xf + 1.07, GATE_Y0 + 0.05, GATE_Y1 - 0.05, 0.5)
        edge('x', GATE_Y0 + 0.03, xm + 0.05, self.xf + 1.05, 0.5)

    def stones(self):
        pts = [(2.55 + self.dx - k * 0.5, -0.6 - 0.1 * (k % 2)) for k in range(int(self.dx / 0.5))]
        pts += [(2.55, -0.6), (2.05, -0.75), (1.55, -0.62), (1.05, -0.85), (self.xf + 0.65, -0.6)]
        if self.left:
            pts += [(1.2, -1.45), (1.3, -2.05)]
            y = -2.65
            while y > self.ymin + 0.9:
                pts.append((1.3, y)); y -= 0.6
        for x, y in pts:
            r = _rng('stone', x, y)
            o = lib.sphere('stone', (x, y, 0.0), (0.21 * r.uniform(0.9, 1.1), 0.2 * r.uniform(0.85, 1.1), 0.055), self.M['stone'], rot=(0, 0, r.random() * 3))
            t = bpy.data.textures.get('lump') or bpy.data.textures.new('lump', 'CLOUDS')
            t.noise_scale = 0.35
            m = o.modifiers.new('lump', 'DISPLACE'); m.texture = t; m.strength = 0.25; m.texture_coords = 'GLOBAL'; m.mid_level = 0.5
        self.stone_pts = pts

    def meadow(self):
        """Grass tufts and daisies: thick along walls and fences, sparse in the middle where the cats are."""
        clear = CLEAR + [(x, y, 0.3) for x, y in self.stone_pts]
        clear += [(-0.3, -3 - LSTEP * (k - 0.5) + 0.4, 0.6) for k in range(1, self.left + 1)]
        clear += [(3 + RSTEP * (k - 0.5) - 0.25, 1.25, 0.75) for k in range(1, self.right + 1)]
        cell = 0.24
        for i in range(math.ceil(-2.75 / cell), math.floor((self.xmax - 0.05) / cell) + 1):
            for j in range(math.ceil((self.ymin + 0.05) / cell), math.floor(2.72 / cell) + 1):
                r = _rng('grass', i, j)
                x, y = (i + r.uniform(-0.45, 0.45)) * cell, (j + r.uniform(-0.45, 0.45)) * cell
                if not (-2.72 < x < self.xmax - 0.06 and self.ymin + 0.06 < y < 2.7):
                    continue
                if x < -0.1 and y > 0.42 and x < -0.15 or any((x - a) ** 2 + (y - b) ** 2 < c * c for a, b, c in clear):
                    continue  # porch, stones, bowls
                rim = min(x + 2.8, 2.8 - y, abs(x - self.xf), abs(y - self.yf))
                p = 0.75 if rim < 0.22 else 0.35 if rim < 0.5 else 0.15
                u = r.random()
                if u < p:
                    _put(self.tuft[r.randrange(3)], (x, y, 0), scale=r.uniform(0.8, 1.25) * (1.15 if rim < 0.22 else 0.85), spin=r.random() * 6)
                elif u > 0.965:
                    c = r.choice((1, 1, 2, 0))
                    for k in range(r.randint(1, 3)):
                        a = r.random() * TAU
                        _put(self.flower[c], (x + math.cos(a) * 0.07 * k, y + math.sin(a) * 0.07 * k, 0.035), normal=(0.15, -0.25, 1), scale=0.62)

    # ---------- house

    def wall(self, axis):
        """One back wall: stone foot, rounded clapboards, a small roof of clay tiles. axis = direction it runs."""
        M = self.M
        a0, a1 = (self.ymin, 3) if axis == 'y' else (-3, self.xmax)
        L, mid = a1 - a0, (a0 + a1) / 2

        def at(u, off, z):  # u along the wall, off = distance from its face into the yard
            return (-2.8 + off, u, z) if axis == 'y' else (u, 2.8 - off, z)

        def dims(u, off, z):
            return (off, u, z) if axis == 'y' else (u, off, z)
        lib.box('wall', at(mid, -0.12, 1.2), dims(L, 0.2, 2.4), M['board'][1], 0.04)
        n = 8
        h = (2.34 - 0.24) / n
        for i in range(n):
            lib.box('board', at(mid, 0.0, 0.24 + h * (i + 0.5)), dims(L - 0.02, 0.07, h * 1.12), M['board'][i % 3], 0.03,
                    rot=(0, -0.19, 0) if axis == 'y' else (-0.19, 0, 0))  # lower edge stands out
        k = 0
        u = math.floor(a0 / 0.42) * 0.42
        while u < a1:  # stone foot
            r = _rng('foot', axis, k + round(u / 0.42) * 7)
            c0, c1 = max(a0, u), min(a1, u + 0.42)
            if c1 - c0 > 0.08:
                lib.box('foot', at((c0 + c1) / 2, 0.0, 0.11), dims(c1 - c0 - 0.012, 0.13 + r.random() * 0.03, 0.25), M['base'], 0.05)
            u += 0.42
        # free end of the wall
        end = a0 if axis == 'y' else a1
        lib.box('corner', at(end + (0.07 if axis == 'y' else -0.07), -0.08, 1.2), dims(0.17, 0.3, 2.42), M['white'], 0.04)
        # roof
        tile = _mesh('tile', lambda: lib.capsule('t', (0, 0, 0), (0.0, 0.0, 0.42), 0.105, M['tile'][0]), M['tile'][0])
        tiles = []
        for m in M['tile']:
            me = tile.copy(); me.materials.clear(); me.materials.append(m); tiles.append(me)
        lib.box('eave', at(mid, 0.0, 2.38), dims(L + 0.04, 0.34, 0.08), M['white'], 0.03)
        step = 0.185
        for i in range(math.ceil((a0 - 0.02) / step), math.floor((a1 + 0.02) / step) + 1):
            r = _rng('tile', axis, i)
            u = i * step
            if axis == 'y' and u > 2.72 or axis == 'x' and u < -2.72:
                continue
            down = Vector(at(u, 0.27, 2.43)); up = Vector(at(u, -0.12, 2.62))
            _put(tiles[r.randrange(4)], down, normal=up - down, scale=(1, 1, (up - down).length / 0.42))
        ridge = [at(a0 - 0.06, -0.14, 2.66), at(mid, -0.14, 2.66), at(a1 + (0.0 if axis == 'y' else 0.06) - (0.14 if axis == 'y' else 0), -0.14, 2.66)]
        lib.tube('ridge', ridge, 0.10, M['tile'][1])

    def door(self):
        M, y0, w, top = self.M, -0.6, 0.94, 1.30

        def slab(name, x, half, z0, z1, thick, m, bevel=0.03):
            """Door shape: a rectangle with a round top."""
            pts = [(-half, z0), (half, z0)] + [(half * math.cos(a), z1 + half * math.sin(a)) for a in [i * math.pi / 24 for i in range(25)]]
            me = bpy.data.meshes.new(name)
            n = len(pts)
            v = [(x, y0 + p, z) for p, z in pts] + [(x + thick, y0 + p, z) for p, z in pts]
            f = [tuple(range(n))[::-1], tuple(range(n, 2 * n))] + [(i, (i + 1) % n, n + (i + 1) % n, n + i) for i in range(n)]
            me.from_pydata(v, [], f)
            me.validate()
            import bmesh
            bm = bmesh.new(); bm.from_mesh(me); bmesh.ops.recalc_face_normals(bm, faces=bm.faces); bm.to_mesh(me); bm.free()
            o = bpy.data.objects.new(name, me); bpy.context.collection.objects.link(o); me.materials.append(m)
            b = o.modifiers.new('b', 'BEVEL'); b.width = bevel; b.segments = 3; b.limit_method = 'ANGLE'; b.angle_limit = math.radians(50)
            for p in me.polygons:
                p.use_smooth = len(p.vertices) == 4
            return o
        slab('doorframe', -2.82, w / 2 + 0.10, 0.0, top, 0.13, M['white'], 0.035)
        slab('door', -2.80, w / 2, 0.06, top, 0.14, M['door'], 0.02)
        for i in range(-1, 2):  # plank grooves
            lib.box('groove', (-2.657, y0 + i * 0.235, 0.80), (0.012, 0.018, 1.42), M['door2'], 0.004)
        lib.cyl('port', (-2.655, y0, 1.33), 0.20, 0.05, M['white'], 0.02, rot=(0, math.pi / 2, 0))
        lib.cyl('portglass', (-2.64, y0, 1.33), 0.145, 0.05, M['glass'], 0.02, rot=(0, math.pi / 2, 0))
        lib.box('portbar', (-2.612, y0, 1.33), (0.02, 0.026, 0.3), M['white'], 0.008)
        lib.box('portbar', (-2.612, y0, 1.33), (0.02, 0.3, 0.026), M['white'], 0.008)
        lib.sphere('knob', (-2.61, y0 + 0.35, 0.82), (0.05, 0.05, 0.05), M['gold'])
        lib.box('flapframe', (-2.652, y0, 0.29), (0.03, 0.40, 0.38), M['white'], 0.04)  # cat flap
        lib.box('flap', (-2.638, y0, 0.28), (0.03, 0.30, 0.29), M['door2'], 0.04)
        for dy, dz, s in ((0, -0.022, 0.034), (-0.042, 0.024, 0.016), (-0.015, 0.042, 0.016), (0.015, 0.042, 0.016), (0.042, 0.024, 0.016)):
            lib.sphere('paw', (-2.621, y0 + dy, 0.285 + dz), (0.008, s, s), M['white'])
        lib.box('mat', (-2.33, y0, 0.018), (0.46, 0.8, 0.045), M['mat'], 0.02)
        for dy in (-0.27, 0.27):
            lib.box('mats', (-2.33, y0 + dy, 0.024), (0.47, 0.07, 0.045), M['mat2'], 0.015)
        # wall lantern
        ly = 0.18
        lib.tube('hook', [(-2.76, ly, 1.62), (-2.62, ly, 1.70), (-2.55, ly, 1.60)], 0.018, M['iron'])
        lib.cone('lampcap', (-2.55, ly, 1.55), 0.105, 0.09, M['iron'], tip=0.2)
        lib.cyl('lamp', (-2.55, ly, 1.43), 0.062, 0.15, M['glow'], 0.02)
        lib.cyl('lampfoot', (-2.55, ly, 1.34), 0.085, 0.035, M['iron'], 0.01)

    def window(self):
        M, x0, z0, w, h = self.M, 1.0, 1.42, 1.1, 0.88
        lib.box('pane', (x0, 2.75, z0), (w, 0.10, h), M['pane'], 0.01)  # stands in front of the clapboards
        for s in (-1, 1):  # curtains, gathered to the sides
            for k in range(4):
                x = x0 + s * (0.50 - k * 0.07)
                lib.tube('curtain', [(x - s * 0.01 * k, 2.70, z0 + 0.42), (x, 2.70, z0), (x + s * 0.035 * k, 2.70, z0 - 0.42)], 0.045, M['curtain'])
        for dz, ww in ((h / 2 + 0.04, w + 0.24), (-h / 2 - 0.02, w + 0.2)):
            lib.box('wfr', (x0, 2.70, z0 + dz), (ww, 0.17, 0.12), M['white'], 0.03)
        for dx in (-w / 2 - 0.04, w / 2 + 0.04):
            lib.box('wfr', (x0 + dx, 2.705, z0), (0.11, 0.16, h), M['white'], 0.03)
        lib.box('wbar', (x0, 2.655, z0), (0.05, 0.05, h), M['white'], 0.015)
        lib.box('wbar', (x0, 2.655, z0 + 0.02), (w, 0.045, 0.05), M['white'], 0.015)
        for dx, dz, ln in ((-0.17, 0.24, 0.20), (-0.09, 0.20, 0.12), (0.13, -0.17, 0.20), (0.21, -0.21, 0.12)):  # light on the glass
            lib.box('glint', (x0 + dx, 2.695, z0 + dz), (0.035, 0.012, ln), M['glint'], 0.005, rot=(0, math.radians(35), 0))
        lib.box('winbox', (x0, 2.60, z0 - 0.62), (1.24, 0.27, 0.23), M['plankx'][0], 0.05)
        r = _rng('winbox')
        for i in range(90):
            x, y = x0 + r.uniform(-0.58, 0.58), 2.6 + r.uniform(-0.13, 0.1)
            z = z0 - 0.50 + r.random() * 0.1 - (0.10 if y < 2.51 else 0)
            _put(self.leaf[r.randrange(4)], (x, y, z), normal=(r.uniform(-0.6, 0.6), r.uniform(-1, 0.1), r.uniform(0.2, 1)), scale=r.uniform(0.8, 1.2), spin=r.random() * 6)
        for i in range(15):
            _put(self.flower[(0, 1, 3, 0, 2)[i % 5]], (x0 - 0.54 + i * 0.077, 2.56 + r.uniform(-0.09, 0.04), z0 - 0.40 + r.uniform(-0.06, 0.05)),
                 normal=(0.3, -0.7, 0.8), scale=r.uniform(0.85, 1.15))

    def porch(self):
        M = self.M
        for i in range(5):
            r = _rng('plank', i)
            lib.box('plank', (-1.7 + r.uniform(-0.02, 0.02), 0.6 + i * 0.5, 0.075), (2.2, 0.475, 0.165), M['plankx'][(0, 2, 1, 0, 2)[i]], 0.045)
            for sx in (-0.98, 0.98):
                for sy in (-0.13, 0.13):
                    lib.sphere('nail', (-1.7 + sx, 0.6 + i * 0.5 + sy, 0.158), (0.017, 0.017, 0.007), M['iron'])
        lib.box('step', (-0.45, 1.05, 0.035), (0.4, 2.6, 0.09), M['planky'], 0.035)

    # ---------- plants

    def bush(self, x, y, s, blooms, key):
        r = _rng('bush', key)
        lumps = [(Vector((x, y, s * 0.68)), s * 0.9)]
        for k in range(5):
            a = k * TAU / 5 + r.random()
            lumps.append((Vector((x + math.cos(a) * s * 0.5, y + math.sin(a) * s * 0.5, s * r.uniform(0.38, 0.75))), s * r.uniform(0.55, 0.7)))
        for c, q in lumps:
            lib.sphere('bush', tuple(c), (q, q, q * 0.92), self.M['leaf'][3])

        def surface(up=0.0):
            while True:
                c, q = lumps[r.randrange(len(lumps))]
                n = Vector((r.gauss(0, 1), r.gauss(0, 1), r.gauss(0, 1) + up)).normalized()
                p = c + n * q * 0.98
                if p.z > 0.03 and n.dot(Vector((0.6, -0.6, 0.55))) > -0.15 and all((p - c2).length > q2 * 0.96 for c2, q2 in lumps if c2 is not c):
                    return p, n
        for k in range(int(1500 * s * s + 80)):
            p, n = surface()
            tone = min(3, max(0, int((n.z * 0.5 + 0.5) * 3 + r.uniform(-0.6, 0.6))))
            _put(self.leaf[(3, 0, 1, 2)[tone]], p, normal=n + Vector((r.uniform(-0.4, 0.4), r.uniform(-0.4, 0.4), 0.35)), scale=r.uniform(0.8, 1.2), spin=r.random() * 6)
        for k in range(int(26 * s)):
            p, n = surface(0.6)
            _put(self.flower[blooms[k % len(blooms)]], p + n * 0.05, normal=n + Vector((0.2, -0.2, 0.2)), scale=r.uniform(1.0, 1.35), spin=r.random() * 6)

    def plants(self):
        dx, dy = self.dx, self.dy
        self.bush(-2.25, -2.0 + dy, 0.47, (0, 0, 1), 'a'); self.bush(-1.7, -2.35 + dy, 0.33, (1, 2), 'b'); self.bush(-2.5, -1.45 + dy, 0.31, (0, 1), 'c')
        self.bush(2.35 + dx, 2.3, 0.39, (3, 1), 'd'); self.bush(2.4 + dx, 1.72, 0.28, (0, 0), 'e')
        # pot by the porch
        px, py = -2.5, 0.12
        lib.cone('pot', (px, py, 0.13), 0.12, 0.26, self.M['pot'], rot=(math.pi, 0, 0), tip=1.45).scale = (0.9, 0.9, 1)
        lib.torus('potrim', (px, py, 0.26), 0.15, 0.03, self.M['pot'])
        r = _rng('pot')
        for k in range(70):
            n = Vector((r.gauss(0, 1), r.gauss(0, 1), abs(r.gauss(0, 1)) + 0.2)).normalized()
            _put(self.leaf[r.randrange(3)], Vector((px, py, 0.32)) + n * 0.15, normal=n, scale=1.1, spin=r.random() * 6)
        for k in range(5):
            n = Vector((r.gauss(0.4, 0.7), r.gauss(-0.4, 0.7), 1)).normalized()
            _put(self.flower[2], Vector((px, py, 0.34)) + n * 0.2, normal=n, scale=0.9)
        # climber on the right wall, above the bush
        r = _rng('climber')
        for vine in range(4):
            x, z = 2.62 + dx - vine * 0.16, 0.35
            pts = []
            while z < (2.25, 1.9, 1.45, 1.0)[vine]:
                pts.append((x, 2.72, z))
                for k in range(5):
                    _put(self.leaf[r.randrange(4)], (x + r.uniform(-0.12, 0.12), 2.71 - r.random() * 0.05, z + r.uniform(-0.06, 0.06)),
                         normal=(r.uniform(-0.4, 0.4), -1, r.uniform(0, 0.7)), scale=r.uniform(0.9, 1.35), spin=r.random() * 6)
                if r.random() < 0.3:
                    _put(self.flower[3], (x + r.uniform(-0.1, 0.1), 2.65, z), normal=(0.2, -1, 0.3), scale=1.15)
                z += 0.085; x += r.uniform(-0.055, 0.045)
            lib.tube('vine', pts, 0.012, self.M['leaf'][3])
        # mushrooms
        for x, y, s in ((-1.25, -2.55 + dy, 1.0), (-1.1, -2.42 + dy, 0.7)):
            lib.cyl('mstem', (x, y, 0.05 * s), 0.03 * s, 0.1 * s, self.M['white'], 0.01)
            lib.sphere('mcap', (x, y, 0.11 * s), (0.085 * s, 0.085 * s, 0.055 * s), self.M['cap'])
            for a in (0.2, 2.0, 4.0, 5.2):
                lib.sphere('mdot', (x + math.cos(a) * 0.05 * s, y + math.sin(a) * 0.05 * s, 0.15 * s), (0.014 * s,) * 3, self.M['white'])

    # ---------- front layer

    def fences(self):
        M = self.M
        before = set(bpy.data.objects)

        def run(axis, fixed, a0, a1):
            n = max(3, round((a1 - a0) / 0.95) + 1)
            at = (lambda p, z: (fixed, p, z)) if axis == 'y' else (lambda p, z: (p, fixed, z))
            for i in range(n):
                p = a0 + i * (a1 - a0) / (n - 1)
                lib.cyl('post', at(p, 0.33), 0.068, 0.70, M['post'], 0.02)
                lib.sphere('postcap', at(p, 0.69), (0.082, 0.082, 0.07), M['fence'])
            for z in (0.5, 0.25):
                pts = [at(a0 + (a1 - a0) * k / (4 * (n - 1)), z + _rng('rail', axis, k, z).uniform(-0.008, 0.008)) for k in range(4 * (n - 1) + 1)]
                lib.tube('rail', pts, 0.043, M['fence'])
        run('y', self.xf, self.yf, GATE_Y0)
        run('y', self.xf, GATE_Y1, 2.68)
        run('x', self.yf, -1.2, self.xf)
        # gate: two posts and a round arch with climbing roses
        cy, half = (GATE_Y0 + GATE_Y1) / 2, (GATE_Y1 - GATE_Y0) / 2
        for y in (GATE_Y0, GATE_Y1):
            lib.cyl('gatepost', (self.xf, y, 0.55), 0.09, 1.15, M['post'], 0.02)
        arch = [(self.xf, cy - half * math.cos(a), 1.08 + 0.42 * math.sin(a)) for a in [i * math.pi / 14 for i in range(15)]]
        lib.tube('arch', arch, 0.065, M['post'])
        r = _rng('arch')
        for i in range(230):
            a = r.random() * math.pi
            c = Vector((self.xf, cy - half * math.cos(a), 1.08 + 0.42 * math.sin(a)))
            if i % 4 == 0:  # some grow down the posts
                c = Vector((self.xf, GATE_Y0 if r.random() < 0.6 else GATE_Y1, r.uniform(0.62, 1.12)))
            n = Vector((r.gauss(0.3, 1), r.gauss(-0.2, 1), r.gauss(0.3, 1))).normalized()
            _put(self.leaf[r.randrange(4)], c + n * 0.075, normal=n, scale=r.uniform(0.9, 1.3), spin=r.random() * 6)
        for i in range(24):
            a = (i + r.random() * 0.8) / 24 * math.pi
            n = Vector((r.uniform(0.3, 1), -r.uniform(0.1, 0.8), r.uniform(0.0, 0.9))).normalized()
            _put(self.flower[(0, 0, 1)[i % 3]], Vector((self.xf, cy - half * math.cos(a), 1.08 + 0.42 * math.sin(a))) + n * 0.12, normal=n, scale=r.uniform(1.1, 1.5), spin=r.random() * 6)
        # open gate door, swung in
        hinge = Matrix.Translation((self.xf, GATE_Y0, 0)) @ Matrix.Rotation(math.radians(75), 4, 'Z')
        L = GATE_Y1 - GATE_Y0 - 0.12
        door = set(bpy.data.objects)
        for k in range(4):
            y = 0.15 + k * (L - 0.14) / 3
            lib.cyl('gslat', (0, y, 0.37), 0.04, 0.58, M['fence'], 0.015)
            lib.sphere('gslatcap', (0, y, 0.66), (0.045, 0.045, 0.045), M['fence'])
        for z in (0.2, 0.52):
            lib.tube('gbar', [(0, 0.05, z), (0, L / 2, z), (0, L + 0.04, z)], 0.032, M['post'])
        bpy.context.view_layer.update()
        for o in set(bpy.data.objects) - door:
            o.matrix_world = hinge @ o.matrix_world
        self.front += [o for o in bpy.data.objects if o not in before]


def build(left=0, right=0):
    y = Yard(left, right)
    y.ground(); y.stones(); y.meadow()
    y.wall('y'); y.wall('x')
    lib.box('valley', (-2.84, 2.84, 2.50), (0.36, 0.36, 0.22), y.M['tile'][1], 0.06)  # closes the corner under the tiles
    lib.sphere('ridgecap', (-2.94, 2.94, 2.68), (0.15, 0.15, 0.13), y.M['tile'][2])
    y.door(); y.window(); y.porch(); y.plants(); y.fences()
    bpy.context.view_layer.update()
    return y.front
