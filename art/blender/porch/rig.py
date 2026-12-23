"""One shared cat skeleton. Every cat look is built on the same bone names,
so every animation (see anims.py) works on every cat."""
import bpy
from mathutils import Vector
from . import lib

BODY_TYPES = {
    #            girth  leg   body length  head  limb r  tail r  ruff
    'standard': dict(g=1.00, leg=1.00, bl=0.84, head=1.00, limb=0.075, tail=0.062, ruff=False),
    'chubby':   dict(g=1.22, leg=0.85, bl=0.88, head=1.04, limb=0.082, tail=0.066, ruff=False),
    'fluffy':   dict(g=1.10, leg=0.95, bl=0.86, head=1.08, limb=0.088, tail=0.095, ruff=True),
}

BONES = ['root', 'spine', 'head', 'ear.L', 'ear.R', 'eye.L', 'eye.R', 'tail.1', 'tail.2', 'tail.3'] + [
    f'leg.{p}.{s}' for p in ('FL', 'FR', 'BL', 'BR') for s in ('upper', 'lower')]


def _materials(look):
    fur = look['fur']()
    white = lib.mat('white', look.get('belly', '#fbf3e8'), 0.6, sss=0.1) if look.get('belly') else fur
    points = lib.mat('points', look['points'], 0.6, sss=0.1) if look.get('points') else fur
    return dict(
        fur=fur, white=white, points=points,
        muzzle=lib.mat('muzzle', look.get('muzzle', look.get('belly') or '#fbf3e8'), 0.6),
        eye=lib.mat('eye', look.get('eye', '#1c1c22'), 0.1, emit=look.get('eye_glow', 0.0)),
        shine=lib.mat('shine', (1, 1, 1), 0.05),
        nose=lib.mat('nose', look.get('nose', '#f2a0a8'), 0.5),
        blush=lib.mat('blush', '#f7a7a0', 0.6),
        inner=lib.mat('inner', '#f2a0a8', 0.5),
    )


SOFT = {}  # armature name -> SoftCat


def soft_update(arm, anim='', t=0.0):
    """Rebuild a soft cat's surface for the current pose (no-op for the primitive-built cats)."""
    if arm.name in SOFT:
        SOFT[arm.name].update(anim, t)


