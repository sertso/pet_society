"""Shared cat animations. Each one only moves bones by name, so it works on
every cat built by rig.build(). Sign conventions (bone-local X rotation):
  spine +  = chest up          head +  = nose down
  leg   +  = foot backward     tail +  = tail lower / backward
  tail  z  = side sway         eye scale y < 1 = blink
Each animation: frames, fps, loop, pose(P, t, hip) with t in [0, 1)."""
import math

TAU = 2 * math.pi
LEGS = ('FL', 'FR', 'BL', 'BR')


def _rx(pb, a):
    pb.rotation_euler = (a, 0, 0)


def _blink(P, t, at=0.8, width=0.06):
    d = abs(t - at)
    s = 1.0 if d > width else max(0.08, d / width)
    for side in ('L', 'R'):
        P[f'eye.{side}'].scale = (1, s, 1)


def _legs_stand(P):
    for leg in LEGS:
        _rx(P[f'leg.{leg}.upper'], 0); _rx(P[f'leg.{leg}.lower'], 0)


def gait(swing, knee, bob, nod, tail_sway, tail_lift, head_pitch, crouch=0.0, spine_wave=0.0):
    def pose(P, t, hip):
        w = TAU * t
        for leg, ph in (('FL', 0), ('BR', 0), ('FR', math.pi), ('BL', math.pi)):
            s = math.sin(w + ph)
            lift = max(0.0, math.cos(w + ph))  # leg travelling forward = lifted
            _rx(P[f'leg.{leg}.upper'], -swing * s - crouch)
            _rx(P[f'leg.{leg}.lower'], knee * lift + crouch * 2)
        P['root'].location = (0, 0, bob * abs(math.cos(w)) - crouch * 0.18)
        _rx(P['spine'], spine_wave * math.sin(2 * w))
        P['head'].rotation_euler = (head_pitch + nod * math.sin(2 * w), 0, 0.04 * math.sin(w))
        P['tail.1'].rotation_euler = (tail_lift, 0, tail_sway * math.sin(w + 0.8))
        P['tail.2'].rotation_euler = (0, 0, tail_sway * 0.8 * math.sin(w + 0.2))
        P['tail.3'].rotation_euler = (0, 0, tail_sway * 0.6 * math.sin(w - 0.4))
        _blink(P, t, at=0.55)
    return pose


def sit_pose(P, hip, spine=0.6):
    _rx(P['spine'], spine)
    P['root'].location = (0, 0.0, -hip * SIT_DROP)
    for leg in ('FL', 'FR'):
        _rx(P[f'leg.{leg}.upper'], spine)
        _rx(P[f'leg.{leg}.lower'], 0.0)
    for leg in ('BL', 'BR'):
        _rx(P[f'leg.{leg}.upper'], spine - SIT_THIGH)
        _rx(P[f'leg.{leg}.lower'], SIT_SHIN)
    P['head'].rotation_euler = (spine * 0.85, 0, 0)
    P['tail.1'].rotation_euler = (SIT_TAIL, 0, 1.1)
    P['tail.2'].rotation_euler = (0.2, 0, 0.9)
    P['tail.3'].rotation_euler = (0.1, 0, 0.7)


SIT_DROP, SIT_THIGH, SIT_SHIN, SIT_TAIL = 1.0, 2.0, 2.2, 1.9


def sit_idle(P, t, hip):
    sit_pose(P, hip)
    w = TAU * t
    P['head'].rotation_euler = (P['head'].rotation_euler.x, 0, 0.12 * math.sin(w))
    P['tail.3'].rotation_euler = (0.1, 0, 0.7 + 0.35 * math.sin(w - 0.6))
    P['ear.L'].rotation_euler = (0, 0, 0.25 * max(0, math.sin(3 * w)) if t > 0.5 else 0)
    _blink(P, t, at=0.3)


