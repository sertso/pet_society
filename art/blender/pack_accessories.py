"""Pack render_accessory.py output for the game: each sprite scaled to the cat atlas cell (192 px)
and one accessories.json with the rest-pose head anchor per item, body type and direction.
Usage: python pack_accessories.py RAW_DIR OUT_DIR [--cell 192]"""
import json, sys, pathlib
from PIL import Image
from pack_atlas import clean_alpha

raw, out = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2])
cell = int(sys.argv[sys.argv.index('--cell') + 1]) if '--cell' in sys.argv else 192
out.mkdir(parents=True, exist_ok=True)
meta = {}
for j in sorted(raw.glob('*.json')):
    m = json.loads(j.read_text())
    k = cell / m['size']
    for d, v in m['dirs'].items():
        a = v['anchor']
        meta.setdefault(m['item'], {}).setdefault(m['body'], {})[d] = dict(x=round(a['x'] * k, 1), y=round(a['y'] * k, 1), angle=a['angle'])
        im = Image.open(raw / f"{m['item']}_{m['body']}_{d}.png").convert('RGBA').resize((cell, cell), Image.LANCZOS)
        clean_alpha(im).save(out / f"{m['item']}_{m['body']}_{d}.webp", 'WEBP', quality=90, method=6)
# Shop / dress-up icons: the standard-body S sprite cropped to the item, on a square canvas.
for item in meta:
    im = Image.open(raw / f'{item}_icon.png').convert('RGBA')  # render_accessory.py --icon (no cat cut-out)
    box = clean_alpha(im).getbbox()
    crop = im.crop(box)
    side = max(crop.size) + 16
    icon = Image.new('RGBA', (side, side))
    icon.paste(crop, ((side - crop.width) // 2, (side - crop.height) // 2))
    clean_alpha(icon.resize((128, 128), Image.LANCZOS)).save(out / f'icon_{item}.webp', 'WEBP', quality=90, method=6)

# Body type per cat (the game picks the matching accessory sprite), read from porch/looks.py.
import re
looks = (pathlib.Path(__file__).parent / 'porch' / 'looks.py').read_text()
bodies = dict(re.findall(r"'(\w+)':\s*dict\(rarity='\w+', name='[^']*', body='(\w+)'", looks))
(out / 'accessories.json').write_text(json.dumps(dict(cell=cell, cats=bodies, items=meta), indent=1))
print(len(meta), 'items')
