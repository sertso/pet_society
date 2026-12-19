"""Yard items built from primitives. Each builder puts one item at the origin,
standing on z=0, front facing the camera (-Y / +X side)."""
import math, random
from . import lib

M = {}


def m(key, color, rough=0.55, **kw):
    if key not in M:
        M[key] = lib.mat(key, color, rough, **kw)
    return M[key]


# ---------- beds (tier = cat rarity it fits)
def bed_common():  # cardboard box with a blanket
    c = m('card', '#c99a63', 0.8)
    lib.box('base', (0, 0, 0.04), (0.9, 0.7, 0.08), c, 0.01)
    for x, y, sx, sy in ((0, -0.34, 0.9, 0.04), (0, 0.34, 0.9, 0.04), (-0.44, 0, 0.04, 0.7), (0.44, 0, 0.04, 0.7)):
        lib.box('wall', (x, y, 0.2), (sx, sy, 0.4), c, 0.01)
    lib.box('flap', (0, 0.42, 0.42), (0.9, 0.04, 0.3), c, 0.01, rot=(0.6, 0, 0))
    lib.sphere('blanket', (0, 0, 0.2), (0.4, 0.3, 0.1), m('blanket', '#f3e3c7', 0.9))


def bed_uncommon():  # round cushion bed
    lib.cyl('base', (0, 0, 0.11), 0.55, 0.22, m('bedblue', '#7fa9d1', 0.85), 0.05)
    lib.torus('rim', (0, 0, 0.24), 0.48, 0.14, m('bedblue', '#7fa9d1', 0.85))
    lib.cyl('cush', (0, 0, 0.22), 0.42, 0.08, m('cream', '#f3e8d6', 0.9), 0.03)


def bed_rare():  # wicker basket + pillow
    wick = lib.banded('wicker', '#d9b27a', '#a87a45', scale=6.0, direction='Z', width=0.5)
    lib.cyl('basket', (0, 0, 0.17), 0.52, 0.34, wick, 0.05)
    lib.torus('lip', (0, 0, 0.34), 0.52, 0.05, m('wood2', '#b9824e', 0.6))
    lib.sphere('pillow', (0, 0, 0.36), (0.45, 0.45, 0.1), m('sage', '#a9c79a', 0.85))


def bed_epic():  # little cat tent with pom-pom
    lib.cone('tent', (0, 0, 0.45), 0.6, 0.9, m('plum', '#9b7fc4', 0.85), tip=0.02)
    lib.sphere('door', (0.3, -0.3, 0.2), (0.2, 0.05, 0.22), m('night', '#3e3552', 0.9), rot=(-0.55, 0, math.radians(45)))
    lib.sphere('pom', (0, 0, 0.93), (0.08, 0.08, 0.08), m('gold', '#f1c04a', 0.3, metal=0.5))
    lib.cyl('mat', (0, 0, 0.02), 0.6, 0.04, m('cream', '#f3e8d6', 0.9), 0.01)


def bed_legendary():  # royal velvet cushion with gold frame
    gold = m('gold', '#f1c04a', 0.3, metal=0.5)
    lib.box('frame', (0, 0, 0.1), (1.0, 0.8, 0.2), gold, 0.06)
    lib.sphere('cushion', (0, 0, 0.27), (0.46, 0.36, 0.12), m('velvet', '#b8324a', 0.75, sss=0.1))
    for x in (-0.46, 0.46):
        for y in (-0.36, 0.36):
            lib.sphere('knob', (x, y, 0.24), (0.07, 0.07, 0.07), gold)
    for x in (-0.42, 0.42):  # tassels
        lib.cone('tassel', (x, -0.38, 0.12), 0.04, 0.12, gold, rot=(math.pi, 0, 0))


# ---------- food (bowl + contents per tier)
def _bowl(color='#e5735f', inner='#7a4a2e'):
    lib.cyl('bowl', (0, 0, 0.09), 0.3, 0.18, m('bowl' + color, color, 0.45), 0.05)
    lib.cyl('in', (0, 0, 0.16), 0.24, 0.04, m('bowlin' + inner, inner, 0.6), 0.01)


