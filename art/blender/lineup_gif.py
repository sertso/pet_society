import json, sys, os
from PIL import Image
src, out = sys.argv[1], sys.argv[2]
cats = ['ginger_tabby','smokey','midnight','tuxedo','cream_tabby','calico','silver_tabby','leopard','blue_british','siamese','snowball','maine_coon','lavender','mint','moon_cat']
anim = sys.argv[3] if len(sys.argv) > 3 else 'walk'
sheets = {}
for c in cats:
    p = os.path.join(src, c + '.json')
    if not os.path.exists(p): continue
    meta = json.load(open(p))
    img = Image.open(os.path.join(src, c + '.webp')).convert('RGBA')
    fr = sorted(k for k in meta['frames'] if k.startswith(f'{anim}_S_'))
    sheets[c] = [img.crop((meta['frames'][k]['frame']['x'], meta['frames'][k]['frame']['y'], meta['frames'][k]['frame']['x'] + meta['frames'][k]['frame']['w'], meta['frames'][k]['frame']['y'] + meta['frames'][k]['frame']['h'])) for k in fr]
n = max(len(v) for v in sheets.values())
cell = next(iter(sheets.values()))[0].size[0]
cols = 5; rows = (len(sheets) + cols - 1) // cols
frames = []
for i in range(n):
    canvas = Image.new('RGBA', (cols * cell, rows * cell), (246, 234, 216, 255))
    for j, (c, fs) in enumerate(sheets.items()):
        f = fs[i % len(fs)]
        canvas.alpha_composite(f, ((j % cols) * cell, (j // cols) * cell))
    frames.append(canvas.convert('P', palette=Image.ADAPTIVE))
frames[0].save(out, save_all=True, append_images=frames[1:], duration=1000 // 12, loop=0, disposal=2)
print(len(sheets), 'cats', n, 'frames', os.path.getsize(out) // 1024, 'KB')
