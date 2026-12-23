"""Accessories (hats first), built in head-bone space so they fit every body type.
They are rendered once per direction at rest pose; the game places them on the
per-frame head anchor from the cat atlas (x, y, angle)."""
import math

import bpy
import numpy as np

from . import lib
from .soft import SoftCat


def _head_frame(P):
    """Skull centre and radius for a body type's params (mirrors rig.build)."""
    hs, BL, hip = P['head'], P['bl'], 0.40 * P['leg']
    return (0, -BL / 2 - 0.06, hip + 0.40), hs


def hat_beanie(P):
    (x, y, z), s = _head_frame(P)
    knit = lib.banded('knit', '#e5735f', '#c8614a', scale=10.0, direction='X', width=0.5)
    out = [lib.sphere('beanie', (x, y + 0.04, z + 0.23 * s), (0.22 * s, 0.2 * s, 0.15 * s), knit),
           lib.torus('cuff', (x, y + 0.04, z + 0.2 * s), 0.21 * s, 0.04 * s, lib.mat('cuff', '#f3e3c7', 0.9), scale=(1, 0.92, 1)),
           lib.sphere('pompom', (x, y + 0.04, z + 0.4 * s), (0.08, 0.08, 0.08), lib.mat('pom', '#fbf3e8', 0.95))]
    return out


def hat_crown(P):
    (x, y, z), s = _head_frame(P)
    gold = lib.mat('gold', '#f1c04a', 0.3, metal=0.5)
    out = [lib.cyl('band', (x, y + 0.02, z + 0.25 * s), 0.16 * s, 0.08, gold, 0.01)]
    for i in range(6):
        a = i * math.tau / 6
        out.append(lib.cone('spike', (x + math.cos(a) * 0.15 * s, y + 0.02 + math.sin(a) * 0.15 * s, z + 0.33 * s), 0.04, 0.1, gold, tip=0.05))
        out.append(lib.sphere('gem', (x + math.cos(a) * 0.165 * s, y + 0.02 + math.sin(a) * 0.165 * s, z + 0.25 * s), (0.018, 0.018, 0.018),
                              lib.mat('ruby', '#c8324a', 0.15)))
    return out


def hat_bow(P):  # big ribbon bow by the right ear
    (x, y, z), s = _head_frame(P)
    pink = lib.mat('bowpink', '#f29bb5', 0.55)
    cx, cz = x + 0.12 * s, z + 0.27 * s
    return [lib.sphere('bowL', (cx - 0.11, y - 0.02, cz + 0.03), (0.12, 0.06, 0.09), pink, rot=(0, 0.45, 0)),
            lib.sphere('bowR', (cx + 0.11, y - 0.02, cz - 0.03), (0.12, 0.06, 0.09), pink, rot=(0, 0.45, 0)),
            lib.sphere('knot', (cx, y - 0.05, cz), (0.05, 0.05, 0.05), lib.mat('bowdark', '#e07a98', 0.5))]


def hat_flowers(P):  # flower crown
    (x, y, z), s = _head_frame(P)
    out = [lib.torus('vine', (x, y + 0.02, z + 0.2 * s), 0.22 * s, 0.03, lib.mat('leaf', '#7fae6a', 0.7), scale=(1, 0.9, 1))]
    cols = ['#f7d34a', '#f29bb5', '#ffffff', '#b9a6dc', '#f29bb5', '#f7d34a', '#ffffff']
    for i, c in enumerate(cols):
        a = math.radians(200 + i * 22)  # front half of the ring, toward the face (-Y)
        px, py = x + math.cos(a) * 0.22 * s, y + 0.02 + math.sin(a) * 0.2 * s
        out.append(lib.sphere('petal', (px, py, z + 0.22 * s), (0.07, 0.07, 0.045), lib.mat('fl' + c, c, 0.6)))
        out.append(lib.sphere('heart', (px, py - 0.01, z + 0.26 * s), (0.028, 0.028, 0.022), lib.mat('flc', '#f1a640', 0.5)))
    return out


