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


ACCESSORIES = {'hat_beanie': hat_beanie, 'hat_crown': hat_crown}