def eat(P, t, hip):
    w = TAU * t
    _legs_stand(P)
    _rx(P['spine'], -0.12)
    for leg in ('FL', 'FR'):
        _rx(P[f'leg.{leg}.upper'], -0.12)
    P['root'].location = (0, 0, 0)
    chew = 0.08 * math.sin(3 * w)
    P['head'].rotation_euler = (1.05 + chew, 0, 0)
    P['tail.1'].rotation_euler = (0.2, 0, 0.3 * math.sin(w))
    P['tail.2'].rotation_euler = (0, 0, 0.3 * math.sin(w - 0.5))
    P['tail.3'].rotation_euler = (0, 0, 0.3 * math.sin(w - 1.0))
    for side in ('L', 'R'):
        P[f'eye.{side}'].scale = (1, 0.35, 1)  # happy squint while eating


def _ease(x):
    x = min(1.0, max(0.0, x))
    return x * x * (3 - 2 * x)


def _eyes(P, s):
    for side in ('L', 'R'):
        P[f'eye.{side}'].scale = (1, s, 1)


def _ears(P, fwd=0.0, spread=0.0):
    P['ear.L'].rotation_euler = (fwd, 0, -spread)
    P['ear.R'].rotation_euler = (fwd, 0, spread)


def _tail(P, lift, sway=0.0, curl=0.0):
    P['tail.1'].rotation_euler = (lift, 0, sway)
    P['tail.2'].rotation_euler = (curl, 0, sway * 0.8)
    P['tail.3'].rotation_euler = (curl, 0, sway * 0.6)


def loaf_pose(P, hip, k=1.0):
    """k=0 standing, k=1 lying 'loaf' (legs tucked)."""
    k = _ease(k)
    for leg in ('FL', 'FR'):
        _rx(P[f'leg.{leg}.upper'], -1.45 * k)
        _rx(P[f'leg.{leg}.lower'], 2.7 * k)
    for leg in ('BL', 'BR'):
        _rx(P[f'leg.{leg}.upper'], -1.5 * k)
        _rx(P[f'leg.{leg}.lower'], 2.75 * k)
    P['root'].location = (0, 0, -hip * 0.78 * k)
    _rx(P['spine'], 0)


def look_around(P, t, hip):
    w = TAU * t
    _legs_stand(P)
    P['head'].rotation_euler = (-0.1, 0, 0.55 * math.sin(w))
    _ears(P, 0.15 * max(0, math.sin(2 * w)), 0)
    _tail(P, -0.3, 0.15 * math.sin(w), 0.2)
    _blink(P, t, at=0.5)


def coin_drop(P, t, hip):
    sit_pose(P, hip)
    up = math.sin(math.pi * min(1, t / 0.6))  # paw up then tap down
    _rx(P['leg.FR.upper'], 0.6 - 1.1 * up)
    _rx(P['leg.FR.lower'], 0.9 * up)
    P['head'].rotation_euler = (0.6 + 0.35 * up, 0, -0.15)
    _eyes(P, 1.0 if t < 0.7 else 0.35)


def wash_paw(P, t, hip):
    w = TAU * t
    sit_pose(P, hip)
    _rx(P['leg.FL.upper'], 0.6 - 1.95)
    _rx(P['leg.FL.lower'], 1.9)
    lick = 0.12 * math.sin(4 * w)
    P['head'].rotation_euler = (0.95 + lick, 0, 0.3)
    _eyes(P, 0.2)
    _tail(P, SIT_TAIL, 1.1 + 0.15 * math.sin(w), 0.2)


def stretch_yawn(P, t, hip):
    k = math.sin(math.pi * t)  # in and out of the stretch
    _rx(P['spine'], -0.38 * k)
    for leg in ('FL', 'FR'):
        _rx(P[f'leg.{leg}.upper'], -0.55 * k)
        _rx(P[f'leg.{leg}.lower'], 0.25 * k)
    for leg in ('BL', 'BR'):
        _rx(P[f'leg.{leg}.upper'], 0.38 * k)
        _rx(P[f'leg.{leg}.lower'], 0)
    P['root'].location = (0, 0, -0.06 * k)
    P['head'].rotation_euler = (0.1 - 0.5 * k, 0, 0)
    _eyes(P, 1 - 0.85 * k)
    _ears(P, -0.4 * k, 0.2 * k)
    _tail(P, -0.6 * k, 0, 0.3)