def bowl_empty():  # the yard bowl before food is poured in: clean light-pink inside, raised rim
    color = '#e5735f'
    lib.cyl('bowl', (0, 0, 0.09), 0.3, 0.18, m('bowl' + color, color, 0.45), 0.05)
    lib.cyl('in', (0, 0, 0.175), 0.25, 0.02, m('bowlpink', '#f8cdc2', 0.5), 0.005)
    lib.torus('rim', (0, 0, 0.19), 0.265, 0.035, m('bowl' + color, color, 0.45))


def food_common():
    _bowl(); random.seed(1)
    for _ in range(12):
        a, r = random.random() * 6.28, random.random() * 0.17
        lib.sphere('kib', (math.cos(a) * r, math.sin(a) * r, 0.2), (0.04, 0.04, 0.03), m('kib', '#9a5b2e', 0.8))


def food_uncommon():  # tuna chunks
    _bowl('#7fa9d1'); random.seed(2)
    for _ in range(7):
        a, r = random.random() * 6.28, random.random() * 0.14
        lib.box('tuna', (math.cos(a) * r, math.sin(a) * r, 0.21), (0.09, 0.07, 0.06), m('tuna', '#f0a3a0', 0.6, sss=0.2), 0.02, rot=(0, 0, a))


def food_rare():  # chicken drumstick
    _bowl('#f1c04a')
    lib.sphere('meat', (0.02, 0, 0.24), (0.15, 0.1, 0.08), m('roast', '#c97b3e', 0.6), rot=(0, 0, 0.4))
    lib.capsule('bone', (-0.12, -0.06, 0.24), (-0.24, -0.12, 0.28), 0.025, m('bone', '#f6efe2', 0.5))
    lib.sphere('knuckle', (-0.25, -0.12, 0.29), (0.035, 0.035, 0.035), m('bone', '#f6efe2', 0.5))


def food_epic():  # salmon slices + herbs on a plate
    lib.cyl('plate', (0, 0, 0.03), 0.36, 0.06, m('plate', '#fbf6ec', 0.4), 0.02)
    sal = lib.banded('salmon', '#f39a6b', '#fbd0b8', scale=9.0, direction='X', width=0.4)
    for i in range(3):
        lib.box('slice', (-0.12 + i * 0.12, 0, 0.09 + i * 0.01), (0.1, 0.26, 0.05), sal, 0.02, rot=(0, 0.3, 0))
    for p in ((0.16, 0.12), (-0.18, -0.14), (0.2, -0.1)):
        lib.sphere('herb', (p[0], p[1], 0.08), (0.04, 0.04, 0.02), m('herb', '#6fa356', 0.7))


def food_legendary():  # golden fish on a gold plate
    gold = m('gold', '#f1c04a', 0.3, metal=0.5)
    lib.cyl('plate', (0, 0, 0.03), 0.38, 0.06, gold, 0.02)
    fish = m('goldfish', '#ffcf5a', 0.25, metal=0.3)
    lib.sphere('fish', (0, 0, 0.13), (0.24, 0.1, 0.08), fish)
    lib.cone('fin', (0.27, 0, 0.13), 0.09, 0.14, fish, rot=(0, math.pi / 2, 0))
    lib.sphere('eyef', (-0.17, -0.07, 0.15), (0.02, 0.01, 0.02), m('eye', '#1c1c22', 0.1))
    for p in ((0.1, -0.25, 0.3), (-0.25, 0.2, 0.35), (0.3, 0.15, 0.28)):
        lib.sphere('spark', p, (0.025, 0.025, 0.025), m('spark', '#fff6c8', 0.1, metal=0.2))


# ---------- toys
def toy_yarn():
    y = m('yarn', '#b39ad9', 0.85)
    lib.sphere('ball', (0, 0, 0.2), (0.2, 0.2, 0.2), y)
    for a in (0, 1.0, 2.1):
        lib.torus('wind', (0, 0, 0.2), 0.2, 0.012, y, rot=(a, 0.6, a * 0.7))
    lib.tube('thread', [(0.1, -0.15, 0.03), (0.3, -0.35, 0.02), (0.15, -0.5, 0.02)], 0.012, y)


