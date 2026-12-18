"""Pack raw frames from render_cat.py into one WebP atlas + Phaser JSON (hash format).
Runs with normal Python + Pillow (not Blender).
Usage: python pack_atlas.py RAW_DIR OUT_DIR [--cell 192]"""
import json, os, sys, math, argparse
from PIL import Image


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
