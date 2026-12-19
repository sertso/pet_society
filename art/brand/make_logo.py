"""Compose Porchlings logo options from the Ginger render (art/blender/render_logo.py).
Usage: python make_logo.py CAT_PNG FONT_TTF OUT_DIR"""
import sys, os
from PIL import Image, ImageDraw, ImageFont, ImageFilter

cat_png, font_ttf, out = sys.argv[1:4]
os.makedirs(out, exist_ok=True)
CAT = Image.open(cat_png).convert('RGBA')
CAT = CAT.crop(CAT.getbbox())
BROWN, CREAM, ORANGE = (110, 62, 36), (255, 248, 236), (240, 140, 70)


def font(size, weight='Bold'):
    f = ImageFont.truetype(font_ttf, size)
    try:
        f.set_variation_by_name(weight)
    except Exception:
        pass
    return f


def vgrad(w, h, top, bot):
    g = Image.new('RGBA', (w, h))
    d = ImageDraw.Draw(g)
    for y in range(h):
        t = y / (h - 1)
        d.line([(0, y), (w, y)], fill=tuple(int(top[i] + (bot[i] - top[i]) * t) for i in range(3)) + (255,))
    return g


def soft_shadow(w, h, blur, alpha=90):
    s = Image.new('RGBA', (w + blur * 4, h + blur * 4), (0, 0, 0, 0))
    ImageDraw.Draw(s).ellipse([blur * 2, blur * 2, blur * 2 + w, blur * 2 + h], fill=(80, 45, 20, alpha))
    return s.filter(ImageFilter.GaussianBlur(blur))


def outline(im, r, color):
    """Sticker outline around an RGBA image."""
    a = im.split()[3].point(lambda v: 255 if v > 40 else 0)
    big = Image.new('L', (im.width + 2 * r, im.height + 2 * r)); big.paste(a, (r, r))
    big = big.filter(ImageFilter.MaxFilter(r * 2 + 1)).filter(ImageFilter.GaussianBlur(1.5))
    o = Image.new('RGBA', big.size, color + (0,)); o.putalpha(big)
    o.alpha_composite(im, (r, r))
    return o