def lie_down(P, t, hip):
    loaf_pose(P, hip, t)
    P['head'].rotation_euler = (0.25 * _ease(t), 0, 0)
    _tail(P, 0.9 * _ease(t), 1.2 * _ease(t), 0.3 * _ease(t))
    _eyes(P, 1 - 0.6 * _ease(t))


def sleep(P, t, hip):
    w = TAU * t
    loaf_pose(P, hip, 1)
    P['root'].location = (0, 0, -hip * 0.78 + 0.008 * math.sin(w))
    _rx(P['spine'], 0.02 * math.sin(w))
    P['head'].rotation_euler = (0.55, 0, 0.35)
    _eyes(P, 0.1)
    _ears(P, 0, 0.15)
    _tail(P, 0.9, 1.3, 0.35)


def bat_toy(P, t, hip):
    sit_pose(P, hip)
    k = math.sin(math.pi * t)
    P['leg.FR.upper'].rotation_euler = (0.6 - 1.7 * k, 0, -0.6 * math.sin(TAU * t))
    _rx(P['leg.FR.lower'], 0.6 * k)
    P['head'].rotation_euler = (0.7, 0, -0.2 * k)
    _ears(P, 0.3 * k, 0)


def pounce(P, t, hip):
    if t < 0.5:  # crouch + butt wiggle
        k = _ease(t / 0.2)
        loaf_pose(P, hip, 0.45 * k)
        P['root'].location = (0.03 * math.sin(TAU * 4 * t) * k, 0, -hip * 0.3 * k)
        _rx(P['spine'], -0.1 * k)
        P['head'].rotation_euler = (-0.15 * k, 0, 0)
        _tail(P, 0.5, 0.4 * math.sin(TAU * 4 * t), 0.1)
        _ears(P, 0.3 * k, 0)
    else:  # leap forward and land
        u = (t - 0.5) / 0.5
        arc = math.sin(math.pi * u)
        # Small enough for the ears to stay inside the sprite cell in both directions.
        P['root'].location = (0, -0.15 * _ease(u), 0.10 * arc)
        _rx(P['spine'], 0.08 * arc - 0.1 * (1 - arc))
        for leg in ('FL', 'FR'):
            _rx(P[f'leg.{leg}.upper'], -0.9 * arc); _rx(P[f'leg.{leg}.lower'], 0)
        for leg in ('BL', 'BR'):
            _rx(P[f'leg.{leg}.upper'], 0.9 * arc); _rx(P[f'leg.{leg}.lower'], 0)
        P['head'].rotation_euler = (0.2 * arc, 0, 0)
        _tail(P, 0.6 * arc, 0, 0)


def purr(P, t, hip):
    w = TAU * t
    sit_pose(P, hip)
    P['head'].rotation_euler = (0.55, 0.0, 0.25 * math.sin(w))
    _eyes(P, 0.12)
    _ears(P, 0.1, 0.1)
    P['tail.3'].rotation_euler = (0.1, 0, 0.7 + 0.25 * math.sin(w))


def rub_leg(P, t, hip):
    w = TAU * t
    _legs_stand(P)
    P['root'].location = (0.06 * math.sin(w), 0, 0)
    P['root'].rotation_euler = (0, 0, 0.25 * math.sin(w))
    P['head'].rotation_euler = (0.15, 0, -0.4 * math.sin(w))
    _eyes(P, 0.3)
    _tail(P, -0.6, 0.1, -0.4)