def toy_mouse():
    g = m('mouse', '#a9a9b4', 0.8)
    lib.sphere('body', (0, 0, 0.09), (0.16, 0.09, 0.09), g)
    for s in (-1, 1):
        lib.sphere('ear', (-0.1, s * 0.06, 0.17), (0.04, 0.015, 0.04), m('pink', '#f2a0a8', 0.5))
    lib.sphere('nose', (-0.16, 0, 0.09), (0.02, 0.02, 0.02), m('pink', '#f2a0a8', 0.5))
    lib.tube('tail', [(0.15, 0, 0.06), (0.3, 0.08, 0.02), (0.38, -0.05, 0.02)], 0.01, m('pink', '#f2a0a8', 0.5))


def toy_feather():
    lib.capsule('stick', (0, 0, 0.02), (0.15, 0.1, 0.65), 0.02, m('wood', '#d9a066', 0.6))
    for i, c in enumerate(('#e5735f', '#f1c04a', '#7fa9d1')):
        lib.sphere('feather', (0.17 + i * 0.03, 0.12 - i * 0.04, 0.72 - i * 0.05), (0.05, 0.03, 0.12), m('f' + c, c, 0.8), rot=(0.4, 0.3 * i, 0))


def toy_box():
    c = m('card', '#c99a63', 0.8)
    for x, y, sx, sy in ((0, -0.24, 0.5, 0.03), (0, 0.24, 0.5, 0.03), (-0.24, 0, 0.03, 0.5), (0.24, 0, 0.03, 0.5)):
        lib.box('wall', (x, y, 0.18), (sx, sy, 0.36), c, 0.01)
    lib.box('base', (0, 0, 0.02), (0.5, 0.5, 0.04), c, 0.01)
    lib.box('flap', (0, -0.33, 0.38), (0.5, 0.03, 0.22), c, 0.01, rot=(-0.7, 0, 0))


def toy_bell_ball():
    lib.sphere('ball', (0, 0, 0.13), (0.13, 0.13, 0.13), m('red', '#e5735f', 0.5))
    lib.torus('stripe', (0, 0, 0.13), 0.13, 0.02, m('cream', '#f3e8d6', 0.9))
    lib.sphere('bell', (0, 0, 0.27), (0.04, 0.04, 0.04), m('gold', '#f1c04a', 0.3, metal=0.5))


def toy_scratch_post():
    rope = lib.banded('rope', '#d9c29a', '#b39b70', scale=14.0, direction='Z', width=0.5)
    lib.box('base', (0, 0, 0.04), (0.5, 0.5, 0.08), m('cream', '#f3e8d6', 0.9), 0.03)
    lib.cyl('post', (0, 0, 0.45), 0.09, 0.8, rope, 0.01)
    lib.box('top', (0, 0, 0.87), (0.4, 0.4, 0.06), m('cream', '#f3e8d6', 0.9), 0.03)
    lib.tube('string', [(0.15, 0, 0.85), (0.18, -0.02, 0.6), (0.17, 0, 0.5)], 0.01, m('red', '#e5735f', 0.5))
    lib.sphere('pom', (0.17, 0, 0.48), (0.04, 0.04, 0.04), m('red', '#e5735f', 0.5))


# ---------- decor
def decor_flowerpot():
    lib.cyl('pot', (0, 0, 0.15), 0.18, 0.3, m('terra', '#c8614a', 0.7), 0.03)
    for i in range(5):
        a = i * 1.26
        lib.sphere('leaf', (math.cos(a) * 0.1, math.sin(a) * 0.1, 0.36), (0.1, 0.1, 0.08), m('leaf', '#6fa356', 0.75))
        lib.sphere('bloom', (math.cos(a + 0.6) * 0.12, math.sin(a + 0.6) * 0.12, 0.44), (0.05, 0.05, 0.04), m('flower', '#f4a9b8', 0.6))


def decor_lantern():
    dark = m('iron', '#3e3a40', 0.5, metal=0.4)
    lib.cyl('pole', (0, 0, 0.4), 0.03, 0.8, dark)
    lib.cyl('foot', (0, 0, 0.03), 0.14, 0.06, dark, 0.02)
    lib.box('lamp', (0, 0, 0.88), (0.2, 0.2, 0.24), m('glow', '#ffe2a0', 0.3, sss=0.4), 0.02)
    lib.cone('cap', (0, 0, 1.05), 0.17, 0.12, dark)


def decor_bench():
    w = m('wood', '#d9a066', 0.6)
    for i in range(3):
        lib.box('slat', (0, -0.1 + i * 0.1, 0.32), (0.9, 0.09, 0.05), w, 0.015)
    lib.box('back', (0, 0.15, 0.55), (0.9, 0.05, 0.3), w, 0.015)
    for x in (-0.38, 0.38):
        lib.box('leg', (x, 0, 0.16), (0.06, 0.3, 0.32), m('wood2', '#b9824e', 0.6), 0.015)