# ---------- neck items (they follow the head bone, like the hats, but are cut to the shape of the soft chest)
class _Chest:
    """The chest surface of a body type, to lay cloth on."""

    def __init__(self, P):
        c = SoftCat.__new__(SoftCat)  # only the torso shape is needed: no rig, no materials
        c.P, c.g, c.BL, c.hip = P, P['g'], P['bl'], 0.40 * P['leg']
        self.cat = c
        self.centre = np.array([0, -c.BL / 2 + 0.10, c.hip + 0.21])
        self.tilt = -0.78  # the ring is low at the throat and high behind the head

    def _hit(self, o, d):
        """Outer surface point from o in direction d."""
        t = np.linspace(0, 0.6, 1201)
        p = [o[i] + d[i] * t for i in range(3)]
        inside = np.where(self.cat._torso(p) < 0)[0]
        return o + d * t[inside[-1]] if len(inside) else o

    def ring(self, a, lift):
        """Point on the neck ring; a = 0 is the throat, growing toward the cat's left."""
        d = np.array([math.sin(a), -math.cos(a) * math.cos(self.tilt), math.cos(a) * math.sin(self.tilt)])
        return self._hit(self.centre, d) + d * lift

    def front(self, x, z, lift):
        """Point on the front of the chest at (x, z)."""
        d = np.array([0, -1.0, 0])
        return self._hit(np.array([x, self.centre[1], z]), d) + d * lift

    def band(self, name, r, m, lift):
        n = 48
        return lib.tube(name, [tuple(self.ring(i * math.tau / n, lift)) for i in range(n)], r, m, closed=True)

    def cloth(self, name, outline, m, lift=0.022, thick=0.022, rows=12, cols=10):
        """Cloth hanging from the ring: outline(v) = (left x, right x, drop) for v from 0 (top) to 1 (bottom)."""
        verts, faces = [], []
        for i in range(rows + 1):
            x0, x1, drop = outline(i / rows)
            for j in range(cols + 1):
                x = x0 + (x1 - x0) * j / cols
                top = self.ring(math.asin(max(-1, min(1, x / 0.24))), lift)
                verts.append(tuple(self.front(x, top[2] - drop, lift)))
        for i in range(rows):
            for j in range(cols):
                k = i * (cols + 1) + j
                faces.append((k, k + 1, k + cols + 2, k + cols + 1))
        me = bpy.data.meshes.new(name); me.from_pydata(verts, [], faces)
        o = bpy.data.objects.new(name, me); bpy.context.collection.objects.link(o)
        o.data.materials.append(m)
        s = o.modifiers.new('thick', 'SOLIDIFY'); s.thickness = thick; s.offset = 0
        s = o.modifiers.new('soft', 'SUBSURF'); s.levels = s.render_levels = 2
        for f in me.polygons:
            f.use_smooth = True
        return o


def neck_collar(P):  # red collar with a gold bell
    c = _Chest(P)
    x, y, z = c.ring(0, 0.055)
    return [c.band('collar', 0.034, lib.mat('collar', '#d9534f', 0.5), 0.012),
            lib.sphere('bell', (x, y, z - 0.045), (0.062, 0.062, 0.062), lib.mat('gold', '#f1c04a', 0.3, metal=0.5)),
            lib.sphere('slit', (x, y - 0.045, z - 0.072), (0.030, 0.026, 0.009), lib.mat('slit', '#6b4a1c', 0.6))]


def neck_bandana(P):  # blue bandana: band + a triangle on the chest
    c = _Chest(P)
    blue = lib.mat('bandana', '#5b8fd1', 0.75)
    w = 0.17

    def tri(v):
        return -w * (1 - v) - 0.012, w * (1 - v) + 0.012, 0.21 * v
    dots = []
    for x, d in ((0, 0.055), (-0.075, 0.045), (0.075, 0.045), (-0.037, 0.095), (0.037, 0.095), (0, 0.14)):
        z = c.ring(math.asin(x / 0.24), 0.022)[2] - d
        dots.append(lib.sphere('dot', tuple(c.front(x, z, 0.034)), (0.014, 0.008, 0.014), lib.mat('dot', '#f3f7ff', 0.7)))
    return [c.band('band', 0.036, blue, 0.012), c.cloth('tri', tri, blue), *dots]


def neck_scarf(P):  # chunky knitted scarf with a hanging end
    c = _Chest(P)
    red, cream = lib.mat('scarf', '#c8324a', 0.85), lib.mat('scarf2', '#f3e3c7', 0.85)
    end = []
    for i in range(6):  # knitted stripes, one piece of cloth each
        a, b = 0.045 * i, 0.045 * (i + 1)
        end.append(c.cloth('end', lambda v, a=a, b=b: (0.035, 0.145, a + (b - a) * v), cream if i % 2 else red, lift=0.036, thick=0.04, rows=2, cols=5))
    return [c.band('wrap', 0.062, red, 0.012), *end]


def neck_bowtie(P):  # dapper black bow tie on a thin band
    c = _Chest(P)
    black = lib.mat('tie', '#2e2b33', 0.45)
    x, y, z = c.ring(0, 0.045)
    return [c.band('band', 0.02, black, 0.008),
            lib.cone('tieL', (x - 0.075, y, z), 0.075, 0.14, black, rot=(0, math.pi / 2, 0), tip=0.02),
            lib.cone('tieR', (x + 0.075, y, z), 0.075, 0.14, black, rot=(0, -math.pi / 2, 0), tip=0.02),
            lib.sphere('tieK', (x, y - 0.015, z), (0.036, 0.036, 0.036), black)]


ACCESSORIES = {'hat_beanie': hat_beanie, 'hat_crown': hat_crown, 'hat_bow': hat_bow, 'hat_flowers': hat_flowers,
               'neck_collar': neck_collar, 'neck_bandana': neck_bandana, 'neck_scarf': neck_scarf, 'neck_bowtie': neck_bowtie}