def happy(P, t, hip):
    arc = math.sin(math.pi * t)
    _legs_stand(P)
    for leg in LEGS:
        _rx(P[f'leg.{leg}.lower'], 0.6 * arc)
    P['root'].location = (0, 0, 0.16 * arc)
    _rx(P['spine'], 0.15 * arc)
    P['head'].rotation_euler = (-0.15 * arc, 0, 0)
    _eyes(P, 0.3)
    _ears(P, 0.2 * arc, 0)
    _tail(P, -0.6, 0.3 * math.sin(TAU * t), -0.3)


def unhappy(P, t, hip):
    k = _ease(t / 0.4)
    _legs_stand(P)
    P['root'].rotation_euler = (0, 0, 0.6 * k)  # turns away
    _rx(P['spine'], -0.08 * k)
    P['head'].rotation_euler = (0.45 * k, 0, 0)
    _ears(P, -0.6 * k, 0.5 * k)
    _tail(P, 1.1 * k, 0, 0)
    _eyes(P, 1 - 0.5 * k)


def bonded(P, t, hip):
    hop = abs(math.sin(TAU * t))
    _legs_stand(P)
    for leg in LEGS:
        _rx(P[f'leg.{leg}.lower'], 0.5 * hop)
    P['root'].location = (0, 0, 0.15 * hop)
    P['root'].rotation_euler = (0, 0, TAU * _ease(t))  # a happy spin
    P['head'].rotation_euler = (-0.2, 0, 0)
    _eyes(P, 0.25)
    _ears(P, 0.2, 0)
    _tail(P, -0.7, 0, -0.4)


ANIMS = {
    'walk':        dict(frames=12, fps=12, loop=True, pose=gait(0.5, 0.7, 0.03, 0.05, 0.25, 0.0, 0.0)),
    'walk_proud':  dict(frames=12, fps=10, loop=True, pose=gait(0.62, 1.0, 0.05, 0.0, 0.08, -0.55, -0.3)),
    'walk_lazy':   dict(frames=12, fps=7, loop=True, pose=gait(0.32, 0.35, 0.01, 0.1, 0.4, 0.9, 0.3, crouch=0.18)),
    'trot':        dict(frames=8, fps=14, loop=True, pose=gait(0.75, 1.1, 0.07, 0.06, 0.2, -0.2, -0.05, spine_wave=0.06)),
    'sit_idle':    dict(frames=16, fps=8, loop=True, pose=sit_idle),
    'eat':         dict(frames=12, fps=10, loop=True, pose=eat),
    'look_around': dict(frames=16, fps=8, loop=False, pose=look_around),
    'coin_drop':   dict(frames=10, fps=10, loop=False, pose=coin_drop),
    'wash_paw':    dict(frames=16, fps=10, loop=True, pose=wash_paw),
    'stretch':     dict(frames=16, fps=8, loop=False, pose=stretch_yawn),
    'lie_down':    dict(frames=12, fps=10, loop=False, pose=lie_down),
    'sleep':       dict(frames=8, fps=4, loop=True, pose=sleep),
    'bat_toy':     dict(frames=10, fps=12, loop=False, pose=bat_toy),
    'pounce':      dict(frames=12, fps=12, loop=False, pose=pounce),
    'purr':        dict(frames=12, fps=6, loop=True, pose=purr),
    'rub_leg':     dict(frames=14, fps=8, loop=True, pose=rub_leg),
    'happy':       dict(frames=10, fps=12, loop=False, pose=happy),
    'unhappy':     dict(frames=10, fps=10, loop=False, pose=unhappy),
    'bonded':      dict(frames=20, fps=12, loop=False, pose=bonded),
}

# What the game plays: {animation: directions}. walk_proud and rub_leg are not used yet.
GAME_DIRS = {n: ('S',) for n in ANIMS if n not in ('walk_proud', 'rub_leg')}
GAME_DIRS.update({n: ('S', 'W') for n in ('walk', 'walk_lazy', 'trot', 'look_around')})
GAME_DIRS.update({n: ('W',) for n in ('bat_toy', 'pounce')})
