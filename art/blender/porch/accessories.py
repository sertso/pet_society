"""Accessories (hats first), built in head-bone space so they fit every body type.
They are rendered once per direction at rest pose; the game places them on the
per-frame head anchor from the cat atlas (x, y, angle)."""
import math
from . import lib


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


# ---------- neck items (still authored in head space: they follow the head's tilt)
def _neck(P):
    (x, y, z), s = _head_frame(P)
    return (x, y + 0.1, z - 0.25 * s), s


def neck_collar(P):  # red collar with a gold bell
    (x, y, z), s = _neck(P)
    return [lib.torus('collar', (x, y, z), 0.21 * s, 0.055, lib.mat('collar', '#d9534f', 0.5), rot=(-0.35, 0, 0)),
            lib.sphere('bell', (x, y - 0.24 * s, z - 0.1), (0.085, 0.085, 0.085), lib.mat('gold', '#f1c04a', 0.3, metal=0.5))]


def neck_bandana(P):  # blue bandana: band + a triangle under the chin
    (x, y, z), s = _neck(P)
    blue = lib.banded('bandana', '#5b8fd1', '#4a7bbb', scale=14.0, direction='X', width=0.3)
    return [lib.torus('band', (x, y, z), 0.21 * s, 0.05, blue, rot=(-0.35, 0, 0)),
            lib.cone('tri', (x, y - 0.18 * s, z - 0.12), 0.22 * s, 0.3, blue, rot=(math.pi - 0.3, 0, 0), tip=0.01)]


def neck_scarf(P):  # chunky knitted scarf with a hanging end
    (x, y, z), s = _neck(P)
    knit = lib.banded('scarf', '#c8324a', '#f3e3c7', scale=9.0, direction='Z', width=0.5)
    return [lib.torus('wrap', (x, y, z), 0.22 * s, 0.08, knit, rot=(-0.35, 0, 0)),
            lib.box('end', (x + 0.1 * s, y - 0.24 * s, z - 0.18), (0.14, 0.06, 0.3), knit, 0.02, rot=(0.25, 0, 0.2))]


def neck_bowtie(P):  # dapper black bow tie
    (x, y, z), s = _neck(P)
    black = lib.mat('tie', '#2e2b33', 0.45)
    cy, cz = y - 0.24 * s, z - 0.07
    return [lib.cone('tieL', (x - 0.09, cy, cz), 0.09, 0.15, black, rot=(0, math.pi / 2, 0), tip=0.01),
            lib.cone('tieR', (x + 0.09, cy, cz), 0.09, 0.15, black, rot=(0, -math.pi / 2, 0), tip=0.01),
            lib.sphere('tieK', (x, cy - 0.015, cz), (0.045, 0.045, 0.045), black)]


ACCESSORIES = {'hat_beanie': hat_beanie, 'hat_crown': hat_crown, 'hat_bow': hat_bow, 'hat_flowers': hat_flowers,
               'neck_collar': neck_collar, 'neck_bandana': neck_bandana, 'neck_scarf': neck_scarf, 'neck_bowtie': neck_bowtie}