def build(look, name='cat', voxel=0.010):
    """look = dict(body='standard', fur=callable->material, belly='#hex'|None,
    points='#hex'|None, eye='#hex', nose='#hex'). Returns the armature object.
    Looks with a 'coat' get the soft one-piece body (soft.py); call soft_update() after posing them."""
    P = BODY_TYPES[look.get('body', 'standard')]
    g, lg, BL, hs = P['g'], P['leg'], P['bl'], P['head']
    hip = 0.40 * lg
    hy, hz = -BL / 2 - 0.06, hip + 0.40
    fy, by = -BL / 2 + 0.15, BL / 2 - 0.13

    # --- armature
    arm_data = bpy.data.armatures.new(name + '_rig')
    arm = bpy.data.objects.new(name, arm_data)
    bpy.context.collection.objects.link(arm)
    bpy.context.view_layer.objects.active = arm
    bpy.ops.object.mode_set(mode='EDIT')
    eb = arm_data.edit_bones

    def bone(n, h, t, parent=None, connect=False):
        b = eb.new(n); b.head = h; b.tail = t; b.roll = 0
        if parent: b.parent = eb[parent]; b.use_connect = connect
        return b

    bone('root', (0, 0, 0), (0, 0.2, 0))
    bone('spine', (0, BL / 2 - 0.05, hip + 0.12), (0, -BL / 2 + 0.05, hip + 0.12), 'root')
    bone('head', (0, -BL / 2 + 0.05, hip + 0.22), (0, -BL / 2 + 0.05, hip + 0.62), 'spine')
    for s, side in ((1, 'L'), (-1, 'R')):
        bone(f'ear.{side}', (s * 0.17 * hs, hy + 0.02, hz + 0.14 * hs), (s * 0.2 * hs, hy + 0.02, hz + 0.36 * hs), 'head')
        ey = (s * 0.12 * hs, hy - 0.235 * hs, hz + 0.05 * hs)
        bone(f'eye.{side}', ey, (ey[0], ey[1], ey[2] + 0.08), 'head')
    t0 = Vector((0, BL / 2 - 0.02, hip + 0.18))
    t1 = Vector((0, BL / 2 + 0.2, hip + 0.3))
    t2 = Vector((0, BL / 2 + 0.27, hip + 0.55))
    t3 = Vector((0.03, BL / 2 + 0.22, hip + 0.78))
    bone('tail.1', t0, t1, 'spine'); bone('tail.2', t1, t2, 'tail.1', True); bone('tail.3', t2, t3, 'tail.2', True)
    for p, x, y in (('FL', 0.14, fy), ('FR', -0.14, fy), ('BL', 0.15, by), ('BR', -0.15, by)):
        x *= g
        bone(f'leg.{p}.upper', (x, y, hip + 0.02), (x, y, hip * 0.5), 'spine')
        bone(f'leg.{p}.lower', (x, y, hip * 0.5), (x, y, 0.06), f'leg.{p}.upper', True)
    bpy.ops.object.mode_set(mode='OBJECT')
    for pb in arm.pose.bones:
        pb.rotation_mode = 'XYZ'
    arm['hip'] = hip

    if look.get('coat'):
        from . import soft
        SOFT[arm.name] = soft.SoftCat(arm, look, P, voxel)
        return arm

    # --- meshes, each glued to one bone
    M = _materials(look)
    parts = {}

    def add(bone_name, objs):
        parts.setdefault(bone_name, []).extend(objs if isinstance(objs, list) else [objs])

    add('spine', [lib.sphere('torso', (0, 0, hip + 0.12), (0.26 * g, BL / 2, 0.24 * g), M['fur']),
                  lib.sphere('chest', (0, fy - 0.08, hip + 0.1), (0.17 * g, 0.16, 0.2 * g), M['white'])])
    S = hs
    head = [lib.sphere('skull', (0, hy, hz), (0.31 * S, 0.27 * S, 0.27 * S), M['fur']),
            lib.sphere('muzzle', (0, hy - 0.24 * S, hz - 0.07 * S), (0.13 * S, 0.07 * S, 0.08 * S), M['muzzle']),
            lib.sphere('nose', (0, hy - 0.305 * S, hz - 0.03 * S), (0.035, 0.02, 0.022), M['nose'])]
    PUPIL = lib.mat('pupil', '#1c1c22', 0.1)
    for s, side in ((1, 'L'), (-1, 'R')):
        add(f'eye.{side}', [o for o in [lib.sphere('eye', (s * 0.12 * S, hy - 0.235 * S, hz + 0.05 * S), (0.06, 0.035, 0.075), M['eye']),
                 lib.sphere('pupil', (s * 0.12 * S, hy - 0.262 * S, hz + 0.05 * S), (0.03, 0.012, 0.055), PUPIL) if look.get('eye') else None,
                 lib.sphere('glint', (s * 0.12 * S - 0.02, hy - 0.272 * S, hz + 0.08 * S), (0.016, 0.01, 0.018), M['shine'])] if o])
        head += [lib.sphere('blush', (s * 0.2 * S, hy - 0.2 * S, hz - 0.06 * S), (0.05, 0.02, 0.03), M['blush'])]
        if P['ruff']:
            head.append(lib.sphere('ruff', (s * 0.15 * S, hy + 0.06, hz - 0.2 * S), (0.13, 0.12, 0.12), M['fur']))
    if look.get('points'):
        head.append(lib.sphere('mask', (0, hy - 0.2 * S, hz - 0.02 * S), (0.17 * S, 0.1 * S, 0.15 * S), M['points']))
    add('head', [o for o in head if o])
    for s, side in ((1, 'L'), (-1, 'R')):
        e = Vector((s * 0.185 * S, hy + 0.02, hz + 0.24 * S))
        add(f'ear.{side}', [lib.cone('ear', e, 0.13 * S, 0.26 * S, M['points'], rot=(0.1, s * 0.38, 0)),
                            lib.cone('earin', e + Vector((0, -0.055, -0.02)), 0.08 * S, 0.16 * S, M['inner'], rot=(0.1, s * 0.38, 0))])
    for i, (a, b) in enumerate(((t0, t1), (t1, t2), (t2, t3)), 1):
        r = P['tail'] * (1 - 0.08 * (i - 1))
        add(f'tail.{i}', lib.capsule('tail', a, b, r, M['points'] if (look.get('points') and i == 3) else M['fur']))
    r = P['limb']
    for p, x, y in (('FL', 0.14, fy), ('FR', -0.14, fy), ('BL', 0.15, by), ('BR', -0.15, by)):
        x *= g
        add(f'leg.{p}.upper', lib.capsule('legu', (x, y, hip + 0.02), (x, y, hip * 0.5), r * (1.15 if p[0] == 'B' else 1), M['fur']))
        add(f'leg.{p}.lower', lib.capsule('legl', (x, y, hip * 0.5), (x, y, 0.07), r, M['fur']) +
            [lib.sphere('paw', (x, y - 0.025, 0.05), (r + 0.012, r + 0.035, 0.055), M['points'] if look.get('points') else M['white'])])

    bpy.context.view_layer.update()
    for bn, objs in parts.items():
        for o in objs:
            mw = o.matrix_world.copy()
            o.parent = arm; o.parent_type = 'BONE'; o.parent_bone = bn
            bpy.context.view_layer.update()
            o.matrix_world = mw
    return arm


def clear_pose(arm):
    for pb in arm.pose.bones:
        pb.rotation_euler = (0, 0, 0); pb.location = (0, 0, 0); pb.scale = (1, 1, 1)


def soft_body(arm):
    """The one-piece body mesh of a soft cat (after the first soft_update)."""
    return SOFT[arm.name].body
