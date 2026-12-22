"""Album thumbnails: one sit_idle_S frame per cat atlas -> public/assets/cats/thumbs/<slug>.webp.
Usage: python3 scripts/make-thumbs.py  (run from client/ after the atlases change)"""
import json, pathlib
from PIL import Image

cats = pathlib.Path('public/assets/cats')
out = cats / 'thumbs'
out.mkdir(exist_ok=True)
for meta in sorted(cats.glob('*.json')):
    frame = json.loads(meta.read_text())['frames']['sit_idle_S_00']
    f, at, full = frame['frame'], frame['spriteSourceSize'], frame['sourceSize']
    im = Image.open(meta.with_suffix('.webp')).crop((f['x'], f['y'], f['x'] + f['w'], f['y'] + f['h']))
    cell = Image.new('RGBA', (full['w'], full['h']))  # trimmed frames go back to their place in the cell
    cell.paste(im.convert('RGBA'), (at['x'], at['y']))
    cell.save(out / (meta.stem + '.webp'), 'WEBP', quality=88, method=6)
    print(meta.stem)