def decor_rug():
    rug = lib.banded('rugb', '#e5a07f', '#f3e3c7', scale=3.0, direction='X', width=0.5)
    lib.cyl('rug', (0, 0, 0.01), 0.55, 0.02, rug, 0.005).scale = (1, 0.7, 1)


def decor_cat_house():
    lib.box('house', (0, 0, 0.3), (0.6, 0.6, 0.6), m('wallc', '#f3e3c7', 0.7), 0.04)
    for s in (-1, 1):
        lib.box('roof', (0, s * 0.18, 0.72), (0.7, 0.45, 0.06), m('trim', '#c8614a', 0.6), 0.02, rot=(s * -0.7, 0, 0))
    lib.cyl('hole', (0, -0.3, 0.25), 0.15, 0.03, m('night', '#3e3552', 0.9), 0.01, rot=(math.pi / 2, 0, 0))


def decor_sign():
    w = m('wood', '#d9a066', 0.6)
    lib.box('post', (0, 0, 0.35), (0.07, 0.07, 0.7), m('wood2', '#b9824e', 0.6), 0.02)
    lib.box('board', (0, -0.05, 0.68), (0.8, 0.05, 0.28), w, 0.02)
    import bpy
    bpy.ops.object.text_add(location=(0, -0.08, 0.64), rotation=(math.pi / 2, 0, 0))
    t = bpy.context.object; t.data.body = 'Porchlings'; t.data.align_x = 'CENTER'; t.data.size = 0.13
    t.data.extrude = 0.008; t.data.materials.append(m('ink', '#5a3a28', 0.6))


# ---------- pickups / tokens
def pickup_coin():
    lib.cyl('coin', (0, 0, 0.12), 0.12, 0.035, m('gold', '#f1c04a', 0.3, metal=0.5), 0.01, rot=(math.pi / 2, 0, math.pi / 4))
    lib.cyl('rim', (0, 0, 0.12), 0.085, 0.045, m('gold2', '#e0a92e', 0.3, metal=0.5), 0.005, rot=(math.pi / 2, 0, math.pi / 4))


def pickup_gift():
    lib.box('box', (0, 0, 0.14), (0.28, 0.28, 0.28), m('giftb', '#7fa9d1', 0.6), 0.02)
    rib = m('ribbon', '#f4a9b8', 0.5)
    lib.box('rib1', (0, 0, 0.145), (0.3, 0.06, 0.29), rib, 0.01)
    lib.box('rib2', (0, 0, 0.145), (0.06, 0.3, 0.29), rib, 0.01)
    for s in (-1, 1):
        lib.torus('bow', (s * 0.06, 0, 0.31), 0.05, 0.018, rib, rot=(math.pi / 2, 0, 0))


def pickup_blueprint():
    lib.cyl('roll', (0, 0, 0.08), 0.07, 0.4, m('bp', '#5b8fd1', 0.7), 0.01, rot=(0, math.pi / 2, 0))
    lib.box('sheet', (0, -0.12, 0.01), (0.36, 0.22, 0.01), m('bp', '#5b8fd1', 0.7), 0.002)
    lib.torus('tie', (0, 0, 0.08), 0.072, 0.01, m('cream', '#f3e8d6', 0.9), rot=(0, math.pi / 2, 0))


def pickup_sitter_token():
    lib.cyl('badge', (0, 0, 0.13), 0.13, 0.04, m('mint', '#8fd1b8', 0.5), 0.01, rot=(math.pi / 2, 0, math.pi / 4))
    pink = m('pink', '#f2a0a8', 0.5)
    for dx, dz, r in ((0, -0.025, 0.045), (-0.055, 0.04, 0.025), (0, 0.065, 0.025), (0.055, 0.04, 0.025)):
        lib.sphere('pad', (dx * 0.7 + 0.02, -dx * 0.7 - 0.02, 0.13 + dz), (r, r, r), pink)


ITEMS = {k: v for k, v in globals().items() if k.split('_')[0] in ('bed', 'bowl', 'food', 'toy', 'decor', 'pickup') and callable(v)}
