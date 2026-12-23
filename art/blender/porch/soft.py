"""Soft one-piece cat body ("v2" model).

The body is not glued together from primitives: for every pose the torso, neck, head, legs and tail
are blended into ONE smooth surface (signed distance field + marching cubes), so joints never show
seams and the tail is a single curve. It follows the same skeleton as rig.py, so all shared
animations and the head anchors for hats keep working.

The face (eyes, nose, mouth, whiskers, blush) is modelled on top of the head surface.
Units are Blender metres, the cat faces -Y, positions are in armature space.
"""
import math
import bpy
import numpy as np
from mathutils import Matrix, Quaternion, Vector
from skimage.measure import marching_cubes
from . import lib

F = np.float32
FAR = F(9.0)
GROUND = 0.075  # lowest height of an ankle

# In these poses the tail lies on the ground around the body instead of hanging from its bones.
SITTING = {'sit_idle', 'coin_drop', 'wash_paw', 'bat_toy', 'purr'}
LIFTED = {'wash_paw': 'FL', 'coin_drop': 'FR', 'bat_toy': 'FR'}  # the front paw that is busy while sitting

# Closed eyes are drawn as a curved lid line: 'up' = happy ^, 'down' = resting.
HAPPY_EYES = {'happy', 'bonded', 'purr', 'eat', 'coin_drop', 'rub_leg'}
EYE_CLOSED_BELOW = 0.45


# ---------- distance helpers (p = tuple of x, y, z arrays)

def _ellipsoid(p, c, r):
    x, y, z = ((p[i] - F(c[i])) / F(r[i]) for i in range(3))
    k0 = np.sqrt(x * x + y * y + z * z)
    k1 = np.sqrt((x / F(r[0])) ** 2 + (y / F(r[1])) ** 2 + (z / F(r[2])) ** 2)
    return k0 * (k0 - 1) / np.maximum(k1, F(1e-6))


def _round_cone(rad, z, r1, r2, h):
    """Ball r1 at z=0 and ball r2 at z=h joined by their common tangent cone; rad = distance from the axis."""
    b = (r1 - r2) / h
    a = math.sqrt(1 - b * b)
    k = z * F(a) - rad * F(b)
    side = rad * F(a) + z * F(b) - F(r1)
    return np.where(k < 0, np.sqrt(rad * rad + z * z) - F(r1),
                    np.where(k > a * h, np.sqrt(rad * rad + (z - F(h)) ** 2) - F(r2), side))


def _smin(a, b, k):
    h = np.maximum(F(k) - np.abs(a - b), 0) / F(k)
    return np.minimum(a, b) - h * h * F(k * 0.25)


def _smooth(x, a, b):
    t = np.clip((x - a) / (b - a), 0, 1)
    return t * t * (3 - 2 * t)


def _spline(pts, n):
    """Catmull-Rom through pts, n samples; also the 0-1 parameter of each sample."""
    pts = [np.array(q, float) for q in pts]
    q = [2 * pts[0] - pts[1]] + pts + [2 * pts[-1] - pts[-2]]
    seg = len(pts) - 1
    out = []
    us = np.linspace(0, 1, n)
    for u in us:
        i = min(int(u * seg), seg - 1)
        t = u * seg - i
        a, b, c, d = q[i:i + 4]
        out.append(0.5 * (2 * b + (c - a) * t + (2 * a - 5 * b + 4 * c - d) * t * t + (3 * b - a - 3 * c + d) * t ** 3))
    return np.array(out), us


def _tube(p, pts, us, radii):
    """Tapered tube along a polyline: (distance, parameter along it)."""
    if p[0].ndim == 3:  # a grid: only the block around the tube matters, the rest is "far"
        pad = max(radii) + 0.16
        lines = (p[0][:, 0, 0], p[1][0, :, 0], p[2][0, 0, :])
        block = tuple(slice(*np.searchsorted(lines[i], (pts[:, i].min() - pad, pts[:, i].max() + pad))) for i in range(3))
        dist = np.full(p[0].shape, FAR, F)
        along = np.zeros(p[0].shape, F)
        dist[block], along[block] = _segments(tuple(a[block] for a in p), pts, us, radii)
        return dist, along
    return _segments(p, pts, us, radii)


def _segments(p, pts, us, radii):
    best = np.full(p[0].shape, FAR, F)
    par = np.zeros(p[0].shape, F)
    wsum = np.full(p[0].shape, 1e-30, F)
    for a, b, ua, ub, ra, rb in zip(pts[:-1], pts[1:], us[:-1], us[1:], radii[:-1], radii[1:]):
        ab = b - a
        L = max(float(ab @ ab), 1e-9)
        q = [p[i] - F(a[i]) for i in range(3)]
        t = np.clip((q[0] * F(ab[0]) + q[1] * F(ab[1]) + q[2] * F(ab[2])) / F(L), 0, 1)
        d = np.sqrt(sum((q[i] - t * F(ab[i])) ** 2 for i in range(3))) - (F(ra) + t * F(rb - ra))
        best = np.minimum(best, d)
        if p[0].ndim == 1:  # colours only: blend the parameter so markings stay smooth where a leg folds
            w = np.exp(-(np.maximum(d, F(-0.2)) + F(0.2)) / F(0.02)).astype(F)
            par += w * (F(ua) + t * F(ub - ua))
            wsum += w
    return best, par / wsum


def _xf(m, p):
    return tuple(p[0] * F(m[i][0]) + p[1] * F(m[i][1]) + p[2] * F(m[i][2]) + F(m[i][3]) for i in range(3))


