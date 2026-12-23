"""Pack raw frames from render_cat.py into one WebP atlas + Phaser JSON (hash format).
Runs with normal Python + Pillow (not Blender).
Usage: python pack_atlas.py RAW_DIR OUT_DIR [--cell 352]"""
import json, os, argparse
from PIL import Image, ImageChops


ALPHA_FLOOR = 8  # the shadow catcher leaves a faint alpha haze over the whole cell; it shows as a box in game
HAZE = (16, 48)  # dark cats leave a wider, still barely visible haze: fade it out softly between these values


def _clean(v):
    if v <= ALPHA_FLOOR:
        return 0
    t = min(1.0, max(0.0, (v - HAZE[0]) / (HAZE[1] - HAZE[0])))
    return round((v - ALPHA_FLOOR) * 255 / (255 - ALPHA_FLOOR) * t * t * (3 - 2 * t))


def clean_alpha(im):
    r, g, b, a = im.split()
    return Image.merge('RGBA', (r, g, b, a.point(_clean)))


MAX_SIDE = 4096  # px: texture limit of older phones
MIN_CELL = 64  # px: smaller than this means something is wrong with the frames
TRIM_ALPHA = 6  # fainter pixels at the rim of a shadow are cut off with the empty border
GAP = 2  # px between frames, so neighbours never bleed in
EDGE_FADE = 24  # px: soft shadows reach the cell border; fade them out so no straight edge shows


def fade_cell_edges(im):
    """Multiply alpha by a mask that falls to 0 at the borders of one cell."""
    cell = im.width
    ramp = [min(1.0, (min(i, cell - 1 - i) + 0.5) / EDGE_FADE) for i in range(cell)]
    mask = Image.new('L', (cell, cell))
    mask.putdata([round(255 * ramp[x] * ramp[y]) for y in range(cell) for x in range(cell)])
    r, g, b, a = im.split()
    return Image.merge('RGBA', (r, g, b, ImageChops.multiply(a, mask)))


def load_meta(raw):
    """meta.json, or the meta_*.json parts of a render split over several processes."""
    files = sorted(f for f in os.listdir(raw) if f.startswith('meta') and f.endswith('.json'))
    if not files:
        raise SystemExit(f'no meta*.json in {raw}')
    meta = None
    for f in files:
        with open(os.path.join(raw, f)) as fh:
            part = json.load(fh)
        if meta is None:
            meta = part
            continue
        if any(part[k] != meta[k] for k in ('cat', 'size', 'origin')):
            raise SystemExit(f'{f} belongs to another render')
        meta['anims'].update(part['anims'])
    return meta


def shelves(sizes, width):
    """Place boxes {name: (w, h)} on shelves, tallest first. Returns positions and the used height."""
    pos, x, y, row = {}, 0, 0, 0
    for n, (w, h) in sorted(sizes.items(), key=lambda kv: (-kv[1][1], kv[0])):
        if x + w > width:
            x, y, row = 0, y + row + GAP, 0
        pos[n] = (x, y)
        x += w + GAP
        row = max(row, h)
    return pos, y + row


SAME = 14  # out of 255: render noise between two frames of the same pose stays below this


def same_frames(images, box):
    """{frame: the first frame that looks the same}: many animations start from the same pose."""
    first, seen = {}, {}
    for n, im in images.items():
        for k in seen.setdefault(box[n], []):
            if max(hi for _, hi in ImageChops.difference(im, images[k]).getextrema()) < SAME:
                first[n] = k
                break
        else:
            seen[box[n]].append(n)
            first[n] = n
    return first


def trimmed_frames(raw, meta, cell):
    images, box = {}, {}
    for an, a in meta['anims'].items():
        for d in a['dirs']:
            for f in range(a['frames']):
                n = f'{an}_{d}_{f:02d}'
                im = Image.open(os.path.join(raw, n + '.png')).convert('RGBA').resize((cell, cell), Image.LANCZOS)
                im = fade_cell_edges(clean_alpha(im))
                box[n] = im.getchannel('A').point(lambda v: 255 if v > TRIM_ALPHA else 0).getbbox() or (0, 0, 1, 1)
                images[n] = im.crop(box[n])
    return images, box


def pack(raw, out, cell=352, width=MAX_SIDE, quality=90):
    """Frames are trimmed to their visible pixels: big cells without paying memory for empty borders.
    A big cat whose frames do not fit one sheet gets slightly smaller cells."""
    meta = load_meta(raw)
    while True:
        images, box = trimmed_frames(raw, meta, cell)
        first = same_frames(images, box)
        pos, height = shelves({n: images[n].size for n in set(first.values())}, width)
        if height <= MAX_SIDE:
            break
        cell -= 8
        if cell < MIN_CELL:
            raise SystemExit(f'{height} px high at {cell + 8} px cells: does not fit a {width} x {MAX_SIDE} px sheet')
    k = cell / meta['size']
    sheet = Image.new('RGBA', (width, height), (0, 0, 0, 0))
    frames = {}
    for n, im in images.items():
        (x, y), b = pos[first[n]], box[n]
        if first[n] == n:
            sheet.paste(im, (x, y))
        frames[n] = dict(frame=dict(x=x, y=y, w=im.width, h=im.height), rotated=False, trimmed=True,
                         spriteSourceSize=dict(x=b[0], y=b[1], w=im.width, h=im.height), sourceSize=dict(w=cell, h=cell))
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
    with open(os.path.join(out, f"{meta['cat']}.json"), 'w') as fh:
        json.dump(doc, fh)
    print(f'cell {cell}, {sheet.width} x {sheet.height} px, {sheet.width * sheet.height * 4 / 2 ** 20:.0f} MB in GPU memory')
    return os.path.join(out, img), len(images)


if __name__ == '__main__':
    ap = argparse.ArgumentParser(); ap.add_argument('raw'); ap.add_argument('out'); ap.add_argument('--cell', type=int, default=352)
    a = ap.parse_args()
    p, n = pack(a.raw, a.out, a.cell)
    print(p, n, 'frames', os.path.getsize(p) // 1024, 'KB')
