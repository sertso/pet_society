"""Build Android launcher icons (adaptive + legacy) and the Play Store icon from the head render.
Chosen icon: G (head tilt, warm sunset background), 2026-12-19.
Usage: python android_icons.py FACE_PNG RES_DIR PLAY_ICON_OUT"""
import sys, os
from PIL import Image, ImageDraw, ImageFilter

face_png, res, play_out = sys.argv[1:4]
TOP, BOT = (255, 236, 200), (250, 196, 140)
FACE = Image.open(face_png).convert('RGBA'); FACE = FACE.crop(FACE.getbbox())
DENS = {'mdpi': 1, 'hdpi': 1.5, 'xhdpi': 2, 'xxhdpi': 3, 'xxxhdpi': 4}


def grad(n):
    g = Image.new('RGBA', (n, n)); d = ImageDraw.Draw(g)
    for y in range(n):
        t = y / max(1, n - 1)
        d.line([(0, y), (n, y)], fill=tuple(int(TOP[i] + (BOT[i] - TOP[i]) * t) for i in range(3)) + (255,))
    return g


def face_layer(n, k):
    """Face centered on a transparent n x n canvas, longest side = k * n, with a soft shadow."""
    s = k * n / max(FACE.size)
    f = FACE.resize((round(FACE.width * s), round(FACE.height * s)), Image.LANCZOS)
    im = Image.new('RGBA', (n, n), (0, 0, 0, 0))
    sh = Image.new('RGBA', (n, n), (0, 0, 0, 0))
    cy = (n + f.height) // 2
    ImageDraw.Draw(sh).ellipse([n * 0.5 - f.width * 0.33, cy - n * 0.025, n * 0.5 + f.width * 0.33, cy + n * 0.035], fill=(120, 60, 20, 70))
    im.alpha_composite(sh.filter(ImageFilter.GaussianBlur(max(1, n * 0.02))))
    im.alpha_composite(f, ((n - f.width) // 2, (n - f.height) // 2))
    return im


def mask(n, round_icon):
    m = Image.new('L', (n * 4, n * 4), 0); d = ImageDraw.Draw(m)
    (d.ellipse if round_icon else lambda b, fill: d.rounded_rectangle(b, n * 4 * 0.22, fill=fill))([0, 0, n * 4 - 1, n * 4 - 1], fill=255)
    return m.resize((n, n), Image.LANCZOS)


def legacy(n, round_icon):
    im = grad(n); im.alpha_composite(face_layer(n, 0.80)); im.putalpha(mask(n, round_icon)); return im


for dn, k in DENS.items():
    d = os.path.join(res, f'mipmap-{dn}')
    a = round(108 * k)  # adaptive layers: 108dp, safe zone = central 66dp circle
    face_layer(a, 0.58).save(os.path.join(d, 'ic_launcher_foreground.png'))
    grad(a).convert('RGB').save(os.path.join(d, 'ic_launcher_background.png'))
    legacy(round(48 * k), False).save(os.path.join(d, 'ic_launcher.png'))
    legacy(round(48 * k), True).save(os.path.join(d, 'ic_launcher_round.png'))

p = grad(512); p.alpha_composite(face_layer(512, 0.80)); p.convert('RGB').save(play_out)  # Play applies its own mask
print('ok')