def text_img(s, size, fill=BROWN, stroke=CREAM, sw=None, shadow=True):
    f = font(size)
    sw = sw if sw is not None else max(2, size // 9)
    l, t, r, b = ImageDraw.Draw(Image.new('L', (1, 1))).textbbox((0, 0), s, font=f, stroke_width=sw)
    pad = sw * 3
    im = Image.new('RGBA', (r - l + 2 * pad, b - t + 2 * pad), (0, 0, 0, 0))
    if shadow:
        sh = Image.new('RGBA', im.size, (0, 0, 0, 0))
        ImageDraw.Draw(sh).text((pad - l, pad - t + sw), s, font=f, fill=(90, 50, 25, 120), stroke_width=sw, stroke_fill=(90, 50, 25, 120))
        im.alpha_composite(sh.filter(ImageFilter.GaussianBlur(sw * 0.6)))
    ImageDraw.Draw(im).text((pad - l, pad - t), s, font=f, fill=fill, stroke_width=sw, stroke_fill=stroke)
    return im.crop(im.getbbox())


def rounded_mask(size, radius):
    m = Image.new('L', (size, size), 0)
    ImageDraw.Draw(m).rounded_rectangle([0, 0, size - 1, size - 1], radius, fill=255)
    return m


def scale_to(im, h=None, w=None):
    k = (h / im.height) if h else (w / im.width)
    return im.resize((max(1, int(im.width * k)), max(1, int(im.height * k))), Image.LANCZOS)


# --- A: app icon, sky + porch boards, cat head and chest big (crop top 62% of the cat)
def icon(bg_top, bg_bot, floor, name, S=1024):
    im = vgrad(S, S, bg_top, bg_bot)
    d = ImageDraw.Draw(im)
    fy = int(S * 0.80)
    d.rectangle([0, fy, S, S], fill=floor)
    for i in range(1, 4):  # board lines
        y = fy + i * (S - fy) // 4
        d.line([(0, y), (S, y)], fill=tuple(max(0, c - 22) for c in floor), width=4)
    bust = CAT.crop((0, 0, CAT.width, int(CAT.height * 0.70)))
    bust = scale_to(bust, h=int(S * 0.86))  # keeps ~12% sky above the ears
    x, y = (S - bust.width) // 2, S - bust.height - int(S * 0.02)
    sh = soft_shadow(int(bust.width * 0.8), int(S * 0.07), 18)
    im.alpha_composite(sh, ((S - sh.width) // 2, fy - sh.height // 2 + int(S * 0.08)))
    im.alpha_composite(bust, (x, y))
    im.save(os.path.join(out, f'{name}.png'))
    r = im.copy(); r.putalpha(rounded_mask(S, int(S * 0.22)))
    r.save(os.path.join(out, f'{name}-rounded.png'))
    return r


icon((196, 226, 246), (150, 196, 234), (214, 160, 108), 'A-icon-sky')
icon((255, 236, 200), (250, 196, 140), (176, 112, 70), 'B-icon-sunset')

# --- C: horizontal wordmark, whole sitting cat left of the name
W, H = 2000, 700
im = Image.new('RGBA', (W, H), (0, 0, 0, 0))
cat = outline(scale_to(CAT, h=600), 14, CREAM)
word = text_img('Porchlings', 300)
im.alpha_composite(cat, (40, (H - cat.height) // 2))
im.alpha_composite(word, (40 + cat.width + 10, (H - word.height) // 2 + 40))
im = im.crop(im.getbbox()); im.save(os.path.join(out, 'C-wordmark.png'))

# --- D: stacked badge, cat sitting on top of the name (paws resting on the word)
word = text_img('Porchlings', 260)
cat = outline(scale_to(CAT, h=560), 14, CREAM)
cx = int(word.width * 0.36)  # over "rc": no tall letters there, so the cat sits on the x-height line
top_word = cat.height - int(word.height * 0.36)
W2, H2 = word.width + 40, top_word + word.height
im = Image.new('RGBA', (W2, H2), (0, 0, 0, 0))
im.alpha_composite(word, (20, top_word))
im.alpha_composite(cat, (20 + cx - cat.width // 2, 0))
im = im.crop(im.getbbox()); im.save(os.path.join(out, 'D-stacked.png'))

# --- preview board: everything on light and dark backgrounds + small icon sizes
def board():
    files = ['A-icon-sky-rounded', 'B-icon-sunset-rounded', 'C-wordmark', 'D-stacked']
    ims = {f: Image.open(os.path.join(out, f + '.png')) for f in files}
    B = Image.new('RGBA', (2400, 1900), (250, 244, 232, 255))
    d = ImageDraw.Draw(B); lab = font(44, 'SemiBold')
    def put(f, box_w, x, y, label):
        i = scale_to(ims[f], w=box_w) if ims[f].width / box_w > ims[f].height / 520 else scale_to(ims[f], h=520)
        B.alpha_composite(i, (x, y)); d.text((x, y + i.height + 14), label, font=lab, fill=BROWN)
        return i
    put('A-icon-sky-rounded', 520, 80, 80, 'A - icon, sky')
    put('B-icon-sunset-rounded', 520, 700, 80, 'B - icon, sunset')
    # small sizes (how it looks on a phone home screen)
    for k, s in enumerate((192, 96, 48)):
        for j, f in enumerate(('A-icon-sky-rounded', 'B-icon-sunset-rounded')):
            B.alpha_composite(scale_to(ims[f], w=s), (1340 + j * 230, 80 + sum((192, 96, 48)[:k]) + k * 30))
    d.text((1340, 520), 'real phone sizes', font=lab, fill=BROWN)
    put('C-wordmark', 1300, 80, 760, 'C - wordmark')
    put('D-stacked', 800, 1500, 640, 'D - stacked')
    dark = Image.new('RGBA', (1300, 420), (60, 40, 30, 255))
    dark.alpha_composite(scale_to(ims['C-wordmark'], w=1180), (60, 60))
    B.alpha_composite(dark, (80, 1400)); d.text((80, 1830), 'C on a dark background', font=lab, fill=BROWN)
    B.convert('RGB').save(os.path.join(out, 'logo-options.png'))


board()
print('ok')


# --- E/F/G: head-only icons (owner 2026-12-19: no body on the icon, cuter face)
def face_icon(face_png, bg_top, bg_bot, name, S=1024):
    face = Image.open(face_png).convert('RGBA'); face = face.crop(face.getbbox())
    face = scale_to(face, w=int(S * 0.80)) if face.width > face.height else scale_to(face, h=int(S * 0.80))
    im = vgrad(S, S, bg_top, bg_bot)
    sh = soft_shadow(int(face.width * 0.7), int(S * 0.06), 22, 70)
    im.alpha_composite(sh, ((S - sh.width) // 2, (S + face.height) // 2 - sh.height // 2 + int(S * 0.03)))
    im.alpha_composite(face, ((S - face.width) // 2, (S - face.height) // 2 + int(S * 0.01)))
    im.save(os.path.join(out, f'{name}.png'))
    r = im.copy(); r.putalpha(rounded_mask(S, int(S * 0.22))); r.save(os.path.join(out, f'{name}-rounded.png'))
    return r


if len(sys.argv) > 5:
    f_straight, f_tilt = sys.argv[4:6]
    icons = [face_icon(f_straight, (196, 226, 246), (150, 196, 234), 'E-face-sky'),
             face_icon(f_tilt, (196, 226, 246), (150, 196, 234), 'F-face-tilt-sky'),
             face_icon(f_tilt, (255, 236, 200), (250, 196, 140), 'G-face-tilt-sunset')]
    B = Image.new('RGBA', (2100, 1000), (250, 244, 232, 255)); d = ImageDraw.Draw(B); lab = font(44, 'SemiBold')
    for i, (ic, l) in enumerate(zip(icons, ('E - straight, sky', 'F - head tilt, sky', 'G - head tilt, sunset'))):
        B.alpha_composite(scale_to(ic, w=560), (80 + i * 680, 60)); d.text((80 + i * 680, 640), l, font=lab, fill=BROWN)
        for j, s in enumerate((144, 96, 48)):
            B.alpha_composite(scale_to(ic, w=s), (80 + i * 680 + sum((144, 96, 48)[:j]) + j * 30, 730 + (144 - s)))
    B.convert('RGB').save(os.path.join(out, 'icon-face-options.png'))
