"""Make a preview GIF grid: rows = cats, columns = animations (direction S). Pillow only.
Usage: python preview.py RENDERS_DIR OUT.gif cat1,cat2 anim1,anim2 [--cell 200] [--ticks 24]"""
import argparse, json, os
from PIL import Image

ap = argparse.ArgumentParser(); ap.add_argument('root'); ap.add_argument('out'); ap.add_argument('cats'); ap.add_argument('anims')
ap.add_argument('--cell', type=int, default=200); ap.add_argument('--ticks', type=int, default=24)
a_ = ap.parse_args()
root, out, cats, an_list, cell, n = a_.root, a_.out, a_.cats.split(','), a_.anims.split(','), a_.cell, a_.ticks
frames = []
for i in range(n):
    c = Image.new('RGBA', (cell * len(an_list), cell * len(cats)), (246, 233, 214, 255))
    for r, cat in enumerate(cats):
        meta = json.load(open(os.path.join(root, cat, 'meta.json')))
        for col, an in enumerate(an_list):
            a = meta['anims'][an]
            # play each animation at its own fps on a 12 fps timeline
            f = int(i * a['fps'] / 12) % a['frames']
            im = Image.open(os.path.join(root, cat, f'{an}_S_{f:02d}.png')).resize((cell, cell), Image.LANCZOS)
            c.alpha_composite(im, (col * cell, r * cell))
    frames.append(c.convert('RGB').convert('P', palette=Image.ADAPTIVE, colors=255))
frames[0].save(out, save_all=True, append_images=frames[1:], duration=83, loop=0)
print(out, os.path.getsize(out) // 1024, 'KB')
