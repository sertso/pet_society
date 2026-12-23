# Porchlings art pipeline (Blender, code-built)

Everything is built from code, so new cats, items and animations are cheap to add.

- `porch/lib.py`: toy materials (plain, banded tabby, spotted), rounded primitives, iso camera, golden light.
- `porch/rig.py`: the one shared cat skeleton (armature). Bone names are fixed; body types (standard, chubby, fluffy) only change proportions.
- `porch/soft.py`: the soft one-piece body (v2 model). For every pose the whole cat is blended into one smooth surface (distance field + marching cubes), with a curved tail, mouth, whiskers and drawn closed eyes. Used by looks that have a `coat` (all 15 cats): `pattern` (tabby, solid, bicolor, patches, spots, points, stars) plus colours, see `SoftCat._read_coat`. The v1 fur stays only for the logo.
- `porch/looks.py`: cat looks (body type + colors/patterns). **A new cat = one new entry.**
- `porch/anims.py`: shared animations that move bones by name. **A new animation works on every cat.**
- `render_cat.py`: renders one cat x animations x 2 directions (S, W; the game mirrors for E, N) + `meta.json` with the head anchor per frame (where hats and accessories attach).
- `pack_atlas.py`: trims the frames (352 px cells, 8 px smaller at a time when a cat does not fit: about one texture pixel per screen pixel on a 3x phone) and packs them, at most 4096 x 4096 px, into a WebP atlas + Phaser JSON (hash format) with fps, loop and head anchors under `meta.porchlings`.
- `porch/items.py` + `render_items.py`: yard items (beds per tier, food per tier, toys, decor, pickups) rendered as single iso sprites.
- `porch/accessories.py` + `render_accessory.py` + `pack_accessories.py` + `compose_accessory.py`: hats and neck items rendered once per body type and direction (neck items are laid on the soft chest surface), placed on the per-frame head anchor (reference math for the client).
- `porch/yard.py`: the yard diorama. `render_yard.py --left N --right N [--front]` (0-3 strips each side) renders one layer; `--crop` renders a part for a quick look. `render_yards.sh` renders all 16 backgrounds + front overlays and writes the webp files into client/public/assets/yard (about an hour, resumable).

## Setup (cloud or local)
Blender as a Python module: `uv venv -p 3.11 /opt/bpyenv && uv pip install --python /opt/bpyenv bpy scikit-image` (PyPI `bpy`, Blender 5.x).

```
/opt/bpyenv/bin/python render_cat.py --cat ginger_tabby --dirs game --res 416 --samples 20 --resume --out /tmp/raw/ginger_tabby
python pack_atlas.py /tmp/raw/ginger_tabby /tmp/atlas
python -m unittest test_pack_atlas
```
`--dirs game` renders only what the game plays (`anims.GAME_DIRS`).
Cost on 4 CPUs: ~3 s per 416 px frame, so about 15 minutes per cat (260 frames). Split `--anims` over three processes writing to the same `--out`; `--resume` continues an interrupted render; empty `--out` first if the model, look or settings changed.

## Notes for the game client
- Directions E and N are S and W drawn mirrored (flipX). For mirrored frames use `x' = cell - x` and `angle' = -angle` for head anchors and the origin.
- The head anchor is the head bone tip (top-back of the skull); hats are authored against it.
- Python deps outside Blender: `pip install -r requirements.txt` (Pillow).
