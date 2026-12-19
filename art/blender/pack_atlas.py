"""Pack raw frames from render_cat.py into one WebP atlas + Phaser JSON (hash format).
Runs with normal Python + Pillow (not Blender).
Usage: python pack_atlas.py RAW_DIR OUT_DIR [--cell 192]"""
import json, os, sys, math, argparse
from PIL import Image


ALPHA_FLOOR = 8  # the shadow catcher leaves a faint alpha haze over the whole cell; it shows as a box in game


def clean_alpha(im):
    r, g, b, a = im.split()
    a = a.point(lambda v: 0 if v <= ALPHA_FLOOR else round((v - ALPHA_FLOOR) * 255 / (255 - ALPHA_FLOOR)))
    return Image.merge('RGBA', (r, g, b, a))


EDGE_FADE = 24  # px: soft shadows reach the cell border; fade them out so no straight edge shows


def fade_cell_edges(sheet, cell):
    """Multiply alpha by a mask that falls to 0 at every cell border."""
    ramp = [min(1.0, (min(i, cell - 1 - i) + 0.5) / EDGE_FADE) for i in range(cell)]
    tile = Image.new('L', (cell, cell))
    tile.putdata([round(255 * ramp[x] * ramp[y]) for y in range(cell) for x in range(cell)])
    mask = Image.new('L', sheet.size)
    for y in range(0, sheet.size[1], cell):
        for x in range(0, sheet.size[0], cell):
            mask.paste(tile, (x, y))
    r, g, b, a = sheet.split()
    from PIL import ImageChops
    return Image.merge('RGBA', (r, g, b, ImageChops.multiply(a, mask)))


def pack(raw, out, cell=192, cols=16, quality=90):
    meta = json.load(open(os.path.join(raw, 'meta.json')))
    k = cell / meta['size']
    names = []
    for an, a in meta['anims'].items():
        for d in a['dirs']:
            names += [f'{an}_{d}_{f:02d}' for f in range(a['frames'])]
    rows = math.ceil(len(names) / cols)
    sheet = Image.new('RGBA', (cols * cell, rows * cell), (0, 0, 0, 0))
    frames = {}
    for i, n in enumerate(names):
        im = Image.open(os.path.join(raw, n + '.png')).convert('RGBA').resize((cell, cell), Image.LANCZOS)
        x, y = (i % cols) * cell, (i // cols) * cell
        sheet.alpha_composite(im, (x, y))
        frames[n] = dict(frame=dict(x=x, y=y, w=cell, h=cell), rotated=False, trimmed=False,
                         spriteSourceSize=dict(x=0, y=0, w=cell, h=cell), sourceSize=dict(w=cell, h=cell))
    os.makedirs(out, exist_ok=True)
    img = f"{meta['cat']}.webp"
    sheet = fade_cell_edges(clean_alpha(sheet), cell)
    sheet.save(os.path.join(out, img), 'WEBP', quality=quality, method=6)
    anims = {}
    for an, a in meta['anims'].items():
        anims[an] = dict(fps=a['fps'], loop=a['loop'], frames=a['frames'], dirs={
            d: dict(head_anchor=[dict(x=round(h['x'] * k, 1), y=round(h['y'] * k, 1), angle=h['angle'])
                                 for h in v['head_anchor']]) for d, v in a['dirs'].items()})
    doc = dict(frames=frames, meta=dict(image=img, size=dict(w=sheet.width, h=sheet.height), scale='1',
               porchlings=dict(cat=meta['cat'], cell=cell, origin=[round(c * k, 1) for c in meta['origin']],
                               mirror_for={'E': 'S', 'N': 'W'}, anims=anims)))
    json.dump(doc, open(os.path.join(out, f"{meta['cat']}.json"), 'w'))
    return os.path.join(out, img), len(names)


if __name__ == '__main__':
    ap = argparse.ArgumentParser(); ap.add_argument('raw'); ap.add_argument('out'); ap.add_argument('--cell', type=int, default=192)
    a = ap.parse_args()
    p, n = pack(a.raw, a.out, a.cell)
    print(p, n, 'frames', os.path.getsize(p) // 1024, 'KB')