class SoftCat:
    def __init__(self, arm, look, P, voxel=0.010):
        self.arm, self.look, self.P, self.voxel = arm, look, P, voxel
        g, S, BL = P['g'], P['head'], P['bl']
        self.S, self.g, self.BL = S, g, BL
        self.hip = arm['hip']
        self.hy, self.hz = -BL / 2 - 0.06, self.hip + 0.40
        self._read_coat(look['coat'])
        self.rest = {b.name: b.matrix_local.copy() for b in arm.data.bones}
        self.fur = self._fur_material()
        self.body = None
        self.face = {}
        self._build_face()

    def _read_coat(self, coat):
        """Colours and markings of a look. Everything but `base` has a default:
        pattern  tabby | solid | bicolor | patches | spots | points | stars
        base, stripe (markings), white (bib, belly, muzzle, socks), muzzle, sock, tip (tail end), ear, blush
        eye = iris colour (none: plain dark eyes), pupil, line (mouth), lid (closed eyes), whisker
        ear_tuft = pointed lynx tips"""
        c = dict(coat)
        self.pattern = c.pop('pattern', 'tabby')
        self.ear_tuft = c.pop('ear_tuft', False)
        self.markings = 'white' in c
        # How much of the marking colour the outside of the ears takes, and from which height.
        self.ear_dark, self.ear_fade = {'tabby': (0.55, (0.1, 0.24)), 'spots': (0.8, (0.1, 0.22)), 'points': (1.0, (-0.06, 0.06)),
                                        'stars': (0.0, (0.1, 0.2)), 'patches': (0.0, (0.1, 0.2))}.get(self.pattern, (0.0, (0.1, 0.2)))
        c.setdefault('stripe', c['base'])
        c.setdefault('white', c['base'])
        c.setdefault('muzzle', c['white'])
        c.setdefault('sock', c['white'])
        c.setdefault('tip', c['stripe'])
        c.setdefault('ear', '#f59a9c')
        c.setdefault('blush', '#f58c7c')
        c.setdefault('nose', '#ee8f98')
        c.setdefault('line', '#5a2e24')
        c.setdefault('lid', c['line'])
        c.setdefault('whisker', '#fffaf0')
        self.hex = c
        self.col = {k: np.array(lib.hexc(v)) for k, v in c.items()}

    # ---------- shape

    def _torso(self, p):
        h, g, BL = self.hip, self.g, self.BL
        d = _ellipsoid(p, (0, 0.02, h + 0.12), (0.235 * g, BL / 2 - 0.01, 0.225 * g))
        d = _smin(d, _ellipsoid(p, (0, BL / 2 - 0.19, h + 0.10), (0.25 * g, 0.23, 0.235 * g)), 0.12)  # round rump
        d = _smin(d, _ellipsoid(p, (0, -BL / 2 + 0.12, h + 0.09), (0.19 * g, 0.18, 0.22 * g)), 0.12)  # chest
        if g > 1.2:  # a round tummy
            d = _smin(d, _ellipsoid(p, (0, 0.06, h + 0.05), (0.31, 0.34, 0.25)), 0.10)
        if self.P['ruff']:  # a long-haired chest: a big soft bib that ends in locks
            x = np.abs(p[0])
            d = _smin(d, _ellipsoid(p, (0, -BL / 2 + 0.04, h + 0.10), (0.215, 0.185, 0.195)), 0.07)
            q = (x, p[1], p[2])
            for a, b, r in (((0, 0.00, 0.04), (0, -0.115, -0.105), 0.11), ((0.12, 0.02, 0.05), (0.15, -0.07, -0.075), 0.10)):
                d = _smin(d, self._lock(q, (a[0], a[1] - BL / 2, h + a[2]), (b[0], b[1] - BL / 2, h + b[2]), r, 0.04), 0.09)
        return d

    @staticmethod
    def _lock(p, a, b, r, tip=0.012):
        """A pointed lock of fur from a to b."""
        d, _ = _segments(p, np.array([a, b], float), (0, 1), (r, tip))
        return d

    def _head(self, p):
        S, y, z = self.S, self.hy, self.hz
        x = np.abs(p[0])
        q = (x, p[1], p[2])
        d = _ellipsoid(q, (0, y, z), (0.305 * S, 0.27 * S, 0.265 * S))
        f = 1.16 if self.P['g'] > 1.2 else 1.0  # chubby cats have jowls
        d = _smin(d, _ellipsoid(q, (0.17 * f * S, y - 0.06 * S, z - 0.09 * f * S), (0.155 * f * S, 0.17 * S, 0.135 * f * S)), 0.08)  # cheeks
        d = _smin(d, _ellipsoid(q, (0.052 * S, y - 0.245 * S, z - 0.088 * S), (0.078 * S, 0.07 * S, 0.06 * S)), 0.035)  # muzzle puffs
        d = _smin(d, _ellipsoid(q, (0, y - 0.215 * S, z - 0.14 * S), (0.06 * S, 0.06 * S, 0.045 * S)), 0.03)  # chin
        if self.P['ruff']:  # cheek fluff
            for a, b, r in (((0.18, -0.02, -0.06), (0.375, 0.02, -0.165), 0.14),):
                d = _smin(d, self._lock(q, (a[0] * S, y + a[1], z + a[2] * S), (b[0] * S, y + b[1], z + b[2] * S), r * S, 0.03 * S), 0.07)
        return d

    def _ear_frame(self, s):
        """Local ear space: origin at the base, +Z to the tip, -Y the open front."""
        S = self.S
        m = Matrix.Translation((s * 0.175 * S, self.hy + 0.02, self.hz + 0.15 * S)) @ Matrix.Rotation(s * 0.36, 4, 'Y') @ Matrix.Rotation(s * 0.25, 4, 'Z') @ Matrix.Rotation(0.06, 4, 'X')
        return m

    def _ear(self, q):
        """Rounded triangle with a soft hollow; q in ear space. Returns distance, inner-ear mask."""
        S = self.S
        H = 0.215 * S
        flat = 0.55
        x, y, z = q[0], q[1] / F(flat), q[2]
        d = _round_cone(np.sqrt(x * x + y * y), z, 0.150 * S, 0.036 * S, H) * F(0.62)
        yi = (q[1] + F(0.088 * S)) / F(0.75)
        di = _round_cone(np.sqrt(x * x + yi * yi), z - F(0.02 * S), 0.104 * S, 0.022 * S, H * 0.85) * F(0.8)
        inner = _smooth(-di, -0.016, -0.004)
        k = 0.02
        h = np.maximum(F(k) - np.abs(-di - d), 0) / F(k)
        d = np.maximum(d, -di) + h * h * F(k * 0.25)
        if self.ear_tuft:
            d = _smin(d, self._lock(q, (0, 0, H * 0.9), (0, 0.01, H + 0.075 * S), 0.034 * S, 0.009), 0.02)
        return d, inner

    # ---------- colours (rest space of each part)

    def _mix(self, a, b, t):
        return a * (1 - t[..., None]) + b * t[..., None]

    def _flat(self, x, key='base'):
        return np.broadcast_to(self.col[key], (*x.shape, 3))

    @staticmethod
    def _wobble(p, f=11.0):
        """Cheap smooth noise, about -1..1, for hand-painted looking edges."""
        x, y, z = p
        return (np.sin(f * x + 1.7 * np.sin(f * 0.7 * y + 0.4)) + np.sin(f * 1.1 * y + 1.3 * np.sin(f * 0.8 * z + 2.1)) + np.sin(f * 0.9 * z + 1.5 * np.sin(f * 0.6 * x + 4.0))) / 3

    def _dots(self, p, cell, size, seed=0.0):
        """Random dots, one in most cells of a 3D grid: (distance / radius of the nearest one, its random number)."""
        q = [a / cell for a in p]
        base = [np.floor(a) for a in q]
        best, rnd = np.full(q[0].shape, 9.0), np.zeros(q[0].shape)
        for i in (-1, 0, 1):
            for j in (-1, 0, 1):
                for k in (-1, 0, 1):
                    c = [base[0] + i, base[1] + j, base[2] + k]
                    h = [np.modf(np.abs(np.sin(c[0] * a + c[1] * b2 + c[2] * d + seed) * 43758.5453))[0]
                         for a, b2, d in ((127.1, 311.7, 74.7), (269.5, 183.3, 246.1), (113.5, 271.9, 124.6), (57.3, 91.7, 201.3))]
                    dist = np.sqrt(sum((q[n] - c[n] - 0.2 - 0.6 * h[n]) ** 2 for n in range(3)))
                    dist = dist / (size * (0.65 + 0.7 * h[3]))
                    m = dist < best
                    best, rnd = np.where(m, dist, best), np.where(m, h[3], rnd)
        return best, rnd

    def _marks(self, p, where):
        """Coat pattern of the non-tabby cats at rest-space points p; `where` is torso, head, leg or tail."""
        out = self._flat(p[0])
        if self.pattern == 'spots':  # rosettes: a dark broken ring with a warm middle
            cell = {'torso': 0.125, 'head': 0.085, 'leg': 0.07, 'tail': 0.09}[where]
            d, rnd = self._dots(p, cell, 0.42)
            d = d + 0.16 * self._wobble(p, 55)
            big = (cell > 0.1) * _smooth(rnd, 0.35, 0.45)
            out = self._mix(out, self.col['stripe'], 1 - _smooth(d, 0.82, 1.02))
            out = self._mix(out, self.col['mid'], big * (1 - _smooth(d, 0.42, 0.60)))
        elif self.pattern == 'stars':
            cell = {'torso': 0.095, 'head': 0.085, 'leg': 0.075, 'tail': 0.08}[where]
            d, rnd = self._dots(p, cell, 0.20)
            out = self._mix(out, self.col['stripe'], (1 - _smooth(d, 0.8, 1.05)) * _smooth(rnd, 0.22, 0.23))
        elif self.pattern == 'patches':
            for (x, y, z), rad, key in self.PATCHES.get(where, ()):
                S = self.S if where == 'head' else 1.0
                o = (0, self.hy, self.hz) if where == 'head' else (0, 0, self.hip)
                d = np.sqrt((p[0] - o[0] - x * S) ** 2 + (p[1] - o[1] - y * S) ** 2 + (p[2] - o[2] - z * S) ** 2) / (rad * S)
                out = self._mix(out, self.col[key], 1 - _smooth(d + 0.12 * self._wobble(p, 17), 0.94, 1.02))
        return out

    # Hand-placed patches: centre (x, y, z), radius, colour. +x is the side the player sees most.
    PATCHES = dict(
        torso=(((0.22, 0.03, 0.27), 0.20, 'stripe'), ((0.10, 0.36, 0.20), 0.19, 'dark'), ((-0.20, -0.12, 0.28), 0.17, 'dark'),
               ((-0.22, 0.24, 0.10), 0.20, 'stripe'), ((0.27, 0.22, 0.0), 0.11, 'stripe')),
        head=(((0.20, -0.10, 0.17), 0.215, 'stripe'), ((-0.22, 0.0, 0.18), 0.20, 'dark'), ((0.02, 0.27, 0.0), 0.17, 'stripe')))

    def _torso_color(self, p):
        c, h, BL = self.col, self.hip, self.BL
        x, y, z = p
        side = np.abs(x)
        if self.pattern == 'tabby':
            wob = 0.035 * np.sin(9 * side + 2.0) + 0.02 * np.sin(17 * z)
            band = 0.5 + 0.5 * np.cos((y + wob + 0.02) * 2 * math.pi / 0.185)
            s = _smooth(band, 0.56, 0.80) * _smooth(z, h - 0.02, h + 0.14)
            s = np.maximum(s, _smooth(-side, -0.055, -0.03) * _smooth(z, h + 0.2, h + 0.27))  # line along the spine
            out = self._mix(self._flat(x), c['stripe'], s)
        else:
            out = self._marks(p, 'torso')
        if not self.markings:
            return out
        belly = 1 - _smooth(z, h - 0.10, h - 0.03)
        w, top = (0.05, 0.03) if self.pattern == 'bicolor' else (0.0, 0.0)
        bib = _smooth(-(y + 0.30 - w), 0.0, 0.07) * (1 - _smooth(side, 0.10 + w, 0.16 + w)) * (1 - _smooth(z, h + 0.19 + top, h + 0.27 + top))
        return self._mix(out, c['white'], np.maximum(belly, bib))

    def _head_color(self, p):
        c = self.col
        x, y, z = p[0] / self.S, (p[1] - self.hy) / self.S, (p[2] - self.hz) / self.S
        ax = np.abs(x)
        if self.pattern == 'tabby':
            # Forehead "M": a centre stripe and one on each side, running back over the skull.
            front = _smooth(z, 0.115, 0.15)
            w = 0.021 * (0.55 + 0.45 * _smooth(z, 0.12, 0.2))
            m = (1 - _smooth(ax, w, w + 0.014))
            m = np.maximum(m, 1 - _smooth(np.abs(ax - (0.072 + 0.10 * (z - 0.12))), w, w + 0.014))
            s = m * front * (1 - _smooth(y, 0.05, 0.14))
            # Two swooshes on each cheek, from the outer edge toward the eye.
            for z0 in (-0.005, -0.085):
                line = np.abs(z - (z0 + 0.22 * (y + 0.1)))
                s = np.maximum(s, (1 - _smooth(line, 0.013, 0.028)) * _smooth(ax, 0.215, 0.255))
            # Rings at the back of the head.
            back = 0.5 + 0.5 * np.cos((y - 0.14) * 2 * math.pi / 0.15)
            s = np.maximum(s, _smooth(back, 0.6, 0.82) * _smooth(y, 0.05, 0.1) * _smooth(z, 0.0, 0.1))
            out = self._mix(self._flat(x), c['stripe'], s)
        else:
            out = self._marks(p, 'head')
        if self.pattern == 'spots':  # keep the face clean: spots fade out around the eyes
            clear = (1 - _smooth(np.sqrt((ax / 0.24) ** 2 + ((z - 0.0) / 0.13) ** 2), 0.85, 1.05)) * _smooth(-y, 0.08, 0.14)
            out = out * (1 - clear[..., None]) + self._flat(x) * clear[..., None]
        if self.pattern == 'points':  # soft dark mask around nose and eyes
            r = np.sqrt((x / 0.215) ** 2 + ((z + 0.035) / 0.175) ** 2)
            out = self._mix(out, c['stripe'], (1 - _smooth(r, 0.55, 1.08)) * _smooth(-y, 0.04, 0.14))
        if self.pattern == 'stars':  # a crescent moon on the forehead
            moon = np.sqrt((x / 0.062) ** 2 + ((z - 0.172) / 0.062) ** 2)
            bite = np.sqrt(((x - 0.030) / 0.054) ** 2 + ((z - 0.186) / 0.054) ** 2)
            clear = (1 - _smooth(ax, 0.12, 0.15)) * _smooth(z, 0.06, 0.09) * _smooth(-y, 0.02, 0.08)
            out = out * (1 - clear[..., None]) + self._flat(x) * clear[..., None]
            out = self._mix(out, c['stripe'], (1 - _smooth(moon, 0.94, 1.04)) * _smooth(bite, 0.96, 1.08) * clear)
        out = self._mix(out, c['blush'], 0.75 * (1 - _smooth(np.sqrt(((ax - 0.205) / 0.062) ** 2 + ((z + 0.062) / 0.042) ** 2), 0.35, 1.0)) * _smooth(-y, 0.05, 0.1))
        muzzle = 1 - _smooth(np.sqrt((x / 0.145) ** 2 + ((z + 0.105) / 0.088) ** 2), 0.88, 1.06)
        if self.markings and self.pattern in ('tabby', 'bicolor', 'patches'):
            wide = 0.012 if self.pattern == 'bicolor' else 0.0
            blaze = (1 - _smooth(ax, 0.012 + wide, 0.034 + wide)) * _smooth(z, -0.06, -0.03) * (1 - _smooth(z, 0.02 + 6 * wide, 0.07 + 6 * wide))
            muzzle = np.maximum(muzzle, blaze)
        out = self._mix(out, c['muzzle'], muzzle * _smooth(-y, 0.08, 0.14))
        chin = (1 - _smooth(z, -0.2, -0.15)) * (1 - _smooth(ax, 0.12, 0.17))
        return self._mix(out, c['white'], chin * (1 - muzzle * _smooth(-y, 0.08, 0.14))) if self.markings else out

    def _leg_color(self, u, leg, q):
        c = self.col
        if self.pattern == 'tabby':
            ring = 0.5 + 0.5 * np.cos((u - 0.38) * 2 * math.pi / 0.24)
            s = _smooth(ring, 0.62, 0.84) * _smooth(u, 0.2, 0.3) * (1 - _smooth(u, 0.62, 0.68))
            out = self._mix(self._flat(u), c['stripe'], s)
        elif self.pattern == 'points':
            return self._mix(self._flat(u), c['sock'], _smooth(u, 0.42, 0.72))
        elif self.pattern == 'patches':
            top = {'FL': 'stripe', 'BR': 'stripe', 'BL': 'dark'}.get(leg)
            out = self._mix(self._flat(u), c[top], _smooth(u, 0.28, 0.33) * (1 - _smooth(u, 0.60, 0.65))) if top else self._flat(u)
        else:
            out = self._marks(q, 'leg')
        return self._mix(out, c['sock'], _smooth(u, 0.70, 0.76)) if 'sock' in self.hex else out

    def _tail_color(self, u, q):
        c = self.col
        if self.pattern in ('tabby', 'spots'):
            ring = 0.5 + 0.5 * np.cos((u - 0.30) * 2 * math.pi / 0.2)
            s = _smooth(ring, 0.5, 0.74) * _smooth(u, 0.12, 0.2)
            return self._mix(self._mix(self._flat(u), c['stripe'], s), c['tip'], _smooth(u, 0.86, 0.90))
        if self.pattern == 'points':
            return self._mix(self._flat(u), c['tip'], _smooth(u, 0.10, 0.45))
        if self.pattern == 'patches':
            out = self._mix(self._flat(u), c['stripe'], _smooth(u, 0.22, 0.26) * (1 - _smooth(u, 0.52, 0.56)))
            return self._mix(out, c['tip'], _smooth(u, 0.74, 0.78))
        out = self._marks(q, 'tail') if self.pattern == 'stars' else self._flat(u)
        if self.pattern == 'bicolor':
            return out
        return self._mix(out, c['tip'], _smooth(u, 0.62, 0.95))

    # ---------- posing

    def _pose(self):
        """Rest -> posed transform of every bone, in armature space."""
        return {n: self.arm.pose.bones[n].matrix @ self.rest[n].inverted() for n in self.rest}

    def _parts(self, p, T):
        """Distance and colour callback of each body part at points p."""
        P = self.P
        parts = {}
        pt = _xf(T['spine'].inverted(), p)
        parts['torso'] = (self._torso(pt), lambda i, q=pt: self._torso_color(tuple(a[i] for a in q)))
        ph = _xf(T['head'].inverted(), p)
        parts['head'] = (self._head(ph), lambda i, q=ph: self._head_color(tuple(a[i] for a in q)))
        # Neck: from inside the chest to inside the skull, whatever the head does.
        a = np.array(T['spine'] @ Vector((0, -self.BL / 2 + 0.17, self.hip + 0.16)))
        b = np.array(T['head'] @ Vector((0, self.hy + 0.05, self.hz - 0.10 * self.S)))
        neck, _ = _tube(p, np.array([a, b]), [0, 1], [0.17, 0.15 * self.S])
        parts['neck'] = (neck, parts['torso'][1])
        for s, side in ((1, 'L'), (-1, 'R')):
            q = _xf((T[f'ear.{side}'] @ self._ear_frame(s)).inverted(), p)
            d, inner = self._ear(q)
            parts[f'ear{side}'] = (d, lambda i, m=inner, zz=q[2]: self._mix(self._mix(np.broadcast_to(self.col['base'], (*m[i].shape, 3)), self.col['stripe'],
                                                                             self.ear_dark * _smooth(zz[i], *self.ear_fade)), self.col['ear'], m[i]))
        for leg in ('FL', 'FR', 'BL', 'BR'):
            up, lo = f'leg.{leg}.upper', f'leg.{leg}.lower'
            hind = leg[0] == 'B'
            mark = self._leg_points(p, T, up, lo) if p[0].ndim == 1 else None
            hd, kn, an = (np.array(T[up] @ Vector(self.rest[up].translation)),
                          np.array(T[lo] @ Vector(self.rest[lo].translation)),
                          np.array(T[lo] @ (Vector(self.arm.data.bones[lo].tail_local) + Vector((0, 0, 0.015)))))
            resting = self.anim in SITTING and leg[0] == 'F' and LIFTED.get(self.anim) != leg
            if resting and an[2] > GROUND:  # shorter-legged bodies: the front paws still reach the floor
                kn[2] -= (an[2] - GROUND) * 0.5
                an[2] = GROUND
            sunk = max(0.0, GROUND - an[2])
            if sunk:  # never through the floor: the paw slides forward along it instead
                reach = np.linalg.norm(an - hd)
                flat = np.array([an[0] - hd[0], an[1] - hd[1], 0.0])
                drop = GROUND - hd[2]
                flat *= math.sqrt(max(reach ** 2 - drop ** 2, 0.0)) / max(np.linalg.norm(flat), 1e-6)
                new = np.array([hd[0] + flat[0], hd[1] + flat[1], GROUND])
                kn = kn + (new - an) * 0.5
                kn[2] = max(kn[2], GROUND)
                an = new
            pts, us = _spline([hd, kn, an], 9)
            r = P['limb']
            rad = np.interp(us, [0, 0.45, 1], [r * 1.65, r * 1.2, r * 1.06] if hind else [r * 1.25, r * 1.08, r * 1.04])
            d, u = _tube(p, pts, us, rad)
            k = 1.0 if resting else min(1.0, sunk / 0.05)
            turn = T[lo].to_quaternion().slerp(Quaternion(), k)
            foot = Vector(self.arm.data.bones[lo].tail_local) + Vector((0, 0, 0.015))
            q = _xf((Matrix.Translation(Vector(an)) @ turn.to_matrix().to_4x4() @ Matrix.Translation(-foot)).inverted(), p)
            fx, fy = self.rest[lo].translation.x, self.rest[lo].translation.y
            paw = _ellipsoid(q, (fx, fy - 0.035, 0.062), (r + 0.024, r + 0.045, 0.062))
            for k in (-1, 0, 1):  # toes
                paw = _smin(paw, _ellipsoid(q, (fx + k * 0.050, fy - 0.118 + 0.018 * abs(k), 0.048), (0.034, 0.040, 0.044)), 0.010)
            u = u + (1 - u) * _smooth(d - paw, -0.03, 0.02)
            parts[f'leg{leg}'] = (_smin(d, paw, 0.04), lambda i, uu=u, n=leg, m=mark: self._leg_color(uu[i], n, m(uu, i)))
        rp = [np.array(T['tail.1'] @ Vector(self.rest['tail.1'].translation)), np.array(T['tail.2'] @ Vector(self.rest['tail.2'].translation)),
              np.array(T['tail.3'] @ Vector(self.rest['tail.3'].translation)), np.array(T['tail.3'] @ Vector(self.arm.data.bones['tail.3'].tail_local))]
        rp = self._resting_tail(rp)
        pts, us = _spline(rp, 40 if P['ruff'] else 22)
        r = P['tail']
        d, u = _tube(p, pts, us, np.interp(us, *self.TAILS['long' if P['ruff'] else 'short']) * r)
        parts['tail'] = (d, lambda i, uu=u: self._tail_color(uu[i], self._tail_points(p, pts, us, uu, i)))
        return parts

    TAILS = dict(short=([0, 0.25, 0.8, 1], [1.25, 1.02, 1.1, 0.92]),  # thickness along the tail
                 long=([0, 0.15, 0.45, 0.75, 0.92, 1], [0.85, 0.85, 1.25, 1.35, 0.95, 0.45]))

    def _leg_points(self, p, T, up, lo):
        """Rest-space position on a leg, for markings: from the thigh above the knee, from the shin below."""
        a, b = _xf(T[up].inverted(), p), _xf(T[lo].inverted(), p)

        def at(u, i):
            k = _smooth(u[i], 0.4, 0.6)
            return tuple(a[n][i] * (1 - k) + b[n][i] * k for n in range(3))
        return at

    @staticmethod
    def _tail_points(p, pts, us, u, i):
        """Position on the straightened tail, for markings."""
        ax = [np.interp(u[i], us, pts[:, n]) for n in range(3)]
        length = np.linalg.norm(np.diff(pts, axis=0), axis=1).sum()
        # Along the tail, sideways, and across: dy when the tail stands up, dz when it lies back.
        return u[i] * length, p[0][i] - ax[0], (p[1][i] - ax[1]) - (p[2][i] - ax[2])

    def _resting_tail(self, bones):
        """Tail points for this pose: the bones, or curled on the ground when sitting or lying."""
        g, r, w = self.g, self.P['tail'] + 0.005, math.tau * self.t
        back = self.BL / 2
        if self.anim in SITTING:
            k, tip = 1.0, 0.03 * math.sin(w - 0.6)
            pts = [bones[0] * [1, 1, 0] + [0, -0.08, 0.14], (0.13 * g, back + 0.13, r + 0.015), (0.36 * g, back - 0.03, r),
                   (0.41 * g, back - 0.30, r), (0.35 * g + tip, back - 0.52, r + 0.015 + abs(tip))]
        elif self.anim in ('lie_down', 'sleep'):
            k = float(_smooth(self.t, 0.35, 1.0)) if self.anim == 'lie_down' else 1.0
            pts = [bones[0], (0.12 * g, back + 0.15, r + 0.06), (0.36 * g, back + 0.0, r),
                   (0.42 * g, back - 0.32, r), (0.36 * g, back - 0.58, r)]
        else:
            return bones
        # Resample the hanging tail to as many points, so lying down can blend from one to the other.
        hang, _ = _spline(bones, len(pts))
        out = 4 * k * (1 - k) * np.array([0.10, 0.22, 0.0])  # swing around the rump, not through it
        return [a * (1 - k) + np.array(b, float) * k + out * min(i, 2) / 2 for i, (a, b) in enumerate(zip(hang, pts))]

    @staticmethod
    def _join(parts):
        d = {k: v[0] for k, v in parts.items()}
        core = _smin(d['torso'], d['neck'], 0.14)
        # Head and limbs each melt into the core, but never into each other (a paw at the face stays a paw).
        head = _smin(_smin(d['head'], d['earL'], 0.035), d['earR'], 0.035)
        out = _smin(core, head, 0.07)
        for k in ('legFL', 'legFR'):
            out = np.minimum(out, _smin(core, d[k], 0.09))
        for k in ('legBL', 'legBR'):
            out = np.minimum(out, _smin(core, d[k], 0.12))
        return np.minimum(out, _smin(core, d['tail'], 0.07))

    def _bounds(self, T):
        pts = [T['spine'] @ Vector((0, s * self.BL / 2, self.hip + 0.12)) for s in (-1, 1)]
        head = T['head'] @ Vector((0, self.hy, self.hz))
        lo = np.min([np.array(q) - 0.33 for q in pts] + [np.array(head) - 0.52], axis=0)
        hi = np.max([np.array(q) + 0.33 for q in pts] + [np.array(head) + 0.52], axis=0)
        for n in ('tail.2', 'tail.3', 'leg.FL.lower', 'leg.FR.lower', 'leg.BL.lower', 'leg.BR.lower'):
            for e in (self.arm.pose.bones[n].head, self.arm.pose.bones[n].tail):
                lo = np.minimum(lo, np.array(e) - 0.2); hi = np.maximum(hi, np.array(e) + 0.2)
        lo = np.minimum(lo, [-0.6, -0.6, 0]); hi = np.maximum(hi, [0.6, 0.75, 0])  # a curled tail
        return lo, hi

    def update(self, anim='', t=0.0):
        """Rebuild the surface for the current pose of the skeleton."""
        bpy.context.view_layer.update()
        self.anim, self.t = anim, t
        T = self._pose()
        lo, hi = self._bounds(T)
        lo[2] = max(lo[2], -0.06)
        v = self.voxel
        axes = [np.arange(lo[i], hi[i] + v, v, dtype=F) for i in range(3)]
        vol = self._volume(axes, T)
        verts, faces, normals, _ = marching_cubes(vol, 0.0, spacing=(v, v, v))
        verts = verts + np.array([a[0] for a in axes])
        p = tuple(verts[:, i].astype(F) for i in range(3))
        parts = self._parts(p, T)
        names = list(parts)
        D = np.stack([parts[n][0] for n in names])
        W = np.exp(-(D - D.min(0)) / 0.012)
        W /= W.sum(0)
        col = np.zeros((len(verts), 3))
        for n, w in zip(names, W):
            i = np.nonzero(w > 0.01)[0]
            if len(i):
                col[i] += w[i, None] * parts[n][1](i)
        self._mesh(verts, faces, -normals if self._inward(verts, normals, T) else normals, np.clip(col, 0, 1))
        self._pose_face(anim, t)

    def _volume(self, axes, T, step=4, near=0.07):
        """Distance on the full grid, but only evaluated close to the surface: found on a coarse grid first."""
        n = [len(a) for a in axes]
        coarse = [a[::step] for a in axes]
        c = self._join(self._parts(tuple(np.meshgrid(*coarse, indexing='ij')), T))
        idx = [np.clip(np.rint(np.arange(m) / step).astype(int), 0, len(k) - 1) for m, k in zip(n, coarse)]
        vol = c[np.ix_(*idx)]
        i = np.nonzero(np.abs(vol) < near)
        vol[i] = self._join(self._parts(tuple(a[k] for a, k in zip(axes, i)), T))
        return vol

    @staticmethod
    def _inward(verts, normals, T):
        c = verts.mean(0)
        return float(np.mean(np.sum((verts - c) * normals, 1))) < 0

    def _glow(self, col):
        """Stars shine a little: how close each colour is to the star colour."""
        if self.pattern != 'stars':
            return np.zeros(len(col))
        a, b = self.col['base'], self.col['stripe']
        return np.clip((col - a) @ (b - a) / ((b - a) @ (b - a)), 0, 1) ** 2

    def _mesh(self, verts, faces, normals, col):
        me = bpy.data.meshes.new('body')
        me.vertices.add(len(verts)); me.vertices.foreach_set('co', verts.astype(F).ravel())
        me.loops.add(faces.size); me.loops.foreach_set('vertex_index', faces.astype(np.int32).ravel())
        me.polygons.add(len(faces)); me.polygons.foreach_set('loop_start', np.arange(0, faces.size, 3, dtype=np.int32))
        me.update(calc_edges=True)
        a = me.color_attributes.new('coat', 'FLOAT_COLOR', 'POINT')
        a.data.foreach_set('color', np.c_[col, self._glow(col)].astype(F).ravel())
        me.polygons.foreach_set('use_smooth', np.ones(len(faces), bool))
        me.normals_split_custom_set_from_vertices(normals.astype(F))
        me.materials.append(self.fur)
        if self.body is None:
            self.body = bpy.data.objects.new('body', me)
            bpy.context.collection.objects.link(self.body)
            self.body.parent = self.arm
        else:
            old = self.body.data
            self.body.data = me
            bpy.data.meshes.remove(old)

    def _fur_material(self):
        """Plush: soft light scatter, a velvet rim and a barely visible nap."""
        m = lib.mat('plush', '#ffffff', 0.78, sss=0.12)
        nt = m.node_tree
        b = nt.nodes['Principled BSDF']
        at = nt.nodes.new('ShaderNodeAttribute'); at.attribute_name = 'coat'
        nt.links.new(at.outputs['Color'], b.inputs['Base Color'])
        if self.pattern == 'stars':
            nt.links.new(at.outputs['Color'], b.inputs['Emission Color'])
            mul = nt.nodes.new('ShaderNodeMath'); mul.operation = 'MULTIPLY'; mul.inputs[1].default_value = 0.55
            nt.links.new(at.outputs['Alpha'], mul.inputs[0]); nt.links.new(mul.outputs[0], b.inputs['Emission Strength'])
        b.inputs['Specular IOR Level'].default_value = 0.25
        b.inputs['Sheen Weight'].default_value = 0.35 if self.col['base'].mean() > 0.1 else 0.18
        b.inputs['Sheen Roughness'].default_value = 0.45
        # The velvet rim takes the coat's own hue, or dark cats would look dusty.
        base = self.col['base']; top = max(base.max(), 0.05)
        b.inputs['Sheen Tint'].default_value = (*(0.45 + 0.55 * base / top), 1)
        tc = nt.nodes.new('ShaderNodeTexCoord')
        nz = nt.nodes.new('ShaderNodeTexNoise'); nz.inputs['Scale'].default_value = 90; nz.inputs['Detail'].default_value = 2
        bp = nt.nodes.new('ShaderNodeBump'); bp.inputs['Strength'].default_value = 0.10; bp.inputs['Distance'].default_value = 0.01
        nt.links.new(tc.outputs['Object'], nz.inputs['Vector'])
        nt.links.new(nz.outputs['Fac'], bp.inputs['Height'])
        nt.links.new(bp.outputs['Normal'], b.inputs['Normal'])
        return m

    # ---------- face

    def _front(self, x, z):
        """Point on the front of the head at (x, z) relative to the skull centre, and its normal."""
        X, Z = x * self.S, self.hz + z * self.S
        ys = np.linspace(self.hy - 0.45, self.hy, 1800, dtype=F)
        d = self._head((np.full_like(ys, X), ys, np.full_like(ys, Z)))
        y = float(ys[np.argmax(d < 0)])
        e = 0.004
        f = lambda a, b, c: float(self._head(tuple(np.array([q], F) for q in (a, b, c)))[0])
        n = Vector((f(X + e, y, Z) - f(X - e, y, Z), f(X, y + e, Z) - f(X, y - e, Z), f(X, y, Z + e) - f(X, y, Z - e))).normalized()
        return Vector((X, y, Z)), n

    def _stick(self, key, objs, bone='head'):
        """Glue rest-space objects to a bone."""
        bpy.context.view_layer.update()
        for o in objs:
            mw = o.matrix_world.copy()
            o.parent = self.arm; o.parent_type = 'BONE'; o.parent_bone = bone
            bpy.context.view_layer.update()
            o.matrix_world = mw
        self.face.setdefault(key, []).extend(objs)

    def _line(self, pts, r, m, lift=0.002, taper=False):
        """Thin tube over the head surface through (x, z) points."""
        out = []
        for x, z in pts:
            q, n = self._front(x, z)
            out.append(q + n * lift)
        o = lib.tube('line', out, r, m)
        if taper:
            for bp, k in zip(o.data.splines[0].bezier_points, np.linspace(1, 0.25, len(out))):
                bp.radius = k
        return o

    def _disc(self, name, x, z, r, m, sink=0.4):
        """Flattened ball lying on the head surface."""
        q, n = self._front(x, z)
        o = lib.sphere(name, q - n * r[2] * sink, r, m)
        o.rotation_mode = 'QUATERNION'
        up = Vector((0, 0, 1))
        zx = n; yy = (up - n * up.dot(n)).normalized(); xx = yy.cross(zx)
        o.rotation_quaternion = Matrix((xx, yy, zx)).transposed().to_quaternion()
        return o

    def _build_face(self):
        look, S = self.look, self.S
        dark = lib.mat('eye', '#241a18', 0.08)
        iris = lib.mat('iris', self.hex['eye'], 0.12, emit=look.get('eye_glow', 0.0)) if 'eye' in self.hex else None
        shine = lib.mat('shine', (1, 1, 1), 0.05, emit=0.6)
        line = lib.mat('line', self.hex['line'], 0.6)
        lid = lib.mat('lid', self.hex['lid'], 0.6)
        nose = lib.mat('nose', self.hex['nose'], 0.28, sss=0.1)
        whisk = lib.mat('whisker', self.hex['whisker'], 0.45)
        mouth = lib.mat('mouth', '#8e3238', 0.5)
        tongue = lib.mat('tongue', '#f08a94', 0.4, sss=0.1)
        ex, ez = 0.122, 0.028
        for s, side in ((1, 'L'), (-1, 'R')):
            eye = self._disc('eye', s * ex, ez, (0.063 * S, 0.079 * S, 0.034 * S), dark, sink=0.35)
            colour = []
            if iris:  # dark rim, coloured iris, big pupil
                colour = [self._disc('iris', s * ex, ez, (0.056 * S, 0.071 * S, 0.034 * S), iris, sink=0.25),
                          self._disc('pupil', s * ex, ez, (0.038 * S, 0.056 * S, 0.034 * S), dark, sink=0.17)]
            q, n = self._front(s * ex, ez)
            up = (Vector((0, 0, 1)) - n * n.z).normalized()
            right = up.cross(n)
            # The light comes from one side, so both big glints sit on the same side of the eyes.
            glints = []
            for a, b, h, rad in ((-0.018, 0.032, 0.0165, 0.021), (0.020, -0.030, 0.0165, 0.010)):
                o = lib.sphere('glint', q + (right * a + up * b + n * (h + (0.0065 if iris else 0))) * S, (rad * S, rad * 1.15 * S, 0.005 * S), shine)
                o.rotation_mode = 'QUATERNION'; o.rotation_quaternion = eye.rotation_quaternion
                glints.append(o)
            self._stick(f'open.{side}', [eye, *colour, *glints], f'eye.{side}')
            arc = [(-0.052, -0.012), (-0.03, 0.012), (0, 0.021), (0.03, 0.012), (0.052, -0.012)]
            self._stick('happy', [self._line([(s * ex + a, ez + b) for a, b in arc], 0.0085 * S, lid)])
            self._stick('rest', [self._line([(s * ex + a, ez - 0.01 - b) for a, b in arc], 0.0085 * S, lid)])
            # Mouth: a soft "w" under the nose.
            self._stick('smile', [self._line([(0, -0.082), (s * 0.018, -0.103), (s * 0.044, -0.106), (s * 0.066, -0.090)], 0.0048 * S, line, lift=0.0)])
            for k, (z0, tip) in enumerate((((-0.070), (0.37, 0.02, 0.035)), ((-0.088), (0.39, 0.03, -0.04)), ((-0.106), (0.35, 0.03, -0.11)))):
                q, n = self._front(s * 0.092, z0)
                end = Vector((s * tip[0] * S, self.hy - 0.18 * S + tip[1], self.hz - 0.085 * S + tip[2]))
                mid = (q + end) / 2 + Vector((0, -0.035, 0.022))
                o = lib.tube('whisker', [q - n * 0.01, mid, end], 0.0052 * S, whisk)
                for bp, r in zip(o.data.splines[0].bezier_points, (1.0, 0.8, 0.3)):
                    bp.radius = r
                self._stick('always', [o])
        self._stick('always', [self._disc('nose', 0, -0.044, (0.036 * S, 0.023 * S, 0.018 * S), nose, sink=0.1)])
        self._stick('always', [self._line([(0, -0.060), (0, -0.082)], 0.0045 * S, line, lift=0.0)])
        op = self._disc('mouth', 0, -0.122, (0.034 * S, 0.034 * S, 0.012 * S), mouth, sink=0.2)
        tg = self._disc('tongue', 0, -0.137, (0.021 * S, 0.016 * S, 0.012 * S), tongue, sink=-0.05)
        self._stick('open', [op, tg])
        self._open_rest = [o.scale.copy() for o in self.face['open']]

    def _pose_face(self, anim, t):
        s = self.arm.pose.bones['eye.L'].scale.y
        closed = s < EYE_CLOSED_BELOW
        for side in ('L', 'R'):
            for o in self.face[f'open.{side}']:
                o.hide_render = closed
        for o in self.face['happy']:
            o.hide_render = not (closed and anim in HAPPY_EYES)
        for o in self.face['rest']:
            o.hide_render = not (closed and anim not in HAPPY_EYES)
        k = 0.0
        if anim == 'stretch':
            k = 1.5 * max(0.0, math.sin(math.pi * t)) ** 2  # a yawn
        elif anim in ('happy', 'bonded'):
            k = 0.9
        for o, r in zip(self.face['open'], self._open_rest):
            o.hide_render = k < 0.15
            o.scale = (r.x * (0.8 + 0.2 * k), r.y * k, r.z)
