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


ANIMS = {
    'walk':        dict(frames=12, fps=12, loop=True, pose=gait(0.5, 0.7, 0.03, 0.05, 0.25, 0.0, 0.0)),
    'walk_proud':  dict(frames=12, fps=10, loop=True, pose=gait(0.62, 1.0, 0.05, 0.0, 0.08, -0.55, -0.3)),
    'walk_lazy':   dict(frames=12, fps=7, loop=True, pose=gait(0.32, 0.35, 0.01, 0.1, 0.4, 0.9, 0.3, crouch=0.18)),
    'trot':        dict(frames=8, fps=14, loop=True, pose=gait(0.75, 1.1, 0.07, 0.06, 0.2, -0.2, -0.05, spine_wave=0.06)),
    'sit_idle':    dict(frames=16, fps=8, loop=True, pose=sit_idle),
    'eat':         dict(frames=12, fps=10, loop=True, pose=eat),
}
